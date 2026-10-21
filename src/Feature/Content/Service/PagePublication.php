<?php

declare(strict_types=1);

namespace Vizyon\Feature\Content\Service;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\{EntityManagerInterface, OptimisticLockException};
use Vizyon\Feature\Auth\Model\{SetupClaim, User};
use Vizyon\Feature\Content\Model\{PageDraft, PageInput, SectionDefaults, SectionInput, ElementCompleteness};
use Vizyon\Feature\Media\Service\MediaCleanup;
use Vizyon\Shared\Http\ApiException;

/** Validates saved pages and atomically switches their independent public snapshots. */
final readonly class PagePublication
{
    /** Reuses the existing actor, locale, configuration and optimized-media policies. */
    public function __construct(private EntityManagerInterface $manager, private ContentService $content,
        private ContentCatalog $catalog, private SectionMedia $media, private MediaCleanup $cleanup) {}

    /** Requires current version/config tokens and an explicit publish or withdraw action. */
    public function change(User $actor, string $key, ?string $locale, mixed $body, bool $publish): array
    {
        $page = $this->content->detail($actor, $key, $locale); $this->check($page, $body);
        $draft = $this->manager->find(PageDraft::class, PageDraft::identity($key, $page['locale']));
        $sections = $publish ? $this->validated($key, $page['locale'], $draft ?? new PageDraft($key, $page['locale']), $body['schemaHash']) : [];
        try {
            $old = $this->manager->wrapInTransaction(fn () => $this->transition($actor, $key, $page['locale'], $draft, $body, $sections, $publish));
        } catch (OptimisticLockException) { throw $this->conflict(); }
        foreach ($old as $item) { try { $this->cleanup->purge($item); } catch (\Throwable $error) { error_log('Page cleanup: ' . $error->getMessage()); } }
        return $this->content->detail($actor, $key, $page['locale']);
    }
    private function transition(User $actor, string $key, string $locale, ?PageDraft $draft, array $body, array $sections, bool $publish): array
    {
        if (!$this->manager->find(SetupClaim::class, 1, LockMode::PESSIMISTIC_WRITE)) throw $this->conflict();
        $this->manager->refresh($actor); if ($draft) $this->manager->refresh($draft);
        $this->check($this->content->detail($actor, $key, $locale), $body);
        $draft ??= new PageDraft($key, $locale);
        $old = $draft->media();
        if ($publish) $draft->publish($sections); else $draft->unpublish();
        $this->manager->persist($draft); $this->manager->flush(); foreach ($old as $item) $this->cleanup->schedule($item);
        return $old;
    }
    private function check(array $page, mixed $body): void
    {
        if (!$page['canEdit']) throw new ApiException(403, 'content_forbidden', 'Nur Administratoren dürfen Seiten veröffentlichen.');
        if (!is_array($body) || array_diff(array_keys($body), ['version', 'schemaHash']) || !is_int($body['version'] ?? null)
            || ($body['schemaHash'] ?? null) !== $page['schemaHash'] || $body['version'] !== $page['values']['version']) throw $this->conflict();
    }
    private function validated(string $key, string $locale, PageDraft $draft, string $hash): array
    {
        $catalog = $this->catalog->read(); if ($catalog['hash'] !== $hash) throw $this->conflict();
        $definition = $catalog['pages'][$key]; $metadata = $draft->values();
        PageInput::fromInput([...$metadata, 'schemaHash' => $hash], $definition, $hash);
        $errors = $this->metadataErrors($definition, $metadata); $sections = [];
        if (array_diff(array_keys($draft->sections()), array_keys($definition['sections']))) throw $this->conflict();
        foreach ($definition['sections'] as $id => $section) {
            $old = $draft->sections()[$id] ?? SectionDefaults::values($section['elements'], $key . '@' . $locale . '.' . $id);
            $batch = $this->media->batch([], SectionDefaults::mediaIds($old));
            try { $sections[$id] = (new SectionInput($batch->accept(...)))->values($section['elements'], $old, $old); }
            catch (ApiException $error) { if ($error->status !== 422) throw $error; foreach ($error->fields as $path => $message) $errors['sections.' . $id . '.' . $path] = $message; continue; }
            foreach (ElementCompleteness::errors($section['elements'], $sections[$id]) as $path => $message) $errors['sections.' . $id . '.' . $path] = $message;
        }
        if ($errors) throw new ApiException(422, 'page_incomplete', 'Bitte die Pflichtfelder vor der Veröffentlichung ergänzen.', $errors);
        return $sections;
    }
    private function metadataErrors(array $definition, array $values): array
    {
        $errors = [];
        if (isset($definition['title'])) foreach (ElementCompleteness::errors(['title' => $definition['title']], ['title' => $values['title']]) as $message) $errors['title'] = $message;
        foreach (ElementCompleteness::errors($definition['seo']['elements'] ?? [], $values['seo']) as $path => $message) $errors['seo.' . substr($path, 9)] = $message;
        return $errors;
    }
    private function conflict(): ApiException { return new ApiException(409, 'content_conflict', 'Bitte den Entwurf speichern und den aktuellen Stand neu laden.'); }
}
