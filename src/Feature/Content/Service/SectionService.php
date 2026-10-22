<?php

declare(strict_types=1);

namespace Vizyon\Feature\Content\Service;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\{EntityManagerInterface, OptimisticLockException};
use Vizyon\Feature\Auth\Model\{SetupClaim, User};
use Vizyon\Feature\Content\Model\{PageDraft, SectionDefaults, SectionInput, ElementCompleteness};
use Vizyon\Feature\Media\Model\Media;
use Vizyon\Feature\Media\Service\MediaCleanup;
use Vizyon\Shared\Http\ApiException;
use Throwable;

/** Saves a section and its optimized media with version/config checks on both sides of processing. */
final class SectionService
{
    /** Receives application services rather than HTTP objects or raw database connections. */
    public function __construct(private EntityManagerInterface $manager, private ContentService $content, private ContentCatalog $catalog,
        private SectionMedia $media, private MediaCleanup $cleanup) {}

    /** Validates first, processes media second, commits content last. */
    public function save(User $actor, string $key, string $sectionKey, ?string $locale, mixed $input, array $files): array
    {
        $page = $this->content->detail($actor, $key, $locale);
        $this->check($page, $input);
        $sections = array_column($page['sections'], null, 'key');
        $section = $sections[$sectionKey] ?? throw new ApiException(404, 'content_section_not_found', 'Dieser Abschnitt ist nicht in der Config enthalten.');
        $batch = $this->media->batch($files, SectionDefaults::mediaIds($section['values']));
        try {
            $values = (new SectionInput($batch->accept(...)))->values((array) $section['definitions'], $input['elements'], $section['values']);
            $errors = ElementCompleteness::errors((array) $section['definitions'], $values);
            if ($errors) throw new ApiException(422, 'section_incomplete', 'Bitte die markierten Pflichtfelder ergänzen.', $errors);
            $values = $batch->prepare($values, (array) $section['definitions']);
            $old = $this->manager->wrapInTransaction(fn () => $this->commit($actor, $page, $sectionKey, $input, $values, $batch->items()));
        } catch (Throwable $error) { $batch->discard(); if ($error instanceof OptimisticLockException) throw $this->conflict(); throw $error; }
        foreach ($old as $media) { try { $this->cleanup->purge($media); } catch (Throwable $error) { error_log('Section cleanup: ' . $error->getMessage()); } }
        return $this->content->detail($actor, $key, $page['locale']);
    }
    private function check(array $page, mixed $input): void
    {
        if (!$page['canEdit']) throw new ApiException(403, 'content_forbidden', 'Dein Zugang oder die gewählte Seitensprache erlaubt keine Bearbeitung.');
        if (!is_array($input) || array_diff(array_keys($input), ['version', 'schemaHash', 'elements']) || !is_int($input['version'] ?? null)
            || !is_array($input['elements'] ?? null) || strlen(json_encode($input, JSON_THROW_ON_ERROR)) > 1048576) throw new ApiException(422, 'invalid_section', 'Bitte gültige Abschnittsdaten mit maximal 1 MiB übermitteln.');
        if (($input['schemaHash'] ?? null) !== $page['schemaHash']) throw new ApiException(409, 'content_config_changed', 'Die Konfiguration wurde geändert. Bitte den aktuellen Stand laden.');
        if ($input['version'] !== $page['values']['version']) throw $this->conflict();
    }
    private function commit(User $actor, array $page, string $section, array $input, array $values, array $prepared): array
    {
        if ($this->manager->find(SetupClaim::class, 1, LockMode::PESSIMISTIC_WRITE) === null) throw $this->conflict();
        $this->manager->refresh($actor);
        $draft = $this->manager->find(PageDraft::class, PageDraft::identity($page['key'], $page['locale']));
        if ($draft) $this->manager->refresh($draft);
        $current = $this->content->detail($actor, $page['key'], $page['locale']);
        $this->check($current, $input);
        if ($this->catalog->read()['hash'] !== $input['schemaHash']) throw $this->conflict();
        $draft ??= new PageDraft($page['key'], $page['locale']);
        $previous = $draft->media(); $sections = $draft->sections(); $sections[$section] = $values;
        $entities = []; foreach ($prepared as $media) { $this->manager->persist($media); $entities[$media->id()] = $media; }
        $refs = []; foreach (SectionDefaults::mediaIds($sections) as $id) $refs[$id] = $entities[$id] ?? $this->manager->find(Media::class, $id) ?? throw $this->conflict();
        $draft->saveSection($section, $values, $refs); $this->manager->persist($draft); $this->manager->flush();
        foreach ($previous as $media) if (!isset($refs[$media->id()])) $this->cleanup->schedule($media);
        return $previous;
    }
    private function conflict(): ApiException { return new ApiException(409, 'content_conflict', 'Die Seite wurde zwischenzeitlich geändert. Bitte neu laden und Änderungen abgleichen.'); }
}
