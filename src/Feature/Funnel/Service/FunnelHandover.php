<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Vizyon\Feature\Download\Model\{DownloadOffer, FollowUpInput};
use Vizyon\Feature\Download\Service\FollowUpSeries;
use Vizyon\Feature\Mail\Service\NewsletterGateway;

/** Who sends the follow-up e-mails of a funnel, Vizyon or the newsletter service, and the tags of its contacts there. */
final class FunnelHandover
{
    /** Receives the newsletter service and Vizyon's own series. */
    public function __construct(private NewsletterGateway $newsletter, private FollowUpSeries $series) {}

    /** @return array{name: string, configured: bool, tags: bool} The service as the dashboard needs it. */
    public function service(): array
    {
        return ['name' => $this->newsletter->name(), 'configured' => $this->newsletter->configured(), 'tags' => $this->newsletter->tagsAvailable()];
    }

    /** @return array{sender: string, tags: list<string>, consent: bool} The stored setting; `consent`: contacts can agree to further e-mails. */
    public function settings(DownloadOffer $offer): array
    {
        return ['sender' => $offer->newsletterFollowUp() ? FollowUpInput::NEWSLETTER : FollowUpInput::VIZYON,
            'tags' => $offer->reachTags(), 'consent' => $offer->consent()['newsletterText'] !== ''];
    }

    /** Reads the setting a diagram sends; handing over is refused while the service or the consent is missing. */
    public function read(DownloadOffer $offer, mixed $input, array &$errors): ?array
    {
        $followUp = FollowUpInput::read(is_array($input) ? ($input['followUp'] ?? null) : null, $errors);
        if (($followUp['sender'] ?? null) !== FollowUpInput::NEWSLETTER || $offer->newsletterFollowUp()) return $followUp;
        $name = $this->newsletter->name();
        if (!$this->newsletter->configured()) $errors['followUp.sender'] = "{$name} ist nicht eingerichtet. Bitte zuerst die Zugangsdaten in der .env eintragen.";
        elseif ($offer->consent()['newsletterText'] === '') $errors['followUp.sender'] = "Ohne Newsletter-Einwilligung bekommt {$name} keine Kontakte. Bitte in den Einstellungen unter „Angebot“ eintragen.";
        return $followUp;
    }

    /** After saving: scheduled e-mails of Vizyon are not sent once the service takes over. */
    public function settle(DownloadOffer $offer): void
    {
        if ($offer->newsletterFollowUp()) $this->series->stop($offer);
    }
}
