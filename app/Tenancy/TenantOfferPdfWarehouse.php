<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferWarehouseService;
use App\Views\OfferWarehouseRenderer;
use DomainException;

/** Pure adapter for warehouse data rendered with the catalog captured for the offer tenant. */
final class TenantOfferPdfWarehouse
{
    private const MAX_JSON_BYTES = 2_000_000;
    private const MAX_MODULES = 200;
    private const MAX_NODES = 20_000;
    private const MAX_TEXT_BYTES = 200_000;

    public function prepare(array $block, array $data, array $stand): array
    {
        TenantOfferPdfLayout::assertStand($stand);
        $catalog = $this->catalog($stand);
        $raw = (string)($block['data_json'] ?? '');
        if (strlen($raw) > self::MAX_JSON_BYTES) { throw new DomainException('PDF-Lagerlogistikdaten sind zu groß.'); }
        if ((array_is_list($data) && $data !== []) || ($data === [] && str_starts_with(ltrim($raw), '['))) { throw new DomainException('Ungültige PDF-Lagerlogistikdaten.'); }
        $defaults = $this->decode((string)($block['library_default_data_json'] ?? $block['default_data_json'] ?? ''), 'Ungültige PDF-Lagerlogistik-Vorlage.');
        $source = $this->hasWarehouseData($data) ? $data : $defaults;
        foreach (['page_break_before','page_break_after','page_break_mode','keep_together','text_align','post_content'] as $key) if (array_key_exists($key, $data)) $source[$key] = $data[$key];
        $nodes = 0;
        $this->assertTree($source, 0, $nodes);
        $this->assertModuleShapes($source);
        $effective = OfferWarehouseService::effectiveData($source, $catalog);
        $modules = $effective['warehouse_modules'] ?? null;
        if (!is_array($modules) || !array_is_list($modules) || count($modules) > self::MAX_MODULES) { throw new DomainException('Ungültige PDF-Lagerlogistikmodule.'); }
        foreach ($modules as $module) {
            if (!is_array($module) || array_is_list($module)) { throw new DomainException('Ungültiges PDF-Lagerlogistikmodul.'); }
            foreach (['type','title','description','unit','price_value','quantity','storage_type','loading_unit','storage_location'] as $key) if (!is_string($module[$key] ?? null)) throw new DomainException('Ungültiges PDF-Lagerlogistikfeld.');
        }
        foreach (['page_break_before','page_break_after','page_break_mode','keep_together','text_align','post_content'] as $key) if (array_key_exists($key, $source)) $effective[$key] = $source[$key];
        return $effective;
    }

    public function render(array $stand, array $data): string
    {
        TenantOfferPdfLayout::assertStand($stand);
        return OfferWarehouseRenderer::pdfHtml($data, $this->catalog($stand));
    }

    private function catalog(array $stand): array
    {
        $catalog = $stand['warehouse_catalog'] ?? null;
        if (!is_array($catalog)) { throw new DomainException('Erfasster Lagerlogistik-Katalogstand fehlt.'); }
        return TenantOfferPdfWarehouseCatalog::validateResolved($catalog, (int)$stand['tenant_id']);
    }

    private function decode(string $raw, string $message): array
    {
        if (strlen($raw) > self::MAX_JSON_BYTES) { throw new DomainException('PDF-Lagerlogistikdaten sind zu groß.'); }
        if ($raw === '') { return []; }
        try { $value = json_decode($raw, true, 64, JSON_THROW_ON_ERROR); }
        catch (\JsonException $error) { throw new DomainException($message, 0, $error); }
        if (!is_array($value) || (array_is_list($value) && $value !== [])) { throw new DomainException($message); }
        return $value;
    }

    private function hasWarehouseData(array $data): bool
    {
        foreach(['warehouse_locations','warehouse_external_locations'] as $key)if(array_key_exists($key,$data))return true;
        foreach (['warehouse_locations','warehouse_external_locations','warehouse_location','warehouse_order_email','warehouse_available_from','warehouse_notes','warehouse_modules','warehouse_area_type','warehouse_services','warehouse_cost_value'] as $key) {
            if (array_key_exists($key, $data) && $data[$key] !== '' && $data[$key] !== null && $data[$key] !== []) return true;
        }
        foreach (['warehouse','warehouse_data','lagerlogistik'] as $key) if (isset($data[$key]) && is_array($data[$key]) && $this->hasWarehouseData($data[$key])) return true;
        return false;
    }

    private function assertModuleShapes(array $data): void
    {
        if (array_key_exists('warehouse_modules', $data)) {
            $modules = $data['warehouse_modules'];
            if (!is_array($modules) || !array_is_list($modules) || count($modules) > self::MAX_MODULES) throw new DomainException('Ungültige PDF-Lagerlogistikmodule.');
            foreach ($modules as $module) if (!is_array($module) || array_is_list($module)) throw new DomainException('Ungültiges PDF-Lagerlogistikmodul.');
        }
        foreach (['warehouse','warehouse_data','lagerlogistik'] as $key) if (isset($data[$key])) {
            if (!is_array($data[$key]) || (array_is_list($data[$key]) && $data[$key] !== [])) throw new DomainException('Ungültige PDF-Lagerlogistikdaten.');
            $this->assertModuleShapes($data[$key]);
        }
    }

    private function assertTree(mixed $value, int $depth, int &$nodes): void
    {
        if (++$nodes > self::MAX_NODES || $depth > 10) throw new DomainException('PDF-Lagerlogistikdaten sind zu umfangreich.');
        if (is_array($value)) { foreach ($value as $child) $this->assertTree($child, $depth + 1, $nodes); return; }
        if (!is_scalar($value) && $value !== null) throw new DomainException('Ungültiger Wert in PDF-Lagerlogistikdaten.');
        if (is_string($value) && strlen($value) > self::MAX_TEXT_BYTES) throw new DomainException('PDF-Lagerlogistiktext ist zu groß.');
    }
}
