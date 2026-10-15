<?php

declare(strict_types=1);

namespace Vizyon\Feature\General\Service;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\{EntityManagerInterface, OptimisticLockException};
use Vizyon\Feature\Auth\Model\{SetupClaim, User};
use Vizyon\Feature\Content\Model\{SectionDefaults, SectionInput, ElementCompleteness};
use Vizyon\Feature\Content\Service\{ContentCatalog, SectionMedia};
use Vizyon\Feature\General\Model\GeneralContent;
use Vizyon\Feature\Media\Model\Media;
use Vizyon\Feature\Media\Service\MediaCleanup;
use Vizyon\Shared\Http\ApiException;
use Throwable;

/** Interprets general definitions and commits all custom values/media atomically. */
final class GeneralContentService
{
    /** Reuses the section interpreter, media staging and website language policy. */
    public function __construct(private EntityManagerInterface $manager, private ContentCatalog $catalog, private GeneralService $general,
        private SectionMedia $media, private MediaCleanup $cleanup) {}
    /** Reads without manufacturing database records; inactive locales cannot be selected. */
    public function read(?string $requested, ?User $actor = null): array
    {
        $catalog = $this->catalog->read(); $policy = $this->general->get()->presentation();
        $locale = $requested ?: $policy['language'];
        if ($locale !== null && !in_array($locale, $policy['languages'], true)) throw new ApiException(422, 'invalid_locale', 'Bitte eine aktive Inhaltssprache auswählen.');
        $record = $locale === null ? null : $this->manager->find(GeneralContent::class, $locale);
        return ['schemaHash' => $catalog['hash'], 'locale' => $locale, 'canEdit' => $locale !== null && $actor?->isActive() && $actor?->isAdmin(),
            'definitions' => (object) $catalog['general'], 'values' => ['version' => $record?->version() ?? 0],
            'elements' => (object) ($record?->elements() ?? SectionDefaults::values($catalog['general'], 'general@' . $locale)),
            'media' => array_map(static fn (Media $item) => $item->toArray(), $record?->media() ?? [])];
    }
    /** Exposes only saved, currently configured values to website integrations. */
    public function publicValues(string $locale): array
    {
        $data = $this->read($locale);
        $values = $this->project((array) $data['definitions'], (array) $data['elements']); $ids = SectionDefaults::mediaIds($values);
        return ['elements' => $values, 'media' => array_values(array_filter($data['media'], static fn (array $item) => isset($ids[$item['id']])))];
    }
    /** Validates first, optimizes files second and changes persistence only after success. */
    public function save(User $actor, ?string $locale, mixed $input, array $files): array
    {
        $data = $this->read($locale, $actor); $this->check($data, $input);
        $oldValues = (array) $data['elements']; $definitions = (array) $data['definitions'];
        $batch = $this->media->batch($files, SectionDefaults::mediaIds($oldValues));
        try {
            $values = (new SectionInput($batch->accept(...)))->values($definitions, $input['elements'], $oldValues);
            $errors = ElementCompleteness::errors($definitions, $values);
            if ($errors) throw new ApiException(422, 'general_content_incomplete', 'Bitte die markierten Pflichtfelder ergänzen.', $errors);
            $values = $batch->prepare($values, $definitions);
            $old = $this->manager->wrapInTransaction(fn () => $this->commit($actor, $data['locale'], $input, $values, $batch->items()));
        } catch (Throwable $error) { $batch->discard(); if ($error instanceof OptimisticLockException) throw $this->conflict(); throw $error; }
        foreach ($old as $item) { try { $this->cleanup->purge($item); } catch (Throwable $error) { error_log('General content cleanup: ' . $error->getMessage()); } }
        return $this->read($data['locale'], $actor);
    }
    private function check(array $data, mixed $input): void
    {
        if (!$data['canEdit']) throw new ApiException(403, 'general_content_forbidden', 'Nur Administratoren können allgemeine Inhalte in einer aktiven Sprache ändern.');
        if (!is_array($input) || array_diff(array_keys($input), ['version', 'schemaHash', 'elements']) || !is_int($input['version'] ?? null)
            || !is_array($input['elements'] ?? null) || strlen(json_encode($input, JSON_THROW_ON_ERROR)) > 1048576) throw new ApiException(422, 'invalid_general_content', 'Bitte gültige Inhalte mit maximal 1 MiB übermitteln.');
        if (($input['schemaHash'] ?? null) !== $data['schemaHash'] || $input['version'] !== $data['values']['version']) throw $this->conflict();
    }
    private function commit(User $actor, string $locale, array $input, array $values, array $prepared): array
    {
        if ($this->manager->find(SetupClaim::class, 1, LockMode::PESSIMISTIC_WRITE) === null) throw $this->conflict();
        $this->manager->refresh($actor); $record = $this->manager->find(GeneralContent::class, $locale);
        if ($record) $this->manager->refresh($record);
        $this->check($this->read($locale, $actor), $input);
        $record ??= new GeneralContent($locale); $old = $record->media(); $entities = [];
        foreach ($prepared as $item) { $this->manager->persist($item); $entities[$item->id()] = $item; }
        $refs = []; foreach (SectionDefaults::mediaIds($values) as $id) $refs[$id] = $entities[$id] ?? $this->manager->find(Media::class, $id) ?? throw $this->conflict();
        $record->replace($values, $refs); $this->manager->persist($record); $this->manager->flush();
        foreach ($old as $item) if (!isset($refs[$item->id()])) $this->cleanup->schedule($item);
        return $old;
    }
    private function project(array $definitions, array $values): array
    {
        $result = [];
        foreach ($definitions as $key => $definition) {
            $value = $values[$key] ?? null;
            if ($definition['type'] === 'container' && $value !== null) {
                $instances = ($definition['repeatable'] ?? false) ? $value : [$value];
                $instances = array_map(fn (array $item) => ['id' => $item['id'], 'elements' => $this->project($definition['elements'], $item['elements'])], $instances);
                $value = ($definition['repeatable'] ?? false) ? $instances : $instances[0];
            }
            $result[$key] = $value;
        }
        return $result;
    }
    private function conflict(): ApiException { return new ApiException(409, 'general_content_conflict', 'Die allgemeinen Inhalte oder die Config wurden geändert. Bitte neu laden und Änderungen abgleichen.'); }
}
