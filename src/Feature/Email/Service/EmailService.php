<?php

declare(strict_types=1);

namespace Vizyon\Feature\Email\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Download\Service\{DownloadAccess, SeriesMails};
use Vizyon\Feature\Email\Model\{Email, EmailInput};
use Vizyon\Feature\Mail\Service\{NewsletterGateway, NewsletterReportBook};
use Vizyon\Shared\Http\ApiException;

/** Manages the reusable e-mails: list with their funnels, save, copy, delete unused ones and preview. */
final class EmailService
{
    /** Receives persistence, access rules, usage, the message writer and the numbers of the newsletter service. */
    public function __construct(private EntityManagerInterface $manager, private DownloadAccess $access, private EmailUsage $usage,
        private SeriesMails $mails, private NewsletterReportBook $reports, private NewsletterGateway $newsletter) {}

    /** All e-mails, newest change first, and the read-only e-mails of the newsletter service. */
    public function overview(User $actor): array
    {
        $this->access->require($actor);
        $usage = $this->usage->all();
        $emails = $this->manager->getRepository(Email::class)->findBy([], ['updatedAt' => 'DESC', 'name' => 'ASC']);
        return ['emails' => array_map(static fn (Email $email) => [...$email->view(), 'usedIn' => $usage[$email->id()] ?? []], $emails),
            'service' => ['name' => $this->newsletter->name(), ...$this->reports->view()]];
    }

    /** Creates an e-mail or changes one for its current version; returns the id and the fresh list. */
    public function save(User $actor, ?string $id, mixed $input): array
    {
        $this->access->require($actor);
        $email = $id === null ? null : $this->find($id, $input);
        $values = EmailInput::read($input);
        if ($email === null) $this->manager->persist($email = new Email($values));
        else $email->update($values);
        $this->manager->flush();
        return ['id' => $email->id(), ...$this->overview($actor)];
    }

    /** Copies an e-mail under a new name. */
    public function duplicate(User $actor, string $id): array
    {
        $this->access->require($actor);
        $source = $this->get($id)->view();
        $copy = new Email([...$source, 'name' => mb_substr($source['name'], 0, EmailInput::NAME - 8) . ' (Kopie)']);
        $this->manager->persist($copy); $this->manager->flush();
        return ['id' => $copy->id(), ...$this->overview($actor)];
    }

    /** Deletes an e-mail that no funnel refers to. */
    public function delete(User $actor, string $id, mixed $input): array
    {
        $this->access->require($actor);
        $email = $this->find($id, $input);
        $used = $this->usage->all()[$email->id()] ?? [];
        if ($used !== []) {
            throw new ApiException(422, 'email_in_use', 'Die E-Mail wird noch verwendet in: ' . implode(', ', array_column($used, 'name')) . '. Entferne sie dort zuerst.');
        }
        $this->manager->remove($email); $this->manager->flush();
        return $this->overview($actor);
    }

    /** Renders the e-mail as a contact would get it, with an example title. */
    public function preview(User $actor, mixed $input): array
    {
        $this->access->require($actor);
        $values = EmailInput::read(is_array($input) ? $input : []);
        $title = is_string($input['title'] ?? null) && $input['title'] !== '' ? mb_substr($input['title'], 0, 120) : 'Dein Angebot';
        return $this->mails->preview($values, $title);
    }

    private function get(string $id): Email
    {
        return $this->manager->find(Email::class, $id)
            ?? throw new ApiException(404, 'email_not_found', 'Diese E-Mail gibt es nicht mehr. Bitte die Liste neu laden.');
    }

    private function find(string $id, mixed $input): Email
    {
        $email = $this->get($id);
        if ($email->version() !== (is_array($input) && is_int($input['version'] ?? null) ? $input['version'] : -1)) {
            throw new ApiException(409, 'email_conflict', 'Die E-Mail wurde inzwischen geändert. Bitte neu laden und erneut speichern.');
        }
        return $email;
    }
}
