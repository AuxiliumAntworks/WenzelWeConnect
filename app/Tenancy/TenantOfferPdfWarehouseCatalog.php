<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use App\Services\OfferBlockEditorRegistry;
use App\Services\OfferWarehouseCatalogService;
use DomainException;
use PDO;

/** Captures one tenant's warehouse labels and locations inside the PDF snapshot transaction. */
final class TenantOfferPdfWarehouseCatalog
{
    private const MAX_VALUES_BYTES = 500_000;
    private const MAX_TEXT_BYTES = 200_000;
    private const MAX_LOCATIONS = 250;
    private const MAX_SERVICES = 500;

    public function __construct(private readonly PDO $pdo) {}

    public function capture(int $tenant, array $structure): ?array
    {
        $required = false;
        foreach ($structure['blocks'] ?? [] as $block) {
            if (is_array($block) && OfferBlockEditorRegistry::kind($block) === 'warehouse_logistics') { $required = true; break; }
        }
        if (!$required) { return null; }
        if (!$this->pdo->inTransaction()) { throw new \LogicException('Warehouse catalog capture requires snapshot transaction'); }
        if (!DatabaseSchema::tableExists($this->pdo, 'tenant_warehouse_catalogs')) {
            throw new DomainException('Mandantenkatalog für Lagerlogistik ist noch nicht installiert.');
        }
        $query = $this->pdo->prepare('SELECT c.tenant_id,c.values_json,c.revision FROM tenant_warehouse_catalogs c JOIN app_tenants t ON t.id=c.tenant_id WHERE c.tenant_id=?');
        $query->execute([$tenant]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (!$row || (int)$row['tenant_id'] !== $tenant) { throw new DomainException('Lagerlogistik ist für diesen Mandanten noch nicht eingerichtet.'); }
        $raw = (string)$row['values_json'];
        if ($raw === '' || strlen($raw) > self::MAX_VALUES_BYTES) { throw new DomainException('Ungültiger Lagerlogistik-Katalogstand.'); }
        try { $values = json_decode($raw, true, 16, JSON_THROW_ON_ERROR); }
        catch (\JsonException $error) { throw new DomainException('Ungültiger Lagerlogistik-Katalogstand.', 0, $error); }
        if (!is_array($values) || array_is_list($values)) { throw new DomainException('Ungültiger Lagerlogistik-Katalogstand.'); }
        $allowed = ['locations_json','services_json','module_types_text','unit_options_text','storage_types_text'];
        if (array_diff(array_keys($values), [...$allowed, 'external_locations_json'])) { throw new DomainException('Unbekannte Lagerlogistik-Katalogwerte.'); }
        foreach ($allowed as $key) {
            if (!is_string($values[$key] ?? null) || strlen($values[$key]) > self::MAX_TEXT_BYTES) {
                throw new DomainException('Unvollständiger Lagerlogistik-Katalogstand.');
            }
        }
        $locations = OfferWarehouseCatalogService::locationRowsFromJson($values['locations_json'], []);
        if (count($locations) > self::MAX_LOCATIONS) { throw new DomainException('Zu viele Lagerstandorte im Katalogstand.'); }
        foreach ($locations as $location) {
            foreach (['name','order_email','order_email_name'] as $key) {
                if (!is_string($location[$key] ?? null) || strlen($location[$key]) > 1000) { throw new DomainException('Ungültiger Lagerstandort im Katalogstand.'); }
            }
        }
        try { $services = json_decode($values['services_json'], true, 8, JSON_THROW_ON_ERROR); }
        catch (\JsonException $error) { throw new DomainException('Ungültiger Lagerleistungs-Katalogstand.', 0, $error); }
        if (!is_array($services) || !array_is_list($services) || count($services) > self::MAX_SERVICES) { throw new DomainException('Ungültiger Lagerleistungs-Katalogstand.'); }
        $services = array_values(array_filter(array_map(static function(mixed $value): string {
            if (!is_scalar($value)) { throw new DomainException('Ungültige Lagerleistung im Katalogstand.'); }
            $value = trim((string)$value);
            if (strlen($value) > 2000) { throw new DomainException('Lagerleistung im Katalogstand ist zu lang.'); }
            return $value;
        }, $services), static fn(string $value): bool => $value !== ''));
        $catalog = [
            'tenant_id'=>$tenant,
            'revision'=>(int)$row['revision'],
            'locations'=>$locations,
            'services'=>$services,
            'definitions'=>OfferWarehouseCatalogService::moduleDefinitionsFromText($values['module_types_text'], $values['unit_options_text']),
            'storage_types'=>OfferWarehouseCatalogService::storageTypeOptionsFromText($values['storage_types_text']),
        ];
        if(array_key_exists('external_locations_json',$values)){
            if(!is_string($values['external_locations_json']))throw new DomainException('Ungültige externe Lagerorte.');
            $catalog['external_locations']=\App\Services\ExternalWarehouseLocations::fromJson($values['external_locations_json']);
        }
        $this->validateResolved($catalog);
        return $catalog;
    }

    public static function validateResolved(array $catalog, ?int $tenant = null): array
    {
        if ($tenant !== null && (int)($catalog['tenant_id'] ?? 0) !== $tenant) { throw new DomainException('Fremder Lagerlogistik-Katalogstand.'); }
        foreach (['definitions','storage_types','locations','services'] as $key) if (!is_array($catalog[$key] ?? null)) throw new DomainException('Unvollständiger Lagerlogistik-Katalogstand.');
        if (!$catalog['definitions'] || count($catalog['definitions']) > 250 || count($catalog['storage_types']) > 250 || count($catalog['locations']) > self::MAX_LOCATIONS || count($catalog['services']) > self::MAX_SERVICES) throw new DomainException('Ungültiger Lagerlogistik-Katalogstand.');
        foreach ($catalog['definitions'] as $code=>$definition) {
            if (!is_string($code) || $code === '' || strlen($code) > 80 || !is_array($definition) || !is_string($definition['label'] ?? null) || trim($definition['label']) === '' || strlen($definition['label']) > 1000 || !is_array($definition['units'] ?? null) || !$definition['units'] || count($definition['units']) > 250) throw new DomainException('Ungültige Lagerlogistik-Moduldefinition.');
            foreach ($definition['units'] as $unit=>$label) if (!is_string($unit) || $unit === '' || strlen($unit) > 80 || !is_string($label) || trim($label) === '' || strlen($label) > 1000) throw new DomainException('Ungültige Lagerlogistik-Einheit.');
        }
        foreach ($catalog['storage_types'] as $value=>$label) if (!is_string($value) || strlen($value) > 1000 || !is_string($label) || trim($label) === '' || strlen($label) > 1000) throw new DomainException('Ungültige Lagerart im Katalogstand.');
        foreach ($catalog['locations'] as $location) {
            if (!is_array($location) || array_is_list($location)) throw new DomainException('Ungültiger Lagerstandort im Katalogstand.');
            if (array_key_exists('delivery_hours', $location)) {
                try { \App\Services\WarehouseDeliveryHours::normalize($location['delivery_hours']); }
                catch (\InvalidArgumentException $error) { throw new DomainException('Ungültige Anlieferzeiten im Katalogstand.', 0, $error); }
            }
            foreach (['name','order_email','order_email_name'] as $key) if (!is_string($location[$key] ?? null) || ($key === 'name' && trim($location[$key]) === '') || strlen($location[$key]) > 1000) throw new DomainException('Ungültiger Lagerstandort im Katalogstand.');
        }
        foreach ($catalog['services'] as $service) if (!is_string($service) || trim($service) === '' || strlen($service) > 2000) throw new DomainException('Ungültige Lagerleistung im Katalogstand.');
        if(array_key_exists('external_locations',$catalog))\App\Services\ExternalWarehouseLocations::fromJson(json_encode($catalog['external_locations'],JSON_THROW_ON_ERROR));
        return $catalog;
    }
}
