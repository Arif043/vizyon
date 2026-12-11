<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Service;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\{EntityManagerInterface, OptimisticLockException};
use Vizyon\Feature\Auth\Model\{SetupClaim, User};
use Vizyon\Feature\Blog\Model\{BlogComment, BlogInput, BlogPost, PostFields, PostImages, PublicationRules};
use Vizyon\Feature\Content\Service\{ContentService, SectionMedia};
use Vizyon\Feature\Content\Model\{SectionDefaults, SectionInput};
use Vizyon\Feature\Media\Model\Media;
use Vizyon\Feature\Media\Service\MediaCleanup;
use Vizyon\Shared\Http\ApiException;
use Throwable;

/** Saves immediately visible posts using the existing access, locale and version policies. */
final class BlogService
{
    /** Receives persistence and configured page authorization through DI. */
    public function __construct(private EntityManagerInterface $manager, private ContentService $content,
        private SectionMedia $media, private MediaCleanup $cleanup, private BlogPaths $paths) {}
    /** Lists configured blogs and their writable elements for the selected language. */
    public function catalog(User $actor, ?string $locale): array
    {
        $catalog = $this->content->overview($actor, $locale); $blogs = [];
        if ($catalog['locale'] === null) return ['locale' => null, 'blogs' => []];
        foreach ($catalog['pages'] as $page) {
            if (!$page['postsEnabled']) continue;
            $detail = $this->content->detail($actor, $page['key'], $catalog['locale']);
            if (!$detail['languageAvailable']) continue;
            $blogs[] = ['pageKey' => $page['key'], 'label' => $page['label'], 'canCreatePosts' => $detail['canEditPosts'],
                'elements' => $detail['blog']['elements']];
        }
        return ['locale' => $catalog['locale'], 'blogs' => $blogs];
    }
    /** Lists summaries with stable pagination; moderators also see each post's comments waiting for approval. */
    public function overview(User $actor, string $key, ?string $locale, int $offset, string $query = ''): array
    {
        $page = $this->context($actor, $key, $locale);
        $list = $this->manager->getRepository(BlogPost::class)->listing($key, $page['blog']['topic'], $page['locale'], $offset, $query);
        $pending = $actor->can('moderateComments')
            ? $this->manager->getRepository(BlogComment::class)->pendingByPost(array_column($list['posts'], 'id')) : null;
        foreach ($list['posts'] as &$post) $post['pendingComments'] = $pending === null ? null : ($pending[$post['id']] ?? 0);
        unset($post);
        return [...$this->metadata($page), ...$list];
    }
    /** Loads a draft only within its current configured scope. */
    public function detail(User $actor, string $key, ?string $locale, string $id): array
    {
        $page = $this->context($actor, $key, $locale);
        $post = $this->post($page, $id);
        return [...$this->metadata($page), 'post' => $page['canEdit'] ? PostFields::view($post, $page['blog']['elements'])
            : array_intersect_key($post->toArray(), array_flip(['id', 'title', 'version', 'status']))];
    }
    /** Applies create/update/delete atomically after refreshing actor permissions. */
    public function save(User $actor, string $key, ?string $locale, ?string $id, mixed $body, bool $delete = false, array $files = []): array
    {
        $page = $this->context($actor, $key, $locale, true);
        if ($id === null && !$delete) $body = $this->creation($page, $body);
        $input = BlogInput::fromInput($body, $page['schemaHash'], $delete);
        $post = $id === null ? null : $this->post($page, $id);
        if (($post?->version() ?? 0) !== $input->version) throw $this->conflict();
        $definitions = $page['blog']['elements'];
        $old = $post === null ? [] : PostFields::values($post, $definitions, $id);
        $batch = $this->media->batch($files, SectionDefaults::mediaIds([$old, $post?->toArray()['bodyDelta'] ?? []]));
        try {
            $values = $delete ? [] : (new SectionInput($batch->accept(...)))->values($definitions, $input->elements, $old);
            $delta = $delete ? null : PostImages::accept($input->bodyDelta, $batch->accept(...));
            if (!$delete) PublicationRules::check($definitions, $values, $input->body);
            $values = $batch->prepare($values, $delete ? [] : $definitions);
            $input = $input->withDelta(PostImages::resolve($delta, $batch->resolve(...), $batch->dimensions(...)));
            [$post, $previous] = $this->manager->wrapInTransaction(fn () => $this->write($actor, $page, $post, $input, $values, $batch->items(), $delete));
        } catch (Throwable $error) { $batch->discard(); if ($error instanceof OptimisticLockException) throw $this->conflict(); throw $error; }
        foreach ($previous as $item) { try { $this->cleanup->purge($item); } catch (Throwable $error) { error_log('Blog cleanup: ' . $error->getMessage()); } }
        return [...$this->metadata($page), 'post' => $delete ? null : PostFields::view($post, $definitions)];
    }
    private function write(User $actor, array $page, ?BlogPost $post, BlogInput $input, array $values, array $prepared, bool $delete): array
    {
        $this->guard($actor, $page, $post, $input->version);
        $post ??= new BlogPost($page['key'], $page['blog']['topic'], $page['locale']);
        $previous = $post->media(); $refs = $this->references([$values, $input->bodyDelta ?? []], $prepared);
        if ($delete) $post->unpublish();
        $post->content(PostFields::label($page['blog']['elements'], $values, $input->body), $input->body, $input->bodyDelta, $values, $refs);
        if (!$delete) $post->publish($values, $this->paths->reserve($post, $page));
        if ($delete) { $this->paths->forget($post); $this->manager->remove($post); }
        else $this->manager->persist($post);
        $this->manager->flush();
        foreach ($previous as $item) if (!isset($refs[$item->id()])) $this->cleanup->schedule($item);
        return [$post, $previous];
    }
    /** Publishes a saved snapshot or withdraws it, with the same permissions and conflict checks. */
    public function publication(User $actor, string $key, ?string $locale, string $id, mixed $body, bool $publish): array
    {
        $page = $this->context($actor, $key, $locale, true);
        $post = $this->post($page, $id);
        if ($body === null || $body === []) $body = ['version' => $post->version(), 'schemaHash' => $page['schemaHash']];
        $input = BlogInput::fromInput($body, $page['schemaHash'], true);
        if ($post->version() !== $input->version) throw $this->conflict();
        $values = $publish ? $this->publishable($page, $post) : [];
        try {
            $previous = $this->manager->wrapInTransaction(fn () => $this->transition($actor, $page, $post, $input->version, $publish, $values));
        } catch (OptimisticLockException) { throw $this->conflict(); }
        foreach ($previous as $item) { try { $this->cleanup->purge($item); } catch (Throwable $error) { error_log('Blog cleanup: ' . $error->getMessage()); } }
        return [...$this->metadata($page), 'post' => PostFields::view($post, $page['blog']['elements'])];
    }
    private function transition(User $actor, array $page, BlogPost $post, int $version, bool $publish, array $values): array
    {
        $this->guard($actor, $page, $post, $version); $previous = $post->media();
        if ($publish) $post->publish($values, $this->paths->reserve($post, $page));
        else $post->unpublish();
        $this->manager->flush();
        foreach ($previous as $item) $this->cleanup->schedule($item);
        return $previous;
    }
    private function publishable(array $page, BlogPost $post): array
    {
        $old = PostFields::values($post, $page['blog']['elements'], $post->toArray()['id']);
        $batch = $this->media->batch([], SectionDefaults::mediaIds($old));
        $values = (new SectionInput($batch->accept(...)))->values($page['blog']['elements'], $old, $old);
        PublicationRules::check($page['blog']['elements'], $values, $post->toArray()['body']);
        return $values;
    }
    private function guard(User $actor, array $page, ?BlogPost $post, int $version): void
    {
        if (!$this->manager->find(SetupClaim::class, 1, LockMode::PESSIMISTIC_WRITE)) throw new ApiException(409, 'setup_required', 'Bitte die Einrichtung abschließen.');
        $this->manager->refresh($actor);
        $current = $this->context($actor, $page['key'], $page['locale'], true);
        if ($current['schemaHash'] !== $page['schemaHash']) throw new ApiException(409, 'blog_config_changed', 'Die Config wurde geändert. Bitte neu laden.');
        if ($post !== null) $this->manager->refresh($post);
        if (($post?->version() ?? 0) !== $version) throw $this->conflict();
    }
    private function references(array $values, array $prepared): array
    {
        $refs = []; $staged = [];
        foreach ($prepared as $item) { $this->manager->persist($item); $staged[$item->id()] = $item; }
        foreach (SectionDefaults::mediaIds($values) as $id) {
            $item = $staged[$id] ?? $this->manager->find(Media::class, $id);
            if (!$item?->ready()) throw $this->conflict();
            $refs[$id] = $item;
        }
        return $refs;
    }
    /** Supplies defaults for creation requests without editor concurrency tokens. */
    private function creation(array $page, mixed $body): mixed
    {
        if (!is_array($body) || array_key_exists('version', $body) || array_key_exists('schemaHash', $body) || !is_array($body['elements'] ?? [])) return $body;
        $defaults = SectionDefaults::values($page['blog']['elements'], bin2hex(random_bytes(16)));
        return [...$body, 'version' => 0, 'schemaHash' => $page['schemaHash'],
            'elements' => array_replace($defaults, $body['elements'] ?? [])];
    }
    private function context(User $actor, string $key, ?string $locale, bool $write = false): array
    {
        $page = $this->content->detail($actor, $key, $locale);
        $page['canEdit'] = $page['canEditPosts'];
        if (!$page['blog'] || !$page['languageAvailable']) throw new ApiException(404, 'blog_not_found', 'Für diese Seite und Sprache ist kein Blog konfiguriert.');
        if ($write && !$page['canEdit']) throw new ApiException(403, 'blog_forbidden', 'Nur Administratoren und Redakteure können Beiträge bearbeiten.');
        return $page;
    }
    private function post(array $page, string $id): BlogPost
    {
        return $this->manager->getRepository(BlogPost::class)->findOneBy(['id' => $id, 'pageKey' => $page['key'],
            'topic' => $page['blog']['topic'], 'locale' => $page['locale']]) ?? throw new ApiException(404, 'blog_post_not_found', 'Dieser Beitrag ist in diesem Blog nicht vorhanden.');
    }
    private function metadata(array $page): array
    {
        return array_intersect_key($page, array_flip(['key', 'label', 'locale', 'canEdit', 'schemaHash', 'blog']));
    }
    private function conflict(): ApiException { return new ApiException(409, 'blog_conflict', 'Der Beitrag wurde inzwischen geändert. Bitte neu laden und Änderungen abgleichen.'); }
}
