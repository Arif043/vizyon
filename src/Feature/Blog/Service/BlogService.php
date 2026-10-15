<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Service;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\{EntityManagerInterface, OptimisticLockException};
use Vizyon\Feature\Auth\Model\{SetupClaim, User};
use Vizyon\Feature\Blog\Model\{BlogInput, BlogPost};
use Vizyon\Feature\Content\Service\ContentService;
use Vizyon\Shared\Http\ApiException;

/** Coordinates private blog drafts using the existing page access and locale policy. */
final class BlogService
{
    /** Receives persistence and configured page authorization through DI. */
    public function __construct(private EntityManagerInterface $manager, private ContentService $content) {}
    /** Lists summaries with stable pagination, without manufacturing posts. */
    public function overview(User $actor, string $key, ?string $locale, int $offset): array
    {
        $page = $this->context($actor, $key, $locale);
        return [...$this->metadata($page), ...$this->manager->getRepository(BlogPost::class)
            ->listing($key, $page['blog']['topic'], $page['locale'], $offset)];
    }
    /** Loads a draft only within its current configured scope. */
    public function detail(User $actor, string $key, ?string $locale, string $id): array
    {
        $page = $this->context($actor, $key, $locale);
        return [...$this->metadata($page), 'post' => $this->post($page, $id)->toArray()];
    }
    /** Applies create/update/delete atomically after refreshing actor permissions. */
    public function save(User $actor, string $key, ?string $locale, ?string $id, mixed $body, bool $delete = false): array
    {
        $page = $this->context($actor, $key, $locale, true);
        $input = BlogInput::fromInput($body, $page['schemaHash'], $delete);
        try {
            $post = $this->manager->wrapInTransaction(fn () => $this->write($actor, $key, $locale, $id, $input, $page['schemaHash'], $delete));
        } catch (OptimisticLockException) { throw $this->conflict(); }
        return [...$this->metadata($page), 'post' => $delete ? null : $post->toArray()];
    }
    private function write(User $actor, string $key, ?string $locale, ?string $id, BlogInput $input, string $hash, bool $delete): BlogPost
    {
        if (!$this->manager->find(SetupClaim::class, 1, LockMode::PESSIMISTIC_WRITE)) throw new ApiException(409, 'setup_required', 'Bitte die Einrichtung abschließen.');
        $this->manager->refresh($actor);
        $page = $this->context($actor, $key, $locale, true);
        if ($page['schemaHash'] !== $hash) throw new ApiException(409, 'blog_config_changed', 'Die Config wurde geändert. Bitte neu laden.');
        $post = $id === null ? null : $this->post($page, $id);
        if ($post !== null) $this->manager->refresh($post);
        if (($post?->version() ?? 0) !== $input->version) throw $this->conflict();
        $post ??= new BlogPost($key, $page['blog']['topic'], $page['locale']);
        if ($delete) $this->manager->remove($post);
        else { $post->replace($input->title, $input->excerpt, $input->body); $this->manager->persist($post); }
        return $post;
    }
    private function context(User $actor, string $key, ?string $locale, bool $write = false): array
    {
        $page = $this->content->detail($actor, $key, $locale);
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
