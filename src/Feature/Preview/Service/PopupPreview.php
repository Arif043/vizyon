<?php

declare(strict_types=1);

namespace Vizyon\Feature\Preview\Service;

use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Content\Model\SectionInput;
use Vizyon\Feature\Popup\Model\CampaignInput;
use Vizyon\Feature\Popup\Service\CampaignService;
use Vizyon\Feature\Preview\Model\{PreviewDocument, PreviewTarget, PreviewUploads};
use Vizyon\Feature\Website\Service\WebsiteService;
use Vizyon\Shared\Http\ApiException;

/** Shows an unsaved campaign immediately on its first target page, ignoring its time window. */
final class PopupPreview implements PreviewBuilder
{
    /** Reuses the campaign editor's access policy; the website names the fallback page. */
    public function __construct(private CampaignService $campaigns, private WebsiteService $website) {}

    public function build(User $actor, PreviewTarget $target, mixed $payload, PreviewUploads $uploads): PreviewDocument
    {
        $data = $target->id === null ? $this->campaigns->overview($actor, $target->locale) : $this->campaigns->detail($actor, $target->locale, $target->id);
        $template = is_array($payload) && is_string($payload['template'] ?? null) ? $data['templates'][$payload['template']] ?? null : null;
        if ($template === null) throw new ApiException(422, 'invalid_campaign', 'Bitte eine konfigurierte Popup-Vorlage auswählen.', ['template' => 'Vorlage nicht verfügbar.']);
        $settings = CampaignInput::read($payload, $data['pages']);
        $campaign = $data['campaign'] ?? null;
        if ($campaign !== null && $campaign['template'] !== $payload['template']) throw CampaignInput::conflict();
        $media = PreviewMedia::of($data['media'] ?? [], $uploads);
        $old = (array) ($campaign['elements'] ?? $template['defaults']);
        $values = (new SectionInput($media->accept(...)))->values($template['elements'], $payload['elements'], $old);
        $pageKey = $target->key ?? $settings['pageKeys'][0] ?? $this->website->homeKey($data['locale']) ?? throw PreviewService::unavailable();
        return new PreviewDocument($pageKey, $data['locale'], popup: ['id' => 'preview', 'label' => $template['label'],
            'elements' => (object) $values, 'definitions' => (object) $template['elements'],
            'media' => array_values($media->documents()), 'delay' => 0, 'endsAt' => null]);
    }
}
