<?php

declare(strict_types=1);

namespace Vizyon\Feature\Media\Controller;

use Vizyon\Feature\Media\Service\MediaService;
use Vizyon\Shared\Http\FileResponder;
use Vizyon\Shared\Http\JsonResponder;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\UploadedFileInterface;

/** Handles media HTTP input; validation and processing live in services. */
final class MediaController
{
    /** Receives the common upload gateway and HTTP renderers. */
    public function __construct(private MediaService $media, private JsonResponder $json,
        private FileResponder $files, private array $settings) {}

    /** Accepts one protected multipart upload, without client encoder options. */
    public function upload(Request $request, Response $response): Response
    {
        $file = $request->getUploadedFiles()['file'] ?? null;
        $media = $this->media->upload($file instanceof UploadedFileInterface ? $file : null);
        return $this->json->respond($response, ['data' => $media->toArray($this->settings['base_path'])], $media->ready() ? 201 : 202);
    }

    /** Returns processing status for protected clients. */
    public function status(Request $request, Response $response, array $arguments): Response
    {
        return $this->json->respond($response, ['data' => $this->media->find($arguments['id'])->toArray($this->settings['base_path'])]);
    }

    /** Streams only successfully generated, publicly usable media. */
    public function file(Request $request, Response $response, array $arguments): Response
    {
        return $this->files->respond($response, $this->media->file($arguments['id'], $arguments['variant']), $request->getHeaderLine('Range'));
    }
}
