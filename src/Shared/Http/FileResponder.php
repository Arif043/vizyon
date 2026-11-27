<?php

declare(strict_types=1);

namespace Vizyon\Shared\Http;

use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Stream;

/** Streams generated files with bounded HTTP byte-range support for video playback. */
final class FileResponder
{
    /** Builds a binary response without exposing internal paths or original uploads. */
    public function respond(ResponseInterface $response, array $file, string $range): ResponseInterface
    {
        $size = filesize($file['path']);
        $response = $response->withHeader('Content-Type', $file['mime'])->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Cache-Control', 'public, max-age=31536000, immutable')->withHeader('Accept-Ranges', 'bytes');
        if ($range === '') {
            return $response->withHeader('Content-Length', (string) $size)->withBody(new Stream(fopen($file['path'], 'rb')));
        }
        $bounds = $this->bounds($range, $size);
        if ($bounds === null) return $response->withStatus(416)->withHeader('Content-Range', 'bytes */' . $size);
        [$start, $end] = $bounds;
        // Streamed straight from the file: a requested range must never be copied to memory or temp storage.
        return $response->withStatus(206)->withHeader('Content-Range', "bytes $start-$end/$size")
            ->withHeader('Content-Length', (string) ($end - $start + 1))
            ->withBody(new RangeStream(fopen($file['path'], 'rb'), $start, $end - $start + 1));
    }

    private function bounds(string $range, int $size): ?array
    {
        if (!preg_match('/\Abytes=(\d*)-(\d*)\z/', $range, $parts) || ($parts[1] === '' && $parts[2] === '')) return null;
        $start = $parts[1] === '' ? max(0, $size - (int) $parts[2]) : (int) $parts[1];
        $end = $parts[1] === '' || $parts[2] === '' ? $size - 1 : min($size - 1, (int) $parts[2]);
        return $start < $size && $start <= $end ? [$start, $end] : null;
    }
}
