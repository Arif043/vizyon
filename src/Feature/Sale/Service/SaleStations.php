<?php

declare(strict_types=1);

namespace Vizyon\Feature\Sale\Service;

use Vizyon\Shared\Http\ApiException;

/** The data of the sales stations on a funnel's pages: order form, upsell and downsell offer, bought lines. */
final class SaleStations
{
    public function __construct(private PublicSale $sale, private Journey $journey, private Access $access, private string $basePath) {}

    /** `$query` is the query of the page request; `o` names a paid order, `h` the hook. */
    public function data(string $funnelId, string $role, array $query): array
    {
        if ($role === 'sales') return $this->sale->form($funnelId, $query);
        $token = is_string($query['o'] ?? null) ? $query['o'] : '';
        if ($token === '') return [];
        try { return $role === 'thanks' ? $this->bought($token) : $this->offer($token, $role); }
        catch (ApiException $error) {
            if ($error->status !== 404) throw $error;
            return [];
        }
    }

    private function bought(string $token): array
    {
        $order = $this->access->thanks($token);
        return ['order' => $order, 'token' => $token];
    }

    private function offer(string $token, string $role): array
    {
        $offer = $this->journey->page($token, $role);
        if ($offer === null) return ['redirect' => "{$this->basePath}/api/v1/orders/{$token}/next"];
        return ['offer' => $offer, 'token' => $token, 'test' => $offer['test']];
    }
}
