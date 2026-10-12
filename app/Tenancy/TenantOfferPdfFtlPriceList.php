<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\FtlPriceListService;
use App\Views\FtlPriceListRenderer;

/** Uses only the captured offer snapshot; no live catalog or price lookup. */
final class TenantOfferPdfFtlPriceList
{
    public function prepare(array $block, array $data): array
    {
        $data['ftl_price_list'] = FtlPriceListService::normalize($data['ftl_price_list'] ?? []);
        return $data;
    }

    public function render(array $stand, array $data): string
    {
        TenantOfferPdfLayout::assertStand($stand);
        return FtlPriceListRenderer::html($data['ftl_price_list'] ?? []);
    }
}
