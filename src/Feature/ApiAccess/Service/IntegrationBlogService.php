<?php

declare(strict_types=1);

namespace Vizyon\Feature\ApiAccess\Service;

use Vizyon\Feature\ApiAccess\Model\IntegrationInput;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Blog\Model\BlogPostRepository;
use Vizyon\Feature\Blog\Service\{BlogService, CommentService};
use Vizyon\Feature\Content\Model\SectionDefaults;
use Vizyon\Feature\Content\Service\ContentService;
use Vizyon\Shared\Http\ApiException;

/** Adapts external requests to existing use cases; authorization and persistence stay in the CMS. */
final readonly class IntegrationBlogService
{
    /** Receives use cases and a repository that resolves immutable post scope only. */
    public function __construct(private BlogService $blog, private CommentService $comments, private ContentService $content,
        private BlogPostRepository $posts) {}

    /** Discovers available blogs and their custom element definitions without internal config tokens. */
    public function blogs(User $actor, ?string $locale): array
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

    /** Lists titles within one configured blog and language. */
    public function listing(User $actor, string $key, ?string $locale, array $query): array
    {
        $data = $this->blog->overview($actor, $key, $locale, $query['offset'], $query['q']);
        return ['pageKey' => $data['key'], 'locale' => $data['locale'], 'posts' => array_map($this->document(...), $data['posts']),
            'total' => $data['total'], 'offset' => $data['offset'], 'limit' => $data['limit']];
    }

    /** Resolves the owning page and language server-side, then applies normal detail permissions. */
    public function read(User $actor, string $id): array
    {
        $scope = $this->scope($id);
        $data = $this->blog->detail($actor, $scope['pageKey'], $scope['locale'], $id);
        return [...$scope, ...$this->document($data['post'])];
    }

    /** Creates a draft with server-owned config/version tokens, never an implicit publication. */
    public function create(User $actor, array $input): array
    {
        $page = $this->content->detail($actor, $input['pageKey'], $input['locale'] ?? null);
        if (!$page['blog']) throw new ApiException(404, 'blog_not_found', 'Für diese Seite ist kein Blog konfiguriert.');
        $defaults = SectionDefaults::values($page['blog']['elements'], bin2hex(random_bytes(16)));
        $payload = ['version' => 0, 'schemaHash' => $page['schemaHash'], 'body' => $input['body'] ?? '',
            'elements' => array_replace($defaults, $input['elements'] ?? [])];
        if (array_key_exists('bodyDelta', $input)) $payload['bodyDelta'] = $input['bodyDelta'];
        $data = $this->blog->save($actor, $input['pageKey'], $page['locale'], null, $payload);
        return ['pageKey' => $page['key'], 'locale' => $data['locale'], ...$this->document($data['post'])];
    }

    /** Publishes the saved snapshot through normal authorization, validation and conflict checks. */
    public function publish(User $actor, string $id): array
    {
        $scope = $this->scope($id);
        $current = $this->blog->detail($actor, $scope['pageKey'], $scope['locale'], $id);
        $input = ['version' => $current['post']['version'], 'schemaHash' => $current['schemaHash']];
        $data = $this->blog->publication($actor, $scope['pageKey'], $scope['locale'], $id, $input, true);
        return [...$scope, ...$this->document($data['post'])];
    }

    /** Reads moderation queues under the token owner's current permissions. */
    public function comments(User $actor, string $id, int $offset, ?string $status): array
    {
        $scope = $this->scope($id);
        $data = $this->comments->overview($actor, $scope['pageKey'], $scope['locale'], $id, $offset, $status);
        return ['postId' => $id, ...$scope, ...array_intersect_key($data, array_flip(['comments', 'total', 'offset', 'limit']))];
    }

    /** Keeps configured moderation, abuse protection and retry semantics intact. */
    public function comment(User $actor, string $id, mixed $body, string $address): array
    {
        $scope = $this->scope($id);
        $input = IntegrationInput::comment($body, $actor->toArray()['fullName']);
        $receipt = $this->comments->submit($scope['pageKey'], $scope['locale'], $id, $input, $address, $actor);
        return ['postId' => $id, 'requestId' => $input['requestId'], ...$receipt];
    }

    private function scope(string $id): array
    {
        return $this->posts->identity($id) ?? throw new ApiException(404, 'blog_post_not_found', 'Dieser Beitrag ist nicht vorhanden.');
    }
    private function document(array $post): array
    {
        return array_intersect_key($post, array_flip(['id', 'title', 'body', 'bodyDelta', 'elements', 'status', 'slug',
            'publishedAt', 'createdAt', 'updatedAt', 'media', 'commentCount']));
    }
}
