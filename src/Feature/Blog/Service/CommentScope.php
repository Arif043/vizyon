<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Blog\Model\{BlogDefinition, BlogPost};
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\General\Service\GeneralService;
use Vizyon\Shared\Http\ApiException;

/** Applies configured page/topic/language boundaries independently of draft-edit permissions. */
final class CommentScope
{
    /** Receives file-based definitions, active languages and Doctrine. */
    public function __construct(private EntityManagerInterface $manager, private ContentCatalog $catalog, private GeneralService $general) {}
    /** Resolves an existing post; public requests cannot discover drafts or withdrawn posts. */
    public function read(string $key, ?string $locale, string $id, bool $public): array
    {
        $catalog = $this->catalog->read(); $page = $catalog['pages'][$key] ?? null;
        $blog = $page === null ? null : BlogDefinition::forPage($key, $page);
        $presentation = $this->general->get()->presentation(); $locale ??= $presentation['language'];
        if ($blog === null || !in_array($locale, $presentation['languages'], true) || (isset($page['paths']) && !isset($page['paths'][$locale]))) throw $this->missing();
        $post = $this->manager->getRepository(BlogPost::class)->findOneBy(['id' => $id, 'pageKey' => $key, 'topic' => $blog['topic'], 'locale' => $locale]);
        if ($post === null || ($public && $post->publication() === null)) throw $this->missing();
        return ['key' => $key, 'locale' => $locale, 'schemaHash' => $catalog['hash'], 'configured' => $blog['commentsEnabled'],
            'enabled' => $blog['commentsEnabled'] && $post->commentMode() !== 'disabled', 'post' => $post];
    }
    /** All three CMS groups may moderate, but suspended identities cannot. */
    public function authorize(User $actor): void
    {
        if (!$actor->isActive()) throw new ApiException(403, 'comments_forbidden', 'Dein Zugang darf keine Kommentare moderieren.');
    }
    /** Disabled features reject direct requests as well as hidden frontend forms. */
    public function enabled(array $scope): void
    {
        if (!$scope['enabled']) throw new ApiException(403, 'comments_disabled', 'Die Kommentarfunktion ist für diesen Beitrag deaktiviert.');
    }
    private function missing(): ApiException { return new ApiException(404, 'comment_post_not_found', 'Dieser Beitrag ist hier nicht verfügbar.'); }
}
