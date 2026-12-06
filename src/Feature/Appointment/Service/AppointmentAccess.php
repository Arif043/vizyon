<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Service;

use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\General\Service\GeneralService;
use Vizyon\Shared\Http\ApiException;

/** Decides whether the appointment area is enabled and whether an account may manage it. */
final class AppointmentAccess
{
    /** Reads the cms.json switch and the website's languages and time zone. */
    public function __construct(private ContentCatalog $catalog, private GeneralService $general) {}

    /** True when cms.json enables appointments. */
    public function enabled(): bool
    {
        return $this->catalog->read()['appointments']['enabled'];
    }

    /** Returns time zone, languages and the right to link CMS accounts; throws 404 or 403 otherwise. */
    public function context(User $actor): array
    {
        if (!$this->enabled()) throw new ApiException(404, 'appointments_disabled', 'Termine sind nicht freigeschaltet. Ergänze „appointments“ in config/cms.json.');
        if (!$actor->can('manageAppointments')) throw new ApiException(403, 'appointments_forbidden', 'Dein Zugang darf keine Termine verwalten.');
        return [...$this->website(), 'linkUsers' => $actor->isAdmin()];
    }

    /** Returns time zone, languages and default language of the website; no permission check. */
    public function website(): array
    {
        $policy = $this->general->get()->presentation();
        return ['timezone' => is_string($policy['timezone'] ?? null) && $policy['timezone'] !== '' ? $policy['timezone'] : 'UTC',
            'locales' => $policy['languages'] ?? [], 'defaultLocale' => $policy['language'] ?? null];
    }

    /** Like context(), but requires a default language for texts of appointment types. */
    public function localized(User $actor): array
    {
        $context = $this->context($actor);
        if ($context['defaultLocale'] === null) throw new ApiException(422, 'appointment_language_missing', 'Bitte zuerst unter „Allgemein“ eine Website-Sprache festlegen.');
        return $context;
    }
}
