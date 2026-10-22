<?php

declare(strict_types=1);

namespace Vizyon\Feature\Popup\Service;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\{EntityManagerInterface, OptimisticLockException};
use Vizyon\Feature\Auth\Model\{SetupClaim, User};
use Vizyon\Feature\Content\Model\{SectionDefaults, SectionInput, ElementCompleteness};
use Vizyon\Feature\Content\Service\{ContentCatalog, SectionMedia};
use Vizyon\Feature\General\Service\GeneralService;
use Vizyon\Feature\Popup\Model\{PopupCampaign, CampaignInput};
use Vizyon\Shared\Http\ApiException;

/** Saves localized campaigns and their delivery windows with atomic media updates. */
final class CampaignService
{
    /** Reuses existing language policy, element validation and optimizer services. */
    public function __construct(private EntityManagerInterface $manager, private ContentCatalog $catalog, private GeneralService $general,
        private SectionMedia $media, private CampaignMedia $files) {}
    /** Lists bounded campaign summaries and config-owned templates without creating records. */
    public function overview(User $actor, ?string $locale): array
    {
        $data = $this->context($actor, $locale);
        $rows = $this->manager->getRepository(PopupCampaign::class)->findBy(['locale' => $data['locale']], ['updatedAt' => 'DESC', 'id' => 'ASC']);
        return [...$data, 'campaigns' => array_map(fn (PopupCampaign $item) => array_diff_key($this->view($item, $data), ['elements' => true]), $rows)];
    }
    /** Reads a draft within its locale; removed templates remain withdrawable/deletable. */
    public function detail(User $actor, ?string $locale, string $id): array
    {
        $data = $this->context($actor, $locale); $item = $this->item($id, $data['locale']);
        return [...$data, 'campaign' => $this->view($item, $data), 'media' => array_map(fn ($file) => $file->toArray(), $item->media())];
    }
    /** Validates and optimizes before making any accepted database changes. */
    public function save(User $actor, ?string $locale, ?string $id, mixed $input, array $uploads): array
    {
        $data = $this->context($actor, $locale); $item = $id === null ? null : $this->item($id, $data['locale']);
        CampaignInput::token($input, $data['schemaHash'], $item?->version() ?? 0);
        $settings = CampaignInput::read($input, $data['pages']);
        $template = $data['templates'][$input['template']] ?? throw new ApiException(422, 'invalid_campaign', 'Bitte eine konfigurierte Popup-Vorlage auswählen.', ['template' => 'Vorlage nicht verfügbar.']);
        if ($item !== null && $item->template() !== $input['template']) throw CampaignInput::conflict();
        if ($item === null && $this->manager->getRepository(PopupCampaign::class)->count(['locale' => $data['locale']]) >= 100) throw new ApiException(422, 'campaign_limit', 'Maximal 100 Kampagnen je Sprache erlaubt.');
        $old = $item?->elements() ?? SectionDefaults::values($template['elements'], 'popup@' . $data['locale'] . '.' . $input['template']);
        if (array_diff_key($old, $template['elements'])) throw CampaignInput::conflict();
        $batch = $this->media->batch($uploads, SectionDefaults::mediaIds($old));
        try {
            $values = (new SectionInput($batch->accept(...)))->values($template['elements'], $input['elements'], $old);
            $errors = ElementCompleteness::errors($template['elements'], $values);
            if ($errors) throw new ApiException(422, 'campaign_incomplete', 'Bitte die markierten Pflichtfelder ergänzen.', $errors);
            $values = $batch->prepare($values, $template['elements']);
            [$item, $previous] = $this->manager->wrapInTransaction(fn () => $this->write($actor, $data, $item, $input, $settings, $values, $batch->items()));
        } catch (\Throwable $error) { $batch->discard(); if ($error instanceof OptimisticLockException) throw CampaignInput::conflict(); throw $error; }
        $this->files->purge($previous);
        return $this->detail($actor, $data['locale'], $item->view($this->now())['id']);
    }
    private function write(User $actor, array $data, ?PopupCampaign $item, array $input, array $settings, array $values, array $prepared): array
    {
        $this->guard($actor, $data, $item, $input);
        if ($item === null && $this->manager->getRepository(PopupCampaign::class)->count(['locale' => $data['locale']]) >= 100) throw CampaignInput::conflict();
        $item ??= new PopupCampaign($data['locale'], $input['template']); $previous = $item->media();
        $item->replace($settings, $values, $this->files->references($values, $prepared));
        $template = $data['templates'][$input['template']];
        $item->publish($template['elements'], $template['label']);
        $this->manager->persist($item); $this->manager->flush(); $this->files->schedule($previous);
        return [$item, $previous];
    }
    /** Approves/withdraws a saved snapshot or deletes a campaign with explicit version protection. */
    public function transition(User $actor, ?string $locale, string $id, mixed $input, string $action): array
    {
        $data = $this->context($actor, $locale); $item = $this->item($id, $data['locale']);
        CampaignInput::token($input, $data['schemaHash'], $item->version());
        if (!in_array($action, ['publish', 'unpublish', 'delete'], true) || array_diff(array_keys($input), ['version', 'schemaHash'])) throw new ApiException(422, 'invalid_campaign', 'Bitte nur gespeicherte Änderungen veröffentlichen.');
        $template = $data['templates'][$item->template()] ?? null;
        if ($action === 'publish') $this->publishable($item, $template, $data);
        try { $previous = $this->manager->wrapInTransaction(fn () => $this->change($actor, $data, $item, $input, $action, $template)); }
        catch (OptimisticLockException) { throw CampaignInput::conflict(); }
        $this->files->purge($previous);
        return $action === 'delete' ? $this->overview($actor, $data['locale']) : $this->detail($actor, $data['locale'], $id);
    }
    private function change(User $actor, array $data, PopupCampaign $item, array $input, string $action, ?array $template): array
    {
        $this->guard($actor, $data, $item, $input); $previous = $item->media();
        if ($action === 'publish') $item->publish($template['elements'], $template['label']); else $item->withdraw();
        if ($action === 'delete') $this->manager->remove($item);
        $this->manager->flush(); $this->files->schedule($previous); return $previous;
    }
    private function publishable(PopupCampaign $item, ?array $template, array $data): void
    {
        if ($template === null) throw new ApiException(422, 'campaign_template_missing', 'Diese Vorlage wurde aus der Config entfernt. Bitte die Vorlage wiederherstellen oder die Kampagne zurückziehen.');
        $view = $item->view($this->now());
        CampaignInput::read([...array_intersect_key($view, array_flip(['template', 'name', 'pageKeys', 'startsAt', 'endsAt', 'priority', 'delay'])), 'elements' => $item->elements()], $data['pages']);
        $batch = $this->media->batch([], SectionDefaults::mediaIds($item->elements()));
        (new SectionInput($batch->accept(...)))->values($template['elements'], $item->elements(), $item->elements());
        $errors = ElementCompleteness::errors($template['elements'], $item->elements());
        if ($errors) throw new ApiException(422, 'campaign_incomplete', 'Bitte die Pflichtfelder vor der Veröffentlichung ergänzen.', $errors);
        if ($view['endsAt'] !== null && new \DateTimeImmutable($view['endsAt']) <= $this->now()) throw new ApiException(422, 'campaign_expired', 'Der Veröffentlichungszeitraum ist bereits abgelaufen.', ['endsAt' => 'Bitte ein zukünftiges Ende wählen oder das Ende entfernen.']);
    }
    private function guard(User $actor, array $data, ?PopupCampaign $item, array $input): void
    {
        if (!$this->manager->find(SetupClaim::class, 1, LockMode::PESSIMISTIC_WRITE)) throw CampaignInput::conflict();
        $this->manager->refresh($actor); $current = $this->context($actor, $data['locale']);
        if ($item !== null) $this->manager->refresh($item);
        CampaignInput::token($input, $current['schemaHash'], $item?->version() ?? 0);
    }
    private function context(User $actor, ?string $locale): array
    {
        if (!$actor->can('manageWebsite')) throw new ApiException(403, 'campaign_forbidden', 'Nur Administratoren können Kampagnen verwalten.');
        $catalog = $this->catalog->read(); $policy = $this->general->get()->presentation(); $locale ??= $policy['language'];
        if ($locale === null || !in_array($locale, $policy['languages'], true)) throw new ApiException(422, 'invalid_locale', 'Bitte zuerst eine aktive Website-Sprache festlegen und auswählen.');
        $canEdit = true;
        $templates = []; foreach ($catalog['popups'] as $key => $template) $templates[$key] = [...$template, 'defaults' => (object) SectionDefaults::values($template['elements'], 'popup@' . $locale . '.' . $key)];
        return ['locale' => $locale, 'canEdit' => $canEdit, 'schemaHash' => $catalog['hash'], 'templates' => $templates,
            'pages' => array_map(static fn ($page) => ['label' => $page['label']], $catalog['pages'])];
    }
    private function item(string $id, string $locale): PopupCampaign
    {
        return $this->manager->getRepository(PopupCampaign::class)->findOneBy(['id' => $id, 'locale' => $locale])
            ?? throw new ApiException(404, 'campaign_not_found', 'Die Kampagne ist in dieser Sprache nicht vorhanden.');
    }
    private function view(PopupCampaign $item, array $data): array
    {
        $template = $data['templates'][$item->template()] ?? null; $snapshot = $item->publication();
        return [...$item->view($this->now()), 'templateAvailable' => $template !== null,
            'templateChanged' => $snapshot !== null && ($template === null || $template['elements'] !== $snapshot['definitions'])];
    }
    private function now(): \DateTimeImmutable { return new \DateTimeImmutable('now', new \DateTimeZone('UTC')); }
}
