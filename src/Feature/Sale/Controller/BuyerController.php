<?php

declare(strict_types=1);

namespace Vizyon\Feature\Sale\Controller;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Psr7\Stream;
use Vizyon\Feature\Sale\Service\{Access, Journey};

/** The pages after the payment; the address of the order is the key to them. */
final class BuyerController
{
    /** Receives the buyer's way, the access and page rendering. */
    public function __construct(private Journey $journey, private Access $access, private SaleView $view) {}

    /** Where the buyer goes after paying: the upsell, downsell or thank-you page of the funnel. */
    public function next(Request $request, Response $response, array $args): Response
    {
        $after = $request->getQueryParams()['after'] ?? '';
        $after = in_array($after, ['upsell', 'downsell'], true) ? $after : '';
        $step = $this->journey->next($args['token'], $after);
        if ($step !== 'wait') return $this->step($response, $args['token'], $step);
        return $this->view->page($response, 'wait', 'Zahlung wird bestätigt', ['token' => $args['token'], 'after' => $after]);
    }

    public function answer(Request $request, Response $response, array $args): Response
    {
        $yes = (((array) $request->getParsedBody())['answer'] ?? '') === 'yes';
        $url = $this->journey->answer($args['token'], $args['step'], $yes);
        if ($url !== null) return $response->withStatus(303)->withHeader('Location', $url);
        return $this->step($response, $args['token'], $yes ? 'next' : $this->journey->afterNo($args['token'], $args['step']));
    }

    /** The stable address of the access e-mail: the thank-you page of the funnel, or a plain list once it is gone. */
    public function thanks(Request $request, Response $response, array $args): Response
    {
        $data = $this->access->thanks($args['token']);
        $path = $this->journey->path($args['token'], 'thanks');
        if ($path !== '') return $response->withStatus(303)->withHeader('Location', $path)->withHeader('Cache-Control', 'no-store');
        return $this->view->page($response, 'thanks', $data['title'], ['order' => $data, 'token' => $args['token'], 'test' => $data['test']]);
    }

    private function step(Response $response, string $token, string $step): Response
    {
        if ($step === 'next') return $this->view->to($response, "/api/v1/orders/{$token}/next");
        $path = $this->journey->path($token, $step);
        if ($path === '') return $this->view->to($response, "/api/v1/orders/{$token}/thanks");
        return $response->withStatus(303)->withHeader('Location', $path)->withHeader('Cache-Control', 'no-store');
    }

    public function file(Request $request, Response $response, array $args): Response
    {
        $file = $this->access->file($args['token'], (int) $args['index']);
        $disposition = 'attachment; filename="download"; filename*=UTF-8\'\'' . rawurlencode($file['name']);
        return $response->withHeader('Content-Type', $file['mime'])->withHeader('Content-Disposition', $disposition)
            ->withHeader('X-Content-Type-Options', 'nosniff')->withHeader('Cache-Control', 'no-store')->withBody(new Stream(fopen($file['path'], 'rb')));
    }
}
