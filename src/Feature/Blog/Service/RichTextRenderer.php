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
        $html = ''; $line = ''; $raw = ''; $list = null; $code = null;
        foreach (RichText::validate($delta)['ops'] as $op) {
            if (is_array($op['insert'])) {
                $html .= self::code($code) . ($line === '' ? '' : self::line($line, [], $list)) . self::close($list) . self::figure($op['insert'][PostImage::NAME], $media);
                $line = ''; $raw = ''; continue;
            }
            $parts = explode("\n", $op['insert']); $attributes = $op['attributes'] ?? [];
            foreach ($parts as $index => $part) {
                if ($index > 0) {
                    if (isset($attributes['code-block'])) {
                        // Lines of one language in a row are one block; code keeps its spaces and shows no formatting.
                        $language = $attributes['code-block'] === true ? 'plain' : $attributes['code-block'];
                        if ($code !== null && $code['language'] !== $language) $html .= self::code($code);
                        $html .= self::close($list);
                        $code ??= ['language' => $language, 'lines' => []];
                        $code['lines'][] = $raw;
                    } else {
                        $html .= self::code($code) . self::line($line, $attributes, $list);
                    }
                    $line = ''; $raw = '';
                }
                $line .= self::inline($part, $attributes); $raw .= self::escape($part);
            }
        }
        // Quill keeps an empty last line after a trailing image; empty lines at the end never carry content.
        return preg_replace('~(?:<p><br></p>)+$~', '', $html . self::close($list) . self::code($code)) ?? '';
    }
    /**
     * A code block: `<pre class="post-code">` with the language's label in `data-language` and `language-…` on `<code>`.
     * @param-out null $code
     */
    private static function code(?array &$code): string
    {
        if ($code === null) return '';
        $label = RichText::LANGUAGES[$code['language']] ?? '';
        $html = '<pre class="post-code"' . ($label === '' ? '' : ' data-language="' . $label . '"') . '><code'
            . ($label === '' ? '' : ' class="language-' . $code['language'] . '"') . '>' . implode("\n", $code['lines']) . '</code></pre>';
        $code = null;
        return $html;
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
        foreach (['code' => 'code', 'bold' => 'strong', 'italic' => 'em', 'underline' => 'u', 'strike' => 's'] as $key => $tag) {
            if ($attributes[$key] ?? false) $html = '<' . $tag . '>' . $html . '</' . $tag . '>';
        }
        if (isset($attributes['link'])) $html = '<a href="' . self::escape($attributes['link']) . '">' . $html . '</a>';
        return $html;
    }
    private static function escape(string $text): string { return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
}
