<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Service;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\{EntityManagerInterface, OptimisticLockException};
use Vizyon\Feature\Auth\Model\{SetupClaim, User};
use Vizyon\Feature\Blog\Model\{BlogComment, CommentInput};
use Vizyon\Shared\Http\ApiException;

/** Coordinates optional guest submissions and explicit versioned moderation. */
final class CommentService
{
    /** Receives persistence, feature policy and a separate abuse budget. */
    public function __construct(private EntityManagerInterface $manager, private CommentScope $scope, private CommentRateLimiter $limiter) {}
    /** Fills optional comment metadata for authenticated authors. */
    public function create(User $actor, string $key, string $locale, string $id, mixed $body, string $address): array
    {
        if (!is_array($body)) throw new ApiException(422, 'invalid_comment', 'Ungültige Kommentardaten.');
        $body['authorName'] ??= $actor->toArray()['fullName'];
        $body['requestId'] ??= bin2hex(random_bytes(16));
        return ['postId' => $id, 'requestId' => $body['requestId'], ...$this->submit($key, $locale, $id, $body, $address, $actor)];
    }
    /** Returns approved display data only; disabled blogs expose no stored comments. */
    public function publicList(string $key, ?string $locale, string $id, int $offset): array
    {
        $scope = $this->scope->read($key, $locale, $id, true);
        $list = $scope['enabled'] ? $this->manager->getRepository(BlogComment::class)->listing($scope['post'], $offset, false)
            : ['comments' => [], 'total' => 0, 'offset' => $offset, 'limit' => 50];
        return ['enabled' => $scope['enabled'], 'moderationRequired' => $scope['post']->commentMode() !== 'direct', ...$list];
    }
    /** Applies the current per-post policy under the shared lock, including idempotent retries. */
    public function submit(string $key, ?string $locale, string $id, mixed $body, string $address, ?User $actor = null): array
    {
        if ($actor !== null) $this->scope->authorize($actor);
        $scope = $this->scope->read($key, $locale, $id, true); $this->scope->enabled($scope);
        $input = CommentInput::fromInput($body);
        if ($existing = $this->duplicate($scope['post'], $input)) return $this->receipt($existing);
        $this->limiter->consume($address);
        $comment = $this->manager->wrapInTransaction(function () use ($key, $locale, $id, $input, $scope, $actor): BlogComment {
            $this->lock(); $this->manager->refresh($scope['post']);
            if ($actor !== null) { $this->manager->refresh($actor); $this->scope->authorize($actor); }
            $current = $this->scope->read($key, $locale, $id, true); $this->scope->enabled($current);
            $comment = $this->duplicate($current['post'], $input);
            if ($comment === null) { $comment = new BlogComment($current['post'], $input); $this->manager->persist($comment); }
            return $comment;
        });
        return $this->receipt($comment);
    }
    /** Moderation stays available for retained comments even after the frontend is disabled. */
    public function overview(User $actor, string $key, ?string $locale, string $id, int $offset, ?string $status): array
    {
        $this->scope->authorize($actor); $scope = $this->scope->read($key, $locale, $id, false);
        return ['enabled' => $scope['enabled'], 'canConfigure' => $actor->can('managePosts'), 'commentMode' => $scope['post']->commentMode(),
            'postVersion' => $scope['post']->version(), 'schemaHash' => $scope['schemaHash'],
            ...$this->manager->getRepository(BlogComment::class)->listing($scope['post'], $offset, true, $status)];
    }
    /** Changes only comment acceptance; existing comments and published content remain untouched. */
    public function settings(User $actor, string $key, ?string $locale, string $id, mixed $input): array
    {
        $this->scope->authorize($actor);
        $this->requireSettingsPermission($actor);
        if (!is_array($input) || !in_array($input['commentMode'] ?? null, ['disabled', 'moderated', 'direct'], true)) throw new ApiException(422, 'invalid_comment_mode', 'Bitte einen gültigen Kommentarmodus auswählen.');
        $mode = $input['commentMode']; unset($input['commentMode']);
        $initial = $this->scope->read($key, $locale, $id, false); $this->tokens($input, $initial['schemaHash']);
        if ($initial['post']->version() !== $input['version']) throw $this->conflict();
        try {
            $this->manager->wrapInTransaction(function () use ($actor, $key, $locale, $id, $input, $mode): void {
                $this->lock(); $this->manager->refresh($actor); $this->scope->authorize($actor);
                $this->requireSettingsPermission($actor);
                $scope = $this->scope->read($key, $locale, $id, false); $this->tokens($input, $scope['schemaHash']);
                $this->manager->refresh($scope['post']);
                if ($scope['post']->version() !== $input['version']) throw $this->conflict();
                $scope['post']->changeCommentMode($mode);
            });
        } catch (OptimisticLockException) { throw $this->conflict(); }
        return $this->overview($actor, $key, $locale, $id, 0, null);
    }
    private function requireSettingsPermission(User $actor): void
    {
        if (!$actor->can('managePosts')) throw new ApiException(403, 'comments_settings_forbidden', 'Nur Administratoren und Redakteure können die Kommentarfunktion einstellen.');
    }
    /** Rechecks permissions and comment versions under the same lock as publication/removal. */
    public function moderate(User $actor, string $key, ?string $locale, string $id, string $commentId, string $action, mixed $input): array
    {
        if (!in_array($action, ['approve', 'hide', 'delete'], true)) throw new ApiException(422, 'invalid_comment_action', 'Ungültige Moderationsaktion.');
        $this->scope->authorize($actor); $scope = $this->scope->read($key, $locale, $id, false);
        $this->tokens($input, $scope['schemaHash']);
        $comment = $this->manager->getRepository(BlogComment::class)->findOneBy(['id' => $commentId, 'post' => $scope['post']])
            ?? throw new ApiException(404, 'comment_not_found', 'Dieser Kommentar ist nicht vorhanden.');
        if ($comment->version() !== $input['version']) throw $this->conflict();
        try { $this->manager->wrapInTransaction(fn () => $this->write($actor, $key, $locale, $id, $comment, $action, $input)); }
        catch (OptimisticLockException) { throw $this->conflict(); }
        return ['comment' => $action === 'delete' ? null : $comment->toArray(true)];
    }
    private function write(User $actor, string $key, ?string $locale, string $id, BlogComment $comment, string $action, array $input): void
    {
        $this->lock(); $this->manager->refresh($actor); $this->scope->authorize($actor);
        $current = $this->scope->read($key, $locale, $id, false); $this->tokens($input, $current['schemaHash']);
        $this->manager->refresh($comment);
        if ($comment->version() !== $input['version']) throw $this->conflict();
        if ($action === 'delete') { $current['post']->removeComment($comment); $this->manager->remove($comment); }
        else $comment->moderate($action === 'approve');
    }
    private function receipt(BlogComment $comment): array { return ['submitted' => true, 'published' => $comment->toArray(true)['status'] === 'approved']; }
    private function duplicate(\Vizyon\Feature\Blog\Model\BlogPost $post, CommentInput $input): ?BlogComment
    {
        $existing = $this->manager->getRepository(BlogComment::class)->findOneBy(['post' => $post, 'requestId' => $input->requestId]);
        if ($existing !== null && !$existing->matches($input)) throw new ApiException(409, 'comment_request_conflict', 'Diese Anfrage wurde bereits mit einem anderen Text verwendet. Bitte prüfe deinen Text und sende ihn bei Bedarf erneut.');
        return $existing;
    }
    private function tokens(mixed $input, string $hash): void
    {
        if (!is_array($input) || array_diff(array_keys($input), ['version', 'schemaHash']) || !is_int($input['version'] ?? null)
            || $input['version'] < 1) throw new ApiException(422, 'invalid_comment', 'Ungültige Moderationsdaten.');
        if (($input['schemaHash'] ?? null) !== $hash) throw new ApiException(409, 'comment_config_changed', 'Die Config wurde geändert. Bitte die Kommentare neu laden.');
    }
    private function lock(): void
    {
        if (!$this->manager->find(SetupClaim::class, 1, LockMode::PESSIMISTIC_WRITE)) throw new ApiException(409, 'setup_required', 'Bitte die Einrichtung abschließen.');
    }
    private function conflict(): ApiException { return new ApiException(409, 'comment_conflict', 'Dieser Kommentar wurde inzwischen geändert. Bitte die Kommentare neu laden.'); }
}
