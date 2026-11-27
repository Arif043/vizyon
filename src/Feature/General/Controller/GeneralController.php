<?php

declare(strict_types=1);

namespace Vizyon\Feature\General\Controller;

use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\General\Model\GeneralInput;
use Vizyon\Feature\General\Model\SeoSettings;
use Vizyon\Feature\General\Model\SocialProfiles;
use Vizyon\Feature\General\Model\PresentationSettings;
use Vizyon\Feature\General\Service\GeneralService;
use Vizyon\Feature\General\Service\SeoMediaService;
use Vizyon\Shared\Http\ApiException;
use Vizyon\Shared\Http\JsonResponder;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\UploadedFileInterface;

/** Provides public website defaults and administrator-only mutations. */
final class GeneralController
{
    /** Receives application services and JSON rendering. */
    public function __construct(private GeneralService $general, private AuthService $auth,
        private JsonResponder $json, private array $settings, private SeoMediaService $seoMedia) {}

    /** Returns published website defaults for the connected frontend. */
    public function get(Request $request, Response $response): Response
    {
        return $this->json->respond($response, ['data' => $this->general->get()->toArray($this->settings['base_path'])])
            ->withHeader('Cache-Control', 'no-store');
    }

    /** Accepts structured head metadata rather than arbitrary HTML tags. */
    public function saveSeo(Request $request, Response $response): Response
    {
        $actor = $this->auth->requireUser();
        $body = $request->getParsedBody();
        if (is_array($body) && isset($body['seo'])) {
            try { $input = json_decode($body['seo'], true, 16, JSON_THROW_ON_ERROR); }
            catch (\Throwable) { throw new ApiException(422, 'invalid_seo', 'Ungültige SEO-Einstellungen.'); }
            $remove = ['preview' => ($body['removePreview'] ?? '0') === '1', 'logo' => ($body['removeLogo'] ?? '0') === '1'];
            $settings = $this->seoMedia->save($actor, SeoSettings::fromInput($input), $request->getUploadedFiles(), $remove);
        } else $settings = $this->general->saveSeo($actor, SeoSettings::fromInput($body));
        return $this->json->respond($response, ['data' => $settings->toArray($this->settings['base_path'])]);
    }

    /** Returns allowed choices rather than duplicating server validation in the UI. */
    public function presentationOptions(Request $request, Response $response): Response
    {
        return $this->json->respond($response, ['data' => PresentationSettings::options()])->withHeader('Cache-Control', 'no-store');
    }

    /** Returns every profile incl. hidden ones to signed-in editors; the public read omits hidden profiles. */
    public function socialProfiles(Request $request, Response $response): Response
    {
        $this->auth->requireUser();
        return $this->json->respond($response, ['data' => $this->general->get()->toAdminArray($this->settings['base_path'])])
            ->withHeader('Cache-Control', 'no-store');
    }

    /** Validates the complete ordered social list. */
    public function saveSocialProfiles(Request $request, Response $response): Response
    {
        $settings = $this->general->saveSocialProfiles($this->auth->requireUser(), SocialProfiles::fromInput($request->getParsedBody()));
        return $this->json->respond($response, ['data' => $settings->toAdminArray($this->settings['base_path'])]);
    }

    /** Validates explicit locale and display choices. */
    public function savePresentation(Request $request, Response $response): Response
    {
        $settings = $this->general->savePresentation($this->auth->requireUser(), PresentationSettings::fromInput($request->getParsedBody()));
        return $this->json->respond($response, ['data' => $settings->toArray($this->settings['base_path'])]);
    }

    /** Completes the initial website choices through the existing atomic routing publication. */
    public function initialize(Request $request, Response $response): Response
    {
        $settings = $this->general->savePresentation($this->auth->requireUser(), PresentationSettings::forSetup($request->getParsedBody()));
        return $this->json->respond($response, ['data' => $settings->toArray($this->settings['base_path'])]);
    }

    /** Validates JSON/multipart settings, leaving business rules to the service. */
    public function save(Request $request, Response $response): Response
    {
        $file = $request->getUploadedFiles()['favicon'] ?? null;
        if ($file !== null && !$file instanceof UploadedFileInterface) throw new ApiException(422, 'invalid_upload', 'Bitte genau ein Favicon auswählen.');
        if ($file?->getError() === UPLOAD_ERR_NO_FILE) $file = null;
        $settings = $this->general->save($this->auth->requireUser(), GeneralInput::fromInput($request->getParsedBody()), $file);
        return $this->json->respond($response, ['data' => $settings->toArray($this->settings['base_path'])]);
    }
}
