<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Model;

use RuntimeException;
use Vizyon\Feature\Content\Model\ElementDefinitions;

/** Keeps each page's blog identity and CMS label under configuration control. */
final class BlogDefinition
{
    /** Accepts the explicit blog definition and the older posts-enabled shorthand. */
    public static function forPage(string $key, array $page): ?array
    {
        $blog = $page['blog'] ?? null;
        if ($blog === null && ($page['posts']['enabled'] ?? false)) {
            $blog = ['topic' => $key, 'label' => 'Blog', 'commentsEnabled' => $page['posts']['commentsEnabled'] ?? false];
        }
        if ($blog === null) return null;
        if (!is_array($blog) || array_diff(array_keys($blog), ['topic', 'label', 'commentsEnabled', 'elements'])
            || !is_string($blog['topic'] ?? null) || !preg_match('/\A[a-z][a-z0-9_]{0,79}\z/', $blog['topic'])
            || !is_string($blog['label'] ?? 'Blog') || !preg_match('/\A[^<>\p{C}]{1,200}\z/u', $blog['label'] ?? 'Blog')
            || trim($blog['label'] ?? 'Blog') === '' || !is_bool($blog['commentsEnabled'] ?? false)) throw new RuntimeException('Invalid blog definition.');
        if (!is_array($blog['elements'] ?? [])) throw new RuntimeException('Invalid blog elements.');
        return ['topic' => $blog['topic'], 'label' => $blog['label'] ?? 'Blog', 'commentsEnabled' => $blog['commentsEnabled'] ?? false,
            'elements' => ElementDefinitions::map($blog['elements'] ?? [])];
    }
}
