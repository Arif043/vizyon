<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Model;

/** The target of a tracked link: a path of the own website ("/termin") or an http(s) address. */
final class LinkTarget
{
    private const LENGTH = 500;

    /** The clean target, or "" for anything else: scripts, protocol-relative addresses, control characters. */
    public static function read(mixed $value): string
    {
        $target = is_string($value) ? trim($value) : '';
        if (strlen($target) > self::LENGTH || !mb_check_encoding($target, 'UTF-8')) return '';
        if (preg_match('~\A/(?!/)[^\s\x00-\x1F\x7F\\\\]*\z~', $target) === 1) return $target;
        $absolute = preg_match('~\Ahttps?://[^\s\x00-\x1F\x7F\\\\]+\z~i', $target) === 1 && filter_var($target, FILTER_VALIDATE_URL) !== false;
        return $absolute ? $target : '';
    }
}
