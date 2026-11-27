<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\SysadminAccess;
use App\Core\DatabaseSchema;
use DomainException;
use PDO;

/**
 * Nutzerauftrag 10.11.2026: Leistungsgruppe über den persönlichen Schreibtisch in ein anderes Angebot kopieren.
 * Kopiert den aktuellen Stand der Quellgruppe (Gruppe, Bausteine, Werte, Frachtmatrix, Tarifzeilen,
 * Preisanpassungen) als neue Gruppe ans Ende des Zielangebots. Nur innerhalb desselben Mandanten;
 * angebotsweite Zuordnungen bleiben unberührt. Nicht passende Bausteine → nichts einfügen.
 * Läuft ausschließlich innerhalb der Mutationstransaktion von OfferServiceGroupService.
 */
final class OfferServiceGroupCopy
{
    /** Spalten, die die neue Gruppe aus der Quellgruppe übernimmt; Position/Identität entsteht neu. */
    private const GROUP_KEEP = ['title','content','data_json','page_hint','page_break_before','page_break_after','edit_status',
        'required_hint','sector_code','service_group_kind','service_group_terms'];
    private const FREIGHT_TABLES = ['offer_freight_tariff_lines','offer_freight_matrices','offer_freight_price_adjustments'];

    public function __construct(private readonly PDO $pdo) {}

    /**
     * @param array $target  bereits für die Bearbeitung autorisiertes und gesperrtes Zielangebot
     * @param ?int  $tenant  Mandant des Mandantenpfads, null im bisherigen Wenzel-Pfad
     * @param callable(array):array $createGroup legt eine neue, leere Gruppe am Ende an
     */
    public function copy(int $actor, array $target, int $sourceGroupId, ?int $tenant, callable $createGroup): array
    {
        if (!$this->pdo->inTransaction()) throw new \LogicException('Transaktion erforderlich.');
        if ($sourceGroupId < 1) throw new DomainException('Bitte eine Leistungsgruppe vom Schreibtisch wählen.');
        $s = $this->pdo->prepare('SELECT * FROM offer_block_instances WHERE id=?');
        $s->execute([$sourceGroupId]);
        $group = $s->fetch(PDO::FETCH_ASSOC);
        if (!$group || (int)$group['is_enabled'] !== 1 || !OfferServiceGroupPolicy::isGroup($group)) {
            throw new DomainException('Die Leistungsgruppe ist nicht mehr verfügbar.');
        }
        $sourceOffer = $this->sourceOffer($actor, (int)$group['offer_id'], $tenant);
        if ((int)($sourceOffer['tenant_id'] ?? 0) !== (int)($target['tenant_id'] ?? 0)) {
            throw new DomainException('Leistungsgruppen können nur innerhalb desselben Mandanten kopiert werden.');
        }

        $s = $this->pdo->prepare('SELECT * FROM offer_block_instances WHERE offer_id=? AND service_group_id=? AND is_enabled=1 ORDER BY service_group_terms,service_group_order,id');
        $s->execute([(int)$group['offer_id'], $sourceGroupId]);
        $children = $s->fetchAll(PDO::FETCH_ASSOC);
        $freight = $this->freightRows(array_merge([$sourceGroupId], array_map('intval', array_column($children, 'id'))));
        $this->assertCopyable((int)$target['id'], $group, $children, $freight, $tenant);

        // Neue Gruppe exakt wie „Neue Leistungsgruppe“ ans Ende, danach Inhalte der Quellgruppe übernehmen.
        $created = $createGroup(['kind'=>(string)$group['service_group_kind'], 'title'=>(string)$group['title']]);
        $newGroup = (int)$created['group_id'];
        $columns = DatabaseSchema::columns($this->pdo, 'offer_block_instances');
        $values = [];
        foreach (self::GROUP_KEEP as $column) if (isset($columns[$column]) && array_key_exists($column, $group)) $values[$column] = $group[$column];
        // Eine übernommene manuelle Gruppenposition würde die Gruppe zwischen bestehende Gruppen schieben.
        $values['data_json'] = $this->withoutManualOrder((string)($group['data_json'] ?? ''));
        $this->update($newGroup, (int)$target['id'], $values + ['updated_by'=>$actor]);

        $map = [$sourceGroupId => $newGroup];
        foreach ($children as $row) {
            $old = (int)$row['id'];
            unset($row['id']);
            $row['offer_id'] = (int)$target['id'];
            $row['service_group_id'] = $newGroup;
            $row['service_group_deleted_token'] = null;
            $row['structure_parent_id'] = null; // im zweiten Schritt neu zugeordnet
            foreach (['created_by','updated_by'] as $c) if (array_key_exists($c, $row)) $row[$c] = $actor;
            foreach (['created_at','updated_at'] as $c) if (array_key_exists($c, $row)) $row[$c] = date('Y-m-d H:i:s');
            $map[$old] = $this->insert('offer_block_instances', $row);
        }
        // Bausteininterne Verweise auf das Zielangebot umschreiben; Verweise außerhalb der Gruppe entfallen.
        foreach ($children as $row) {
            $parent = (int)($row['structure_parent_id'] ?? 0);
            $this->update($map[(int)$row['id']], (int)$target['id'], [
                'structure_parent_id' => $map[$parent] ?? $newGroup,
                'data_json' => $this->rewriteReferences((string)($row['data_json'] ?? ''), $map),
            ]);
        }
        $groupData = $this->rewriteReferences((string)$values['data_json'], $map);
        if ($groupData !== $values['data_json']) $this->update($newGroup, (int)$target['id'], ['data_json'=>$groupData]);

        $this->copyFreight($freight, (int)$target['id'], $map, $actor, $tenant);
        // Nutzerauftrag 23.11.2026: kopierte Frachtbausteine erhalten eigene Frachtmatrizen (Matrix nur im Angebot).
        FreightMatrixOwnership::detachCopiedOffer($this->pdo, (int)$target['id'], array_values($map), $actor);
        return ['group_id'=>$newGroup, 'kind'=>(string)$group['service_group_kind'], 'source_offer_id'=>(int)$group['offer_id'],
            'source_group_id'=>$sourceGroupId, 'copied_ids'=>array_values($map)];
    }

