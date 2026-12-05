<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Service;

use Vizyon\Feature\Blog\Model\{PostImage, RichText};

/** Produces safe semantic HTML exclusively from validated Delta text and allowlisted tags. */
final class RichTextRenderer
{
    /**
     * Revalidates stored documents before rendering; legacy text remains escaped.
     * @param array<string, ?string> $media media ID => URL of the document's ready media; unknown images are left out
     */
    public static function render(?array $delta, string $plainText = '', array $media = []): string
    {
        if ($delta === null) return '<p>' . nl2br(self::escape($plainText), false) . '</p>';
        $html = ''; $line = ''; $list = null;
        foreach (RichText::validate($delta)['ops'] as $op) {
            if (is_array($op['insert'])) {
                $html .= ($line === '' ? '' : self::line($line, [], $list)) . self::close($list) . self::figure($op['insert'][PostImage::NAME], $media);
                $line = ''; continue;
            }
            $parts = explode("\n", $op['insert']); $attributes = $op['attributes'] ?? [];
            foreach ($parts as $index => $part) {
                if ($index > 0) { $html .= self::line($line, $attributes, $list); $line = ''; }
                $line .= self::inline($part, $attributes);
            }
        }
        // Quill keeps an empty last line after a trailing image; empty lines at the end never carry content.
        return preg_replace('~(?:<p><br></p>)+$~', '', $html . self::close($list)) ?? '';
    }
    /** @param-out null $list */
    private static function close(?string &$list): string
    {
        $html = $list === null ? '' : '</' . $list . '>';
        $list = null;
        return $html;
    }
    /** A figure with lazy loading; known pixel sizes let the page reserve the image's space. */
    private static function figure(array $image, array $media): string
    {
        $url = $media[$image['mediaId'] ?? ''] ?? null;
        if (!is_string($url)) return '';
        $size = isset($image['width'], $image['height']) ? ' width="' . $image['width'] . '" height="' . $image['height'] . '"' : '';
        $caption = trim($image['caption'] ?? '');
        return '<figure class="post-image' . (($image['size'] ?? 'text') === 'wide' ? ' post-image-wide' : '') . '">'
            . '<img src="' . self::escape($url) . '" alt="' . self::escape($image['alt'] ?? '') . '"' . $size . ' loading="lazy" decoding="async">'
            . ($caption === '' ? '' : '<figcaption>' . self::escape($caption) . '</figcaption>') . '</figure>';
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
