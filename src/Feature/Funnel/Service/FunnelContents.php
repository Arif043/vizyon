<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Doctrine\ORM\EntityManagerInterface;
use Throwable;
use Vizyon\Feature\Content\Model\SectionDefaults;
use Vizyon\Feature\Content\Service\{ContentCatalog, SectionMedia};
use Vizyon\Feature\Download\Model\DownloadOffer;
use Vizyon\Feature\Funnel\Model\{FunnelTemplate, HookContent};
use Vizyon\Feature\Media\Model\Media;
use Vizyon\Feature\Media\Service\MediaCleanup;

/**
 * The hook contents of one save: checked against the funnel template of the sign-up page, uploads staged and optimized
 * like blog posts (SectionMedia) and the media owned by the offer kept in step with what its hooks still use.
 */
final class FunnelContents
{
    private ?SectionMedia $uploads = null;
    /** The page key and template of the hooks that were read, or null with the standard fields. */
    private ?array $template = null;

    /** Receives persistence, the config, the shared upload pipeline and reference-safe deletion. */
    public function __construct(private EntityManagerInterface $manager, private ContentCatalog $catalog,
        private SectionMedia $media, private MediaCleanup $cleanup) {}

    /** An isolated instance for one save; media the offer's hooks already use may be referenced again. */
    public function batch(array $files, DownloadOffer $offer): self
    {
        $batch = clone $this;
        $batch->uploads = $this->media->batch($files, SectionDefaults::mediaIds(array_column($offer->hooks(), 'content')));
        return $batch;
    }

    /** With a funnel template on the sign-up page, every sent hook is checked against its elements. */
    public function read(DownloadOffer $offer, mixed $sent, array &$values, array &$errors): void
    {
        $pageKey = $values['pages']['optin'];
        $template = FunnelTemplate::forPage($this->catalog->read()['pages'][$pageKey] ?? []);
        if ($template === null || empty($values['hooks']) || !is_array($sent)) return;
        $this->template = [$pageKey, $template['elements']];
        $stored = array_column($offer->hooks(), null, 'id');
        foreach ($values['hooks'] as $index => &$hook) {
            $hook['content'] = HookContent::read((array) ($sent[$index] ?? []), $stored[$hook['id']] ?? [], $pageKey, $template,
                "optin.hooks.{$index}.values", $this->uploads->accept(...), $errors);
        }
    }

    /** Optimizes all uploads and puts their media ids into the read contents; unassigned files are refused. */
    public function prepare(array $values): array
    {
        [$pageKey, $elements] = $this->template ?? ['', []];
        $elements = array_filter($elements, static fn (array $definition, string $key): bool => !FunnelTemplate::shared($key, $definition), ARRAY_FILTER_USE_BOTH);
        $hooks = $pageKey === '' ? [] : array_map(static fn (array $hook): array => ['elements' => $hook['content'][$pageKey]], $values['hooks']);
        $definitions = ['hooks' => ['type' => 'container', 'repeatable' => true, 'elements' => $elements]];
        $prepared = $this->uploads->prepare(['hooks' => $hooks], $definitions)['hooks'];
        foreach ($prepared as $index => $hook) $values['hooks'][$index]['content'][$pageKey] = $hook['elements'];
        return $values;
    }

    /** Commits uploads with the offer inside the caller's transaction. @return list<Media> the media no hook uses anymore */
    public function store(DownloadOffer $offer): array
    {
        foreach ($this->uploads->items() as $item) $this->manager->persist($item);
        $freed = $offer->ownHookMedia(array_values($this->uploads->items()));
        $this->manager->flush();
        foreach ($freed as $item) $this->cleanup->schedule($item);
        $this->manager->flush();
        return $freed;
    }

    /** Removes the staged files of a refused or failed save. */
    public function discard(): void { $this->uploads->discard(); }

    /** Deletes freed files; a failure stays retryable for the media worker. @param list<Media> $freed */
    public function purge(array $freed): void
    {
        foreach ($freed as $item) {
            try { $this->cleanup->purge($item); } catch (Throwable $error) { error_log('Funnel media cleanup: ' . $error->getMessage()); }
        }
    }

    /** The media of the hooks as the dashboard needs them for previews. */
    public function media(DownloadOffer $offer): array
    {
        return array_map(static fn (Media $media): array => $media->toArray(), $offer->hookMedia());
    }
}
