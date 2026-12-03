<?php

declare(strict_types=1);

namespace Vizyon\Feature\General\Controller;

use Psr\Http\Message\{ResponseInterface as Response, ServerRequestInterface as Request};
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\General\Model\LlmsInput;
use Vizyon\Feature\General\Service\GeneralService;
use Vizyon\Shared\Http\JsonResponder;

/** Serves the public Markdown text and the administrator editor. */
final readonly class LlmsController
{
    /** Receives the shared website settings and the installation path. */
    public function __construct(private GeneralService $general, private AuthService $auth,
        private JsonResponder $json, private array $settings) {}

    /** Serves the published file without opening a session. */
    public function show(Request $request, Response $response): Response
    {
        $content = $this->general->get()->llmsTxt();
        $response = $response->withHeader('Content-Type', 'text/plain; charset=utf-8')
            ->withHeader('Cache-Control', 'no-cache, max-age=0');
        if ($content === null) return $response->withStatus(404);
        $response->getBody()->write($content);
        return $response;
    }

    /** Returns the current editor state after route-level authorization. */
    public function read(Request $request, Response $response): Response
    {
        return $this->editorState($response, $this->general->get()->llmsTxt());
    }

    /** Validates and publishes the file through the settings transaction. */
    public function save(Request $request, Response $response): Response
    {
        $saved = $this->general->saveLlms($this->auth->requireUser(), LlmsInput::fromInput($request->getParsedBody()));
        return $this->editorState($response, $saved->llmsTxt());
    }

    private function editorState(Response $response, ?string $content): Response
    {
        return $this->json->respond($response, ['data' => ['content' => $content ?? '',
            'published' => $content !== null, 'url' => $this->settings['base_path'] . '/llms.txt']]);
    }
}