    private function sourceOffer(int $actor, int $offerId, ?int $tenant): array
    {
        if ($tenant !== null) {
            $offer = (new \App\Tenancy\TenantOfferAccess($this->pdo))->offer($actor, $tenant, $offerId, 'view');
        } else {
            $s = $this->pdo->prepare('SELECT * FROM offers WHERE id=?');
            $s->execute([$offerId]);
            $offer = $s->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($offer && !SysadminAccess::allows($this->pdo, $actor)) {
                // Bisheriger Pfad: Leserecht wie in der Angebotsliste und am Schreibtisch.
                $p = $this->pdo->prepare("SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id
                    LEFT JOIN role_permissions rp ON rp.role_id=r.id LEFT JOIN permissions p ON p.id=rp.permission_id
                    WHERE ur.user_id=? AND (p.code='offers.view' OR LOWER(r.code)='superadmin') LIMIT 1");
                $p->execute([$actor]);
                if (!$p->fetchColumn()) $offer = null;
            }
        }
        if (!$offer || !empty($offer['hidden_at'])) throw new DomainException('Das Quellangebot ist nicht verfügbar.');
        return $offer;
    }

    /** Sammelt alle Hinderungsgründe, damit die Meldung die betroffenen Bausteine vollständig nennt. */
    private function assertCopyable(int $targetOffer, array $group, array $children, array $freight, ?int $tenant): void
    {
        $rows = array_merge([$group], $children);
        $ids = array_values(array_unique(array_filter(array_map(static fn(array $r): int => (int)$r['block_id'], $rows))));
        $libraries = [];
        if ($ids) {
            $s = $this->pdo->prepare('SELECT * FROM offer_blocks WHERE id IN ('.implode(',', array_fill(0, count($ids), '?')).')');
            $s->execute($ids);
            foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $library) $libraries[(int)$library['id']] = $library;
        }
        $s = $this->pdo->prepare('SELECT oc.service_scope FROM offers o LEFT JOIN offer_companies oc ON oc.id=o.offer_company_id WHERE o.id=?');
        $s->execute([$targetOffer]);
        $scope = (string)($s->fetchColumn() ?: 'all');
        $permitted = $tenant !== null ? $this->tenantPermissions($tenant, $rows, $freight) : null;
        $problems = [];
        foreach ($rows as $row) {
            $title = trim((string)($row['title'] ?? '')) ?: (string)($row['block_code'] ?? 'Baustein');
            $library = $libraries[(int)$row['block_id']] ?? null;
            $reasons = [];
            if (!$library || (int)$library['is_active'] !== 1) $reasons[] = 'Baustein ist in der Bibliothek nicht aktiv';
            elseif ($row !== $group) {
                try { OfferServiceGroupPolicy::assertAssignment($library, (string)$group['service_group_kind']); }
                catch (DomainException) { $reasons[] = 'passt nicht mehr zur Leistungsart'; }
            }
            try { OfferCompanyService::assertServiceScopeAllowsRows($scope, [$this->scopeRow($row)], $this->pdo); }
            catch (OfferCompanyRuleViolation) { $reasons[] = 'für die anbietende Firma des Angebots nicht zulässig'; }
            if ($permitted !== null && !$permitted((int)$row['id'], $row)) $reasons[] = 'Tarif, Vorlage oder Kalkulationsgrundlage ist für diesen Mandanten nicht freigegeben';
            if ($reasons) $problems[] = '„'.$title.'“ ('.implode(', ', $reasons).')';
        }
        if ($problems) {
            throw new DomainException('Die Leistungsgruppe wurde nicht eingefügt. Nicht passende Bausteine: '.implode('; ', $problems).'.');
        }
        // Kombinationsregeln der anbietenden Firma wie beim Laden eines Bausteins: bestehende plus neue Bausteine.
        $s = $this->pdo->prepare('SELECT block_code,group_code,structure_area,data_json FROM offer_block_instances WHERE offer_id=? AND COALESCE(is_enabled,1)=1');
        $s->execute([$targetOffer]);
        try { OfferCompanyService::assertServiceScopeAllowsRows($scope, array_map([$this, 'scopeRow'], array_merge($s->fetchAll(PDO::FETCH_ASSOC), $rows)), $this->pdo); }
        catch (OfferCompanyRuleViolation $e) { throw new DomainException('Die Leistungsgruppe wurde nicht eingefügt. '.$e->getMessage(), 0, $e); }
    }

