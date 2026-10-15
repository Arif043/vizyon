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
    /** Returns approved display data only; disabled blogs expose no stored comments. */
    public function publicList(string $key, ?string $locale, string $id, int $offset): array
    {
        $scope = $this->scope->read($key, $locale, $id, true);
        $list = $scope['enabled'] ? $this->manager->getRepository(BlogComment::class)->listing($scope['post'], $offset, false)
            : ['comments' => [], 'total' => 0, 'offset' => $offset, 'limit' => 50];
        return ['enabled' => $scope['enabled'], ...$list];
    }
    /** Creates pending comments without requiring or granting a CMS account. */
    public function submit(string $key, ?string $locale, string $id, mixed $body, string $address): array
    {
        $scope = $this->scope->read($key, $locale, $id, true); $this->scope->enabled($scope);
        $input = CommentInput::fromInput($body);
        if ($this->duplicate($scope['post'], $input)) return ['submitted' => true];
        $this->limiter->consume($address);
        $this->manager->wrapInTransaction(function () use ($key, $locale, $id, $input, $scope): void {
            $this->lock(); $this->manager->refresh($scope['post']);
            $current = $this->scope->read($key, $locale, $id, true); $this->scope->enabled($current);
            if (!$this->duplicate($current['post'], $input)) $this->manager->persist(new BlogComment($current['post'], $input));
        });
        return ['submitted' => true];
    }
    /** Moderation stays available for retained comments even after the frontend is disabled. */
    public function overview(User $actor, string $key, ?string $locale, string $id, int $offset, ?string $status): array
    {
        $this->scope->authorize($actor); $scope = $this->scope->read($key, $locale, $id, false);
        return ['enabled' => $scope['enabled'], 'schemaHash' => $scope['schemaHash'],
            ...$this->manager->getRepository(BlogComment::class)->listing($scope['post'], $offset, true, $status)];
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
    private function duplicate(\Vizyon\Feature\Blog\Model\BlogPost $post, CommentInput $input): bool
    {
        $existing = $this->manager->getRepository(BlogComment::class)->findOneBy(['post' => $post, 'requestId' => $input->requestId]);
        if ($existing !== null && !$existing->matches($input)) throw new ApiException(409, 'comment_request_conflict', 'Diese Anfrage wurde bereits mit einem anderen Text verwendet. Bitte prüfe deinen Text und sende ihn bei Bedarf erneut.');
        return $existing !== null;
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
