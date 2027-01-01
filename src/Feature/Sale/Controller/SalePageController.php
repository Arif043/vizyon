<?php

declare(strict_types=1);

namespace Vizyon\Feature\Sale\Controller;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Vizyon\Feature\Sale\Service\PublicSale;
use Vizyon\Feature\Website\Service\{WebsitePageView, WebsiteService};
use Vizyon\Shared\Http\{ApiException, ClientAddress};

/** The order form of a sales page; a plain form, no session, no cookie and no card data. */
final class SalePageController
{
    /** Receives the use cases, the website that shows the sales page and address resolution. */
    public function __construct(private PublicSale $sale, private WebsiteService $website, private WebsitePageView $pages, private ClientAddress $addresses) {}

    /** Places the order; with mistakes the sales page is shown again with the entries. */
    public function order(Request $request, Response $response, array $args): Response
    {
        $input = (array) $request->getParsedBody();
        $result = $this->sale->order($args['id'], $input, $this->addresses->resolve($request));
        if (is_string($result)) return $response->withStatus(303)->withHeader('Location', $result);
        $query = is_string($input['h'] ?? null) ? ['h' => $input['h']] : [];
        $match = $this->website->resolve($this->sale->salesPath($result['funnel']), $query);
        if ($match === null) throw new ApiException(404, 'sale_not_found', 'Dieses Angebot gibt es nicht mehr.');
        $match['station'] = $result;
        return $this->pages->render($response->withStatus(422)->withHeader('Cache-Control', 'no-store'), $match);
    }
}