    private function scopeRow(array $row): array
    {
        return ['block_code'=>$row['block_code'] ?? null, 'group_code'=>$row['group_code'] ?? null,
            'structure_area_key'=>$row['structure_area'] ?? null, 'data_json'=>$row['data_json'] ?? null];
    }

    /** Liefert eine Prüffunktion je Baustein; Freigaben werden je Vorgang frisch gelesen. */
    private function tenantPermissions(int $tenant, array $rows, array $freight): callable
    {
        $refs = []; $byBlock = []; $parents = [];
        $collect = function (array $data, int $block, bool $json) use (&$collect, &$refs, &$byBlock, &$parents): void {
            foreach ($data as $key => $value) {
                if (is_array($value)) { if ($json) $collect($value, $block, true); continue; }
                if (!$value) continue;
                $tariffKeys = $json ? ['tariff_set_id','freight_tariff_set_id','source_tariff_set_id','freight_matrix_id','matrix_id'] : ['tariff_set_id','freight_tariff_set_id','source_tariff_set_id'];
                if (in_array($key, $tariffKeys, true)) { $refs['tariff'][(int)$value] = true; $byBlock[$block][] = ['tariff', (int)$value]; }
                if (!$json && $key === 'zone_model_id') { $refs['zone_model'][(int)$value] = true; $byBlock[$block][] = ['zone_model', (int)$value]; }
                if (!$json && in_array($key, ['zone_id','source_zone_id'], true)) { $parents['freight_tariff_zones'][(int)$value][] = $block; }
                if (!$json && in_array($key, ['price_row_id','source_price_row_id'], true)) { $parents['freight_tariff_price_rows'][(int)$value][] = $block; }
            }
        };
        foreach ($rows as $row) {
            $block = (int)$row['id'];
            if (!empty($row['block_id'])) { $refs['block'][(int)$row['block_id']] = true; $byBlock[$block][] = ['block', (int)$row['block_id']]; }
            $json = trim((string)($row['data_json'] ?? ''));
            if ($json === '') continue;
            $data = json_decode($json, true);
            if (!is_array($data)) { $byBlock[$block][] = ['invalid', 0]; continue; }
            $collect($data, $block, true);
        }
        foreach ($freight['owner'] as $entry) $collect($entry['row'], $entry['block'], false);
        foreach ($parents as $table => $ids) {
            foreach (array_chunk(array_keys($ids), 500) as $chunk) {
                $s = $this->pdo->prepare('SELECT id,tariff_set_id FROM '.$table.' WHERE id IN ('.implode(',', array_fill(0, count($chunk), '?')).')');
                $s->execute($chunk);
                $found = [];
                foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $parent) {
                    $found[(int)$parent['id']] = true;
                    $refs['tariff'][(int)$parent['tariff_set_id']] = true;
                    foreach ($ids[(int)$parent['id']] as $block) $byBlock[$block][] = ['tariff', (int)$parent['tariff_set_id']];
                }
                foreach ($chunk as $id) if (!isset($found[$id])) foreach ($ids[$id] as $block) $byBlock[$block][] = ['invalid', 0];
            }
        }
        $resources = new \App\Tenancy\TenantOfferResources($this->pdo);
        $allowed = [];
        foreach ($refs as $kind => $ids) {
            $list = array_map(static fn(int $id): array => ['id'=>$id], array_keys($ids));
            $allowed[$kind] = array_fill_keys(array_map('intval', array_column($resources->filter($tenant, $kind, $list), 'id')), true);
        }
        return static function (int $block) use ($byBlock, $allowed): bool {
            foreach ($byBlock[$block] ?? [] as [$kind, $id]) if ($kind === 'invalid' || !isset($allowed[$kind][$id])) return false;
            return true;
        };
    }

    /** Frachtdaten der Gruppenbausteine; alle Kindtabellen hängen am Baustein (Produktivprüfung 10.11.2026). */
    private function freightRows(array $blocks): array
    {
        $result = ['owner'=>[]];
        foreach (self::FREIGHT_TABLES as $table) {
            $result[$table] = [];
            if (!DatabaseSchema::tableExists($this->pdo, $table)) continue;
            $s = $this->pdo->prepare('SELECT * FROM '.$table.' WHERE block_instance_id IN ('.implode(',', array_fill(0, count($blocks), '?')).') ORDER BY id');
            $s->execute($blocks);
            $result[$table] = $s->fetchAll(PDO::FETCH_ASSOC);
            foreach ($result[$table] as $row) $result['owner'][] = ['row'=>$row, 'block'=>(int)$row['block_instance_id']];
        }
        $matrices = array_map('intval', array_column($result['offer_freight_matrices'], 'id'));
        foreach (['offer_freight_matrix_rows','offer_freight_matrix_cells'] as $table) {
            $result[$table] = [];
            if (!$matrices || !DatabaseSchema::tableExists($this->pdo, $table)) continue;
            $owners = array_column($result['offer_freight_matrices'], 'block_instance_id', 'id');
            foreach (array_chunk($matrices, 500) as $chunk) {
                $s = $this->pdo->prepare('SELECT * FROM '.$table.' WHERE offer_matrix_id IN ('.implode(',', array_fill(0, count($chunk), '?')).') ORDER BY id');
                $s->execute($chunk);
                foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $result[$table][] = $row;
                    $result['owner'][] = ['row'=>$row, 'block'=>(int)$owners[(int)$row['offer_matrix_id']]];
                }
            }
        }
        return $result;
    }

    private function copyFreight(array $freight, int $target, array $blocks, int $actor, ?int $tenant): void
    {
        $lines = []; $matrices = []; $matrixRows = [];
        foreach ($freight['offer_freight_tariff_lines'] as $row) {
            $old = (int)$row['id'];
            $lines[$old] = $this->insert('offer_freight_tariff_lines', $this->prepared($row, $target, $blocks, $actor, $tenant));
        }
        foreach ($freight['offer_freight_matrices'] as $row) {
            $old = (int)$row['id'];
            $matrices[$old] = $this->insert('offer_freight_matrices', $this->prepared($row, $target, $blocks, $actor, $tenant));
        }
        foreach ($freight['offer_freight_matrix_rows'] as $row) {
            $old = (int)$row['id'];
            $row['offer_matrix_id'] = $this->mapped($matrices, $row['offer_matrix_id']);
            $matrixRows[$old] = $this->insert('offer_freight_matrix_rows', $this->stamped($row, $actor));
        }
        foreach ($freight['offer_freight_matrix_cells'] as $row) {
            $row['offer_matrix_id'] = $this->mapped($matrices, $row['offer_matrix_id']);
            $row['offer_matrix_row_id'] = $this->mapped($matrixRows, $row['offer_matrix_row_id']);
            if (array_key_exists('source_offer_line_id', $row)) $row['source_offer_line_id'] = $this->mapped($lines, $row['source_offer_line_id']);
            $this->insert('offer_freight_matrix_cells', $this->stamped($row, $actor));
        }
        foreach ($freight['offer_freight_price_adjustments'] as $row) {
            $row = $this->prepared($row, $target, $blocks, $actor, $tenant);
            if (array_key_exists('offer_matrix_id', $row)) $row['offer_matrix_id'] = $this->mapped($matrices, $row['offer_matrix_id']);
            $this->insert('offer_freight_price_adjustments', $row);
        }
    }

    private function prepared(array $row, int $target, array $blocks, int $actor, ?int $tenant): array
    {
        $row['offer_id'] = $target;
        $row['block_instance_id'] = $this->mapped($blocks, $row['block_instance_id']);
        if (array_key_exists('tenant_id', $row)) {
            if ($tenant !== null && (int)$row['tenant_id'] > 0 && (int)$row['tenant_id'] !== $tenant) throw new DomainException('Fremde Matrixzuordnung.');
            if ($tenant !== null) $row['tenant_id'] = $tenant;
        }
        return $this->stamped($row, $actor);
    }

    private function stamped(array $row, int $actor): array
    {
        unset($row['id']);
        foreach (['created_by','updated_by'] as $c) if (array_key_exists($c, $row)) $row[$c] = $actor;
        foreach (['created_at','updated_at'] as $c) if (array_key_exists($c, $row)) $row[$c] = date('Y-m-d H:i:s');
        return $row;
    }

    private function mapped(array $map, mixed $id): ?int
    {
        if (!(int)$id) return null;
        return $map[(int)$id] ?? throw new DomainException('Frachtdaten verweisen auf Daten außerhalb der Leistungsgruppe.');
    }

    private function withoutManualOrder(string $json): string
    {
        if (trim($json) === '') return $json;
        $data = json_decode($json, true);
        if (!is_array($data)) throw new DomainException('Die Daten der Leistungsgruppe sind beschädigt.');
        if (!array_key_exists('offer_manual_order', $data)) return $json;
        unset($data['offer_manual_order']);
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    private function rewriteReferences(string $json, array $map): string
    {
        if (trim($json) === '') return $json;
        $data = json_decode($json, true);
        if (!is_array($data)) throw new DomainException('Bausteindaten sind beschädigt und können nicht kopiert werden.');
        $changed = false;
        $walk = function (array &$node) use (&$walk, $map, &$changed): void {
            foreach ($node as $key => &$value) {
                if (in_array($key, ['logistics_child_ids','contact_child_ids'], true) && is_array($value)) {
                    $new = [];
                    foreach ($value as $id) if (isset($map[(int)$id])) $new[] = $map[(int)$id];
                    if ($new !== $value) { $value = $new; $changed = true; }
                } elseif (in_array($key, ['block_instance_id','structure_parent_id'], true) && $value) {
                    $value = $map[(int)$value] ?? null; $changed = true;
                } elseif (is_array($value)) {
                    $walk($value);
                }
            }
            unset($value);
        };
        $walk($data);
        return $changed ? json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : $json;
    }

    private function insert(string $table, array $row): int
    {
        $this->pdo->prepare('INSERT INTO '.$table.' (`'.implode('`,`', array_keys($row)).'`) VALUES ('.implode(',', array_fill(0, count($row), '?')).')')
            ->execute(array_values($row));
        $id = (int)(method_exists($this->pdo, 'lastInsertIdForTable') ? $this->pdo->lastInsertIdForTable($table) : $this->pdo->lastInsertId());
        if ($id < 1) throw new \RuntimeException('Neue ID fehlt.');
        return $id;
    }

    private function update(int $id, int $offer, array $values): void
    {
        if (!$values) return;
        $sets = array_map(static fn(string $c): string => '`'.$c.'`=?', array_keys($values));
        $this->pdo->prepare('UPDATE offer_block_instances SET '.implode(',', $sets).',updated_at=NOW() WHERE offer_id=? AND id=?')
            ->execute([...array_values($values), $offer, $id]);
    }
}
