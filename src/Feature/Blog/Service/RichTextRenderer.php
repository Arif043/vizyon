<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Service;

use Vizyon\Feature\Blog\Model\RichText;

/** Produces safe semantic HTML exclusively from validated Delta text and allowlisted tags. */
final class RichTextRenderer
{
    /** Revalidates stored documents before rendering; legacy text remains escaped. */
    public static function render(?array $delta, string $plainText = ''): string
    {
        if ($delta === null) return '<p>' . nl2br(self::escape($plainText), false) . '</p>';
        $html = ''; $line = ''; $list = null;
        foreach (RichText::validate($delta)['ops'] as $op) {
            $parts = explode("\n", $op['insert']); $attributes = $op['attributes'] ?? [];
            foreach ($parts as $index => $part) {
                if ($index > 0) { $html .= self::line($line, $attributes, $list); $line = ''; }
                $line .= self::inline($part, $attributes);
            }
        }
        return $html . ($list === null ? '' : '</' . $list . '>');
    }
    private static function line(string $text, array $attributes, ?string &$list): string
    {
        $next = isset($attributes['list']) ? ($attributes['list'] === 'ordered' ? 'ol' : 'ul') : null;
        $prefix = $list !== $next ? ($list === null ? '' : '</' . $list . '>') . ($next === null ? '' : '<' . $next . '>') : '';
        $list = $next;
        $tag = $list !== null ? 'li' : (isset($attributes['header']) ? 'h' . $attributes['header'] : (isset($attributes['blockquote']) ? 'blockquote' : 'p'));
        return $prefix . '<' . $tag . '>' . ($text === '' ? '<br>' : $text) . '</' . $tag . '>';
    }
    private static function inline(string $text, array $attributes): string
    {
        if ($text === '') return '';
        $html = self::escape($text);
        foreach (['bold' => 'strong', 'italic' => 'em', 'underline' => 'u', 'strike' => 's'] as $key => $tag) {
            if ($attributes[$key] ?? false) $html = '<' . $tag . '>' . $html . '</' . $tag . '>';
        }
        if (isset($attributes['link'])) $html = '<a href="' . self::escape($attributes['link']) . '">' . $html . '</a>';
        return $html;
    }
    private static function escape(string $text): string { return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
}
