<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use DomainException;
use PDO;

/**
 * Gemeinsamer Katalog „Enthaltene Leistungen“ des Intermodal-Bausteins (Migration 483).
 * Angebote speichern eine eigene Kopie; Katalogänderungen wirken nur auf neue Relationen.
 */
final class IntermodalIncludedServiceCatalog
{
    public const TABLE='offer_intermodal_included_services';
    public const MAX_ROWS=100;

    public static function ready(PDO $pdo): bool
    {
        return DatabaseSchema::tableExists($pdo,self::TABLE);
    }

    /** @return list<array{id:int,label:string,default_quantity:string,is_default:bool,is_active:bool,sort_order:int}> */
    public static function rows(PDO $pdo, bool $activeOnly=true): array
    {
        if (!self::ready($pdo)) { return []; }
        $sql='SELECT id,label,default_quantity,is_default,is_active,sort_order FROM '.self::TABLE
            .($activeOnly?' WHERE is_active=1':'').' ORDER BY is_active DESC,sort_order,label,id';
        return array_map(static fn(array $row): array => [
            'id'=>(int)$row['id'],'label'=>(string)$row['label'],'default_quantity'=>(string)$row['default_quantity'],
            'is_default'=>(bool)$row['is_default'],'is_active'=>(bool)$row['is_active'],'sort_order'=>(int)$row['sort_order'],
        ],$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /** Vorbelegung neuer Relationen: aktive Standardeinträge als Angebotskopie. */
    public static function defaults(array $rows): array
    {
        $defaults=[];
        foreach ($rows as $row) {
            if (!empty($row['is_default']) && !empty($row['is_active'])) {
                $defaults[]=['source_id'=>(string)$row['id'],'quantity'=>(string)$row['default_quantity'],'text'=>(string)$row['label']];
            }
        }
        return $defaults;
    }

    /**
     * Speichert die gesamte Liste. Entfernte Einträge werden deaktiviert, nicht gelöscht.
     * @return array{inserted:int,updated:int,deactivated:int}
     */
    public static function save(PDO $pdo, mixed $rawRows, int $userId): array
    {
        if (!self::ready($pdo)) { throw new DomainException('Für den Katalog „Enthaltene Leistungen“ fehlt Migration 483.'); }
        $rows=is_array($rawRows)?array_values(array_filter($rawRows,'is_array')):[];
        if (count($rows)>self::MAX_ROWS) { throw new DomainException('Höchstens '.self::MAX_ROWS.' Einträge sind möglich.'); }
        $normalized=[];
        foreach ($rows as $index=>$row) {
            $label=trim(preg_replace('/\s+/u',' ',(string)($row['label'] ?? '')) ?? '');
            $quantity=trim((string)($row['default_quantity'] ?? ''));
            $id=(int)($row['id'] ?? 0);
            if ($label==='' && $quantity==='' && $id===0) { continue; }
            if ($label==='') { throw new DomainException('Eintrag '.($index+1).': Bitte eine Bezeichnung angeben.'); }
            if (mb_strlen($label)>190) { throw new DomainException('Eintrag '.($index+1).': Die Bezeichnung ist zu lang (höchstens 190 Zeichen).'); }
            if (mb_strlen($quantity)>20) { throw new DomainException('Eintrag '.($index+1).': Die Anzahl ist zu lang (höchstens 20 Zeichen).'); }
            $normalized[]=['id'=>$id,'label'=>$label,'default_quantity'=>$quantity,'is_default'=>!empty($row['is_default'])?1:0,'sort_order'=>($index+1)*10];
        }
        $result=['inserted'=>0,'updated'=>0,'deactivated'=>0];
        $pdo->beginTransaction();
        try {
            $existing=array_column(self::rows($pdo,false),null,'id');
            $kept=[];
            $now=date('Y-m-d H:i:s');
            $update=$pdo->prepare('UPDATE '.self::TABLE.' SET label=:label,default_quantity=:quantity,is_default=:is_default,is_active=1,sort_order=:sort_order,updated_by=:user,updated_at=:now WHERE id=:id');
            // Jeder Platzhalter nur einmal je Anweisung (native Prepared Statements in MariaDB).
            $insert=$pdo->prepare('INSERT INTO '.self::TABLE.' (label,default_quantity,is_default,is_active,sort_order,created_by,updated_by,created_at,updated_at) VALUES (:label,:quantity,:is_default,1,:sort_order,:user,:user_updated,:now,:now_updated)');
            foreach ($normalized as $row) {
                $params=[':label'=>$row['label'],':quantity'=>$row['default_quantity'],':is_default'=>$row['is_default'],':sort_order'=>$row['sort_order'],':user'=>$userId,':now'=>$now];
                if ($row['id']>0) {
                    if (!isset($existing[$row['id']])) { throw new DomainException('Ein Katalogeintrag wurde inzwischen entfernt. Bitte die Seite neu laden.'); }
                    $update->execute($params+[':id'=>$row['id']]);
                    $kept[$row['id']]=true;$result['updated']++;
                } else {
                    $insert->execute($params+[':user_updated'=>$userId,':now_updated'=>$now]);$result['inserted']++;
                }
            }
            $deactivate=$pdo->prepare('UPDATE '.self::TABLE.' SET is_active=0,updated_by=:user,updated_at=:now WHERE id=:id AND is_active=1');
            foreach ($existing as $id=>$row) {
                if (!isset($kept[$id]) && $row['is_active']) { $deactivate->execute([':user'=>$userId,':now'=>$now,':id'=>$id]);$result['deactivated']++; }
            }
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $error;
        }
        return $result;
    }
}
