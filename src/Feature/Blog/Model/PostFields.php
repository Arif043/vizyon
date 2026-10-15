<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Model;

use Vizyon\Feature\Content\Model\SectionDefaults;

/** Maps configurable per-post fields without treating title or excerpt as fixed inputs. */
final class PostFields
{
    /** Adopts old title/excerpt only if the config explicitly defines matching text fields. */
    public static function values(?BlogPost $post, array $definitions, string $seed): array
    {
        if ($post?->elements() !== null) return $post->elements();
        $values = SectionDefaults::values($definitions, $seed);
        foreach (['title', 'excerpt'] as $key) {
            if (($definitions[$key]['type'] ?? '') === 'text' && ($post?->toArray()[$key] ?? '') !== '') $values[$key] = $post->toArray()[$key];
        }
        return $values;
    }
    /** Generates a list label, not another mandatory post field. */
    public static function label(array $definitions, array $values, string $body): string
    {
        if (($definitions['title']['type'] ?? '') === 'text' && trim($values['title'] ?? '') !== '') return self::short($values['title']);
        foreach ($definitions as $key => $definition) {
            if ($definition['type'] === 'text' && trim($values[$key] ?? '') !== '') return self::short($values[$key]);
        }
        return self::short(trim($body) ?: 'Leerer Beitrag');
    }
    private static function short(string $text): string { preg_match('/\A.{0,160}/us', $text, $match); return str_replace(["\r", "\n"], ' ', $match[0]); }
    /** Shapes the post editor's safe administrative payload. */
    public static function view(BlogPost $post, array $definitions): array
    {
        $data = $post->toArray(); unset($data['excerpt']);
        return [...$data, 'commentCount' => $post->commentCount(), 'elements' => self::values($post, $definitions, $data['id']),
            'media' => array_map(static fn ($media): array => $media->toArray(), $post->media())];
    }
}
