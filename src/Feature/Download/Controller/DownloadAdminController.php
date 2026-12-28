<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Controller;

use Psr\Http\Message\{ResponseInterface as Response, ServerRequestInterface as Request, UploadedFileInterface};
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Download\Service\{FunnelReport, LeadService, OfferService};
use Vizyon\Shared\Http\{ApiException, JsonResponder};

/** Maps dashboard requests to the offer and contact use cases. */
final class DownloadAdminController
{
    /** Receives identity, the use cases and JSON presentation. */
    public function __construct(private AuthService $auth, private OfferService $offers, private LeadService $leads, private JsonResponder $json, private FunnelReport $funnel) {}

    /** Lists the offers. */
    public function overview(Request $request, Response $response): Response
    {
        return $this->respond($response, $this->offers->overview($this->auth->requireUser()));
    }

    /** Lists title, language and state of every offer, for the download field of posts and sections. */
    public function choices(Request $request, Response $response): Response
    {
        return $this->respond($response, $this->offers->choices($this->auth->requireUser()));
    }

    /** Accepts JSON, or multipart with a JSON field "payload" and the optional fields "file" and "preview" (an image). */
    public function save(Request $request, Response $response, array $args): Response
    {
        return $this->respond($response, $this->offers->save($this->auth->requireUser(), $args['id'] ?? null, $this->payload($request),
            $this->upload($request, 'file'), $this->upload($request, 'preview')));
    }

    /** Deletes an offer for its current version. */
    public function delete(Request $request, Response $response, array $args): Response
    {
        return $this->respond($response, $this->offers->delete($this->auth->requireUser(), $args['id'], $request->getParsedBody()));
    }

    /** Lists one page of contacts. */
    public function contacts(Request $request, Response $response): Response
    {
        return $this->respond($response, $this->leads->listing($this->auth->requireUser(), $request->getQueryParams()));
    }

    /** Reports the funnel of every offer for a period. */
    public function funnel(Request $request, Response $response): Response
    {
        return $this->respond($response, $this->funnel->report($this->auth->requireUser(), $request->getQueryParams()));
    }

    /** Deletes one contact. */
    public function deleteContact(Request $request, Response $response, array $args): Response
    {
        $this->leads->delete($this->auth->requireUser(), (int) $args['contact']);
        return $this->respond($response, ['deleted' => true]);
    }

    /** Sends the contacts as a CSV file. */
    public function export(Request $request, Response $response): Response
    {
        $csv = $this->leads->export($this->auth->requireUser(), $request->getQueryParams());
        $response->getBody()->write($csv);
        return $response->withHeader('Content-Type', 'text/csv; charset=utf-8')->withHeader('Cache-Control', 'no-store')
            ->withHeader('Content-Disposition', 'attachment; filename="download-kontakte-' . gmdate('Y-m-d') . '.csv"');
    }

    private function payload(Request $request): mixed
    {
        $body = $request->getParsedBody();
        if (!is_array($body) || !array_key_exists('payload', $body)) return $body;
        if (!is_string($body['payload']) || strlen($body['payload']) > 65536) throw new ApiException(422, 'invalid_download', 'Die Angaben sind zu groß.');
        try { return json_decode($body['payload'], true, 16, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new ApiException(422, 'invalid_download', 'Die Angaben konnten nicht gelesen werden.'); }
    }

    private function upload(Request $request, string $field): ?UploadedFileInterface
    {
        $file = $request->getUploadedFiles()[$field] ?? null;
        return $file instanceof UploadedFileInterface && $file->getError() !== UPLOAD_ERR_NO_FILE ? $file : null;
    }

    private function respond(Response $response, array $data): Response
    {
        return $this->json->respond($response, ['data' => $data]);
    }
}
