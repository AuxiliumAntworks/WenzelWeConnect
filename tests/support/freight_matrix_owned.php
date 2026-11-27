<?php
declare(strict_types=1);
// Nutzerauftrag 23.11.2026: Frachtmatrix nur im Angebot – gemeinsame Testhilfen für Importtests:
// Migration 538 anwenden, zentrale Zonenmodelle/Länderzonen dürfen nicht entstehen, PLZ/Zonenangaben an der Matrix lesen.

function freightOwnedSchema(PDO $pdo): void
{
    $sql = (string)file_get_contents(dirname(__DIR__, 2).'/_database/migrations/538_freight_matrix_offer_owned_schema.sql');
    foreach (App\Database\MigrationRunner::splitStatements($sql) as $statement) { $pdo->exec($statement); }
    App\Core\DatabaseSchema::forget($pdo);
}

/** Anzahl zentraler Zonenmodell- und Länderzonen-Zeilen (nur vorhandene Tabellen). */
function freightCentralZoneRows(PDO $pdo): int
{
    $total = 0;
    foreach (['freight_zone_models', 'freight_zone_model_zones', 'freight_zone_model_plz_ranges', 'freight_country_zones', 'freight_country_zone_plz_ranges'] as $table) {
        try { $total += (int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn(); } catch (PDOException) {}
    }
    return $total;
}

/** PLZ-Bereiche einer Matrixzone wie im Import-Payload (from/to/label). */
function freightSetZoneRanges(PDO $pdo, int $setId, int $zoneNumber): array
{
    $stmt = $pdo->prepare("SELECT r.plz_from AS `from`, r.plz_to AS `to`, COALESCE(r.label,'') AS label FROM freight_tariff_zone_plz_ranges r JOIN freight_tariff_zones z ON z.id=r.zone_id WHERE z.tariff_set_id=? AND z.zone_number=? ORDER BY r.sort_order, r.id");
    $stmt->execute([$setId, $zoneNumber]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** @return array{zone_model_name:?string,zone_model_sender_location:?string,is_parcel_shipping:int} */
function freightSetZoneInfo(PDO $pdo, int $setId): array
{
    $stmt = $pdo->prepare('SELECT zone_model_name, zone_model_sender_location, is_parcel_shipping FROM freight_tariff_sets WHERE id=?');
    $stmt->execute([$setId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    return ['zone_model_name' => $row['zone_model_name'] ?? null, 'zone_model_sender_location' => $row['zone_model_sender_location'] ?? null, 'is_parcel_shipping' => (int)($row['is_parcel_shipping'] ?? 0)];
}
