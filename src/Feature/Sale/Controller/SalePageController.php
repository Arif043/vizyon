<?php

declare(strict_types=1);

namespace Vizyon\Feature\Sale\Controller;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Vizyon\Feature\Sale\Service\PublicSale;
use Vizyon\Shared\Http\ClientAddress;

/** Sales page and order form of visitors; plain forms, no session, no cookie and no card data. */
final class SalePageController
{
    /** Receives the use cases, page rendering and address resolution. */
    public function __construct(private PublicSale $sale, private SaleView $view, private ClientAddress $addresses) {}

    public function sales(Request $request, Response $response, array $args): Response
    {
        $data = $this->sale->sales($args['id'], $request->getQueryParams());
        return $this->view->page($response, 'sales', $data['funnel']->title(), $data);
    }

    public function form(Request $request, Response $response, array $args): Response
    {
        $data = $this->sale->form($args['id'], $request->getQueryParams());
        return $this->view->page($response, 'order', $data['funnel']->title(), $data);
    }

    public function order(Request $request, Response $response, array $args): Response
    {
        $input = (array) $request->getParsedBody();
        $result = $this->sale->order($args['id'], $input, $this->addresses->resolve($request));
        if (is_string($result)) return $response->withStatus(303)->withHeader('Location', $result);
        return $this->view->page($response->withStatus(422), 'order', $result['funnel']->title(), $result);
    }
}
