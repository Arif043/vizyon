<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Appointment\Model\{AppointmentSettings, BookingPolicy, FieldReader, SettingsInput};
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Mail\Model\MailSettings;
use Vizyon\Feature\Mail\Service\MailTransport;

/** Reads and saves the editable booking rules; without a saved row the defaults apply. */
final class AppointmentRules
{
    /** Receives the store, permissions, the serialized writer and the e-mail configuration shown in the settings tab. */
    public function __construct(private EntityManagerInterface $manager, private AppointmentAccess $access, private AppointmentWriter $writer,
        private MailTransport $transport, private MailSettings $mail, private string $origin) {}

    /** Returns the current rules. */
    public function policy(): BookingPolicy
    {
        return $this->row()?->policy() ?? new BookingPolicy();
    }

    /** Returns who hears of new bookings and cancellations: the notification address, else the sender, else nobody. */
    public function recipient(): ?array
    {
        $email = $this->row()?->notifyEmail() ?: $this->mail->from;
        return $email === '' ? null : ['email' => $email, 'name' => $this->mail->fromName];
    }

    /** Returns the settings tab: rules, notification address, version (0 before the first save) and the sender from the .env. */
    public function view(): array
    {
        return [...$this->policy()->view(), 'notifyEmail' => $this->row()?->notifyEmail() ?? '', 'version' => $this->row()?->version() ?? 0,
            'sender' => $this->mail->from === '' ? null : ['name' => $this->mail->fromName, 'email' => $this->mail->from],
            'mailConfigured' => $this->transport->configured(), 'cancelLinks' => $this->origin !== ''];
    }

    /** Saves the rules; the version is checked before and again under the lock, without closing the entity manager. */
    public function save(User $actor, mixed $input): void
    {
        $this->access->context($actor);
        $values = SettingsInput::read($input);
        FieldReader::version($input, $this->row()?->version() ?? 0);
        $saved = $this->writer->run(function () use ($values, $input): bool {
            $row = $this->row();
            if ($row !== null) $this->manager->refresh($row);
            if (!is_array($input) || $input['version'] !== ($row?->version() ?? 0)) return false;
            $row ??= new AppointmentSettings();
            $row->update($values);
            $this->manager->persist($row);
            return true;
        });
        if (!$saved) throw FieldReader::conflict();
    }

    private function row(): ?AppointmentSettings
    {
        return $this->manager->find(AppointmentSettings::class, AppointmentSettings::ID);
    }
}
