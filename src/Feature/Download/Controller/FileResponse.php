<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Controller;

use Psr\Http\Message\ResponseInterface as Response;
use Slim\Psr7\Stream;

/** Sends a stored file as an attachment that browsers do not open or sniff. */
final class FileResponse
{
    /** Takes path, name and type of the file, as DownloadFiles::delivery() returns them. */
    public static function send(Response $response, array $file): Response
    {
        $fallback = preg_replace('/[^A-Za-z0-9._-]+/', '_', $file['name']) ?: 'download';
        $disposition = 'attachment; filename="' . $fallback . '"; filename*=UTF-8\'\'' . rawurlencode($file['name']);
        return $response->withHeader('Content-Type', $file['mime'])->withHeader('Content-Length', (string) filesize($file['path']))
            ->withHeader('Content-Disposition', $disposition)->withHeader('X-Content-Type-Options', 'nosniff')
            ->withBody(new Stream(fopen($file['path'], 'rb')));
    }
}
