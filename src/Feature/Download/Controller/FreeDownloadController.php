<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Controller;

use Psr\Http\Message\{ResponseInterface as Response, ServerRequestInterface as Request};
use Vizyon\Feature\Download\Service\FreeDownloads;

/** Sessionless delivery of freely downloadable files. */
final class FreeDownloadController
{
    /** Receives the source of the free files. */
    public function __construct(private FreeDownloads $downloads) {}

    /** Sends a freely downloadable file. */
    public function free(Request $request, Response $response, array $args): Response
    {
        return FileResponse::send($response, $this->downloads->free($args['id']));
    }
}
