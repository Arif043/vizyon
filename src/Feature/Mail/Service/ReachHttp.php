<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Service;

/** The transport to the Hostinger Reach public API: bearer token, JSON, a short timeout and one kind of failure. */
final class ReachHttp
{
    /** Base of every path; replaceable for tests. */
    public const BASE = 'https://developers.hostinger.com/api/reach/v1';

    /** Receives the API token. */
    public function __construct(private string $token) {}

    /** @return array{int, ?array} Status (0 when unreachable) and decoded answer; a body is sent as POST. */
    public function send(string $url, ?array $body = null): array
    {
        $context = stream_context_create(['http' => ['method' => $body === null ? 'GET' : 'POST', 'timeout' => 15, 'ignore_errors' => true,
            'content' => $body === null ? '' : json_encode($body),
            'header' => "Authorization: Bearer {$this->token}\r\nContent-Type: application/json\r\nAccept: application/json\r\n"]]);
        $answer = @file_get_contents($url, false, $context);
        if ($answer === false) return [0, null];
        $decoded = json_decode($answer, true);
        return [self::status(http_get_last_response_headers() ?? []), is_array($decoded) ? $decoded : null];
    }

    /** The failure that affects every call. */
    public static function failure(int $status, ?array $answer): NewsletterFailed
    {
        return new NewsletterFailed($status === 0 ? 'Hostinger Reach ist nicht erreichbar.' : "Hostinger Reach antwortet mit $status: " . self::message($answer, $status));
    }

    /** The reason Reach gives, or the status. */
    public static function message(?array $answer, int $status): string
    {
        return mb_substr((string) ($answer['message'] ?? "HTTP $status"), 0, 160);
    }

    /** Reads the status of the last response; redirects leave several status lines. */
    private static function status(array $headers): int
    {
        $status = 0;
        foreach ($headers as $line) if (preg_match('~\AHTTP/\S+\s+(\d{3})~', $line, $match)) $status = (int) $match[1];
        return $status;
    }
}
