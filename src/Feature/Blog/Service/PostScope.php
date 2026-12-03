<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Service;

use Vizyon\Feature\Blog\Model\BlogPostRepository;
use Vizyon\Shared\Http\ApiException;

/** Resolves the owning page and language of a post before the use case checks access. */
final readonly class PostScope
{
    /** Receives the repository used to resolve post identity. */
    public function __construct(private BlogPostRepository $posts) {}

    /** Optional caller context must match the saved post. */
    public function resolve(string $id, array $expected): array
    {
        $locale = self::locale($expected['locale'] ?? null);
        $key = isset($expected['pageKey']) ? self::pageKey($expected['pageKey']) : null;
        $scope = $this->posts->identity($id);
        if ($scope === null || ($locale !== null && $scope['locale'] !== $locale) || ($key !== null && $scope['pageKey'] !== $key)) {
            throw new ApiException(404, 'blog_post_not_found', 'Dieser Beitrag ist hier nicht vorhanden.');
        }
        return $scope;
    }

    /** Validates a configured page identifier. */
    public static function pageKey(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/\A[a-z][a-z0-9_]{0,79}\z/', $value)) {
            throw new ApiException(422, 'invalid_page_key', 'Bitte einen gültigen Seitenschlüssel angeben.');
        }
        return $value;
    }

    /** An omitted locale uses the configured default or the post locale. */
    public static function locale(mixed $value): ?string
    {
        if ($value !== null && (!is_string($value) || strlen($value) > 12 || !preg_match('/\A[a-zA-Z]{2,3}(?:-[a-zA-Z0-9]{2,8})*\z/', $value))) {
            throw new ApiException(422, 'invalid_locale', 'Bitte eine gültige Inhaltssprache auswählen.');
        }
        return $value;
    }
}
