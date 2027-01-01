<?php

declare(strict_types=1);

namespace Vizyon\Feature\Content\Service;

use Vizyon\Feature\Auth\Model\{SetupClaim, User};
use Vizyon\Feature\Content\Model\{PageDraft, PageInput, PageView};
use Vizyon\Feature\General\Service\GeneralService;
use Vizyon\Shared\Http\ApiException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\{EntityManagerInterface, OptimisticLockException};

/** Owns the authenticated page catalog and immediately effective metadata saves. */
final class ContentService
{
    /** Receives project definitions and Doctrine persistence through DI. */
    public function __construct(private ContentCatalog $catalog, private EntityManagerInterface $manager, private GeneralService $general,
        private ?\Closure $funnelUsage = null) {}

    /** Lists configured pages in config order, with one query for localized drafts. */
    public function overview(User $actor, ?string $requestedLocale): array
    {
        $catalog = $this->catalog->read();
        $settings = $this->general->get();
        $locale = $this->locale($requestedLocale, false);
        $drafts = !$this->canEdit($actor) || $locale === null || $catalog['pages'] === [] ? [] : $this->manager->getRepository(PageDraft::class)->forLocale($locale);
        $funnels = $this->funnelUsage === null || $locale === null || !$this->canEdit($actor) ? [] : ($this->funnelUsage)($locale);
        $pages = [];
        foreach ($catalog['pages'] as $key => $page) {
            $summary = PageView::summary($key, $page, $drafts[$key] ?? null, $locale, $settings->titleFor(null));
            if ($this->canEdit($actor) || $summary['postsEnabled']) $pages[] = [...$summary, 'funnels' => $funnels[$key] ?? []];
        }
        return ['configured' => $catalog['configured'], 'schemaHash' => $catalog['hash'], 'revision' => $catalog['revision'],
            'locale' => $locale, 'canEdit' => $this->canEdit($actor), 'pages' => $pages];
    }

    /** Loads page detail without manufacturing a persisted draft. */
    public function detail(User $actor, string $key, ?string $requestedLocale): array
    {
        $catalog = $this->catalog->read();
        $page = $this->definition($catalog, $key);
        $locale = $this->locale($requestedLocale, true);
        $draft = $this->canEdit($actor) ? $this->manager->find(PageDraft::class, PageDraft::identity($key, $locale)) : null;
        $data = ['schemaHash' => $catalog['hash'], 'revision' => $catalog['revision'], 'canEdit' => $this->canEdit($actor) && (!isset($page['paths']) || isset($page['paths'][$locale])),
            ...PageView::detail($key, $page, $draft, $locale, $this->general->get()->titleFor(null))];
        $data['funnels'] = $this->funnelUsage === null || !$this->canEdit($actor) ? [] : (($this->funnelUsage)($locale)[$key] ?? []);
        $data['canEditPosts'] = $actor->can('managePosts') && $data['languageAvailable'];
        $data['restricted'] = !$this->canEdit($actor);
        if ($data['restricted'] && !$data['blog']) throw new ApiException(403, 'content_forbidden', 'Deine Gruppe hat nur Zugriff auf Blog-Themen und Kommentare.');
        if ($data['restricted']) $data = [...$data, 'sections' => [], 'media' => [], 'titleDefinition' => null, 'seoFields' => [],
            'additionalSeoFields' => false, 'values' => ['title' => '', 'seo' => [], 'version' => 0]];
        return $data;
    }

    /** Atomically saves public metadata without changing other sections or website routes. */
    public function save(User $actor, string $key, ?string $requestedLocale, mixed $body): array
    {
        if (!$this->canEdit($actor)) throw new ApiException(403, 'content_forbidden', 'Nur Administratoren können Seiten und Abschnitte bearbeiten.');
        $catalog = $this->catalog->read();
        $page = $this->definition($catalog, $key);
        $locale = $this->locale($requestedLocale, true);
        if (isset($page['paths']) && !isset($page['paths'][$locale])) throw new ApiException(422, 'content_language_unavailable', 'Diese Seite ist für die gewählte Sprache nicht konfiguriert.');
        $input = PageInput::fromInput($body, $page, $catalog['hash']);
        try { $this->manager->wrapInTransaction(fn () => $this->write($actor, $key, $locale, $input)); }
        catch (OptimisticLockException) { throw $this->conflict(); }
        return $this->detail($actor, $key, $locale);
    }

    private function write(User $actor, string $key, string $locale, PageInput $input): void
    {
        if ($this->manager->find(SetupClaim::class, 1, LockMode::PESSIMISTIC_WRITE) === null) throw new ApiException(409, 'setup_required', 'Bitte zuerst die Ersteinrichtung abschließen.');
        $this->manager->refresh($actor);
        if (!$this->canEdit($actor)) throw new ApiException(403, 'content_forbidden', 'Dein Zugang darf keine Inhalte mehr bearbeiten.');
        $draft = $this->manager->find(PageDraft::class, PageDraft::identity($key, $locale));
        if ($draft !== null) $this->manager->refresh($draft);
        if (($draft?->version() ?? 0) !== $input->version) throw $this->conflict();
        $draft ??= new PageDraft($key, $locale);
        $draft->saveMetadata($input->title, $input->seo);
        $this->manager->persist($draft);
    }

    private function locale(?string $requested, bool $required): ?string
    {
        $presentation = $this->general->get()->presentation();
        $locale = $requested ?: $presentation['language'];
        if ($locale === null && !$required) return null;
        if ($locale === null || !in_array($locale, $presentation['languages'], true)) throw new ApiException(422, 'content_language_required', 'Bitte unter Allgemein eine aktive Website-Sprache festlegen oder eine aktive Inhaltssprache auswählen.');
        return $locale;
    }

    private function definition(array $catalog, string $key): array
    {
        return $catalog['pages'][$key] ?? throw new ApiException(404, 'content_page_not_found', 'Diese Seite ist nicht in der aktuellen Inhaltskonfiguration enthalten.');
    }

    private function canEdit(User $actor): bool { return $actor->can('manageWebsite'); }
    private function conflict(): ApiException { return new ApiException(409, 'content_conflict', 'Die Seite wurde zwischenzeitlich gespeichert. Bitte neu laden und Änderungen abgleichen; deine Eingaben wurden nicht überschrieben.'); }
}
