<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\Auth;
use App\Auth\SysadminAccess;
use App\Core\DatabaseSchema;
use DomainException;
use PDO;

/** Offer-owned information only. Never participates in freight price calculation. */
final class OfferFreightBulkinessService
{
    public static function normalize(mixed $rows, ?array $allowedUnits = ['ldm','cbm']): array
    {
        if (!is_array($rows) || count($rows)>100) throw new DomainException('Bitte gültige Sperrigkeitszeilen eingeben (höchstens 100).');
        $result=[];
        foreach ($rows as $row) {
            if (is_array($row) && array_key_exists('text', $row)) {
                $result[]=['text'=>self::text($row['text'])];
                continue;
            }
            if (!is_array($row) || !is_string($row['kg']??null) || !is_string($row['unit']??null)) throw new DomainException('Ungültige Sperrigkeitszeile.');
            $kg=trim($row['kg']);$unit=trim($row['unit']);
            if ($kg==='' && $unit==='') continue;
            if (!preg_match('/^\d{1,7}(?:[,.]\d{1,3})?$/D',$kg) || (float)str_replace(',','.',$kg)<=0) throw new DomainException('Sperrigkeit: Bitte einen positiven kg-Wert mit höchstens drei Nachkommastellen eingeben.');
            FreightBulkinessUnitCatalog::name($unit);
            if ($allowedUnits !== null && !in_array($unit,$allowedUnits,true)) throw new DomainException('Sperrigkeit: Bitte eine gültige Einheit auswählen.');
            $kg=rtrim(rtrim(number_format((float)str_replace(',','.',$kg),3,'.',''),'0'),'.');
            $result[]=['kg'=>$kg,'unit'=>$unit];
        }
        return $result;
    }

    public static function text(mixed $value): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || preg_match('/[\x00-\x1F\x7F]/u', $value)) {
            throw new DomainException('Sperrigkeit: Bitte gültigen einzeiligen Freitext eingeben.');
        }
        $value=trim($value);
        if ($value==='' || mb_strlen($value)>500) throw new DomainException('Sperrigkeit: Bitte Freitext mit 1 bis 500 Zeichen eingeben.');
        return $value;
    }

    public static function line(array $row): string
    {
        return $row['text'] ?? (rtrim(rtrim(number_format((float)$row['kg'],3,',','.'),'0'),',').' kg je '.$row['unit']);
    }

    public static function decode(?string $json): array
    {
        if ($json===null || $json==='') return [];
        try { $rows=json_decode($json,true,32,JSON_THROW_ON_ERROR); }
        catch (\JsonException $e) { throw new DomainException('Gespeicherte Sperrigkeit ist ungültig.',0,$e); }
        return self::normalize($rows, null);
    }

    public static function lines(?string $json): array
    {
        return array_map(self::line(...),self::decode($json));
    }

    public static function draftKey(int $offer,int $block,int $set): string { return 'freight_bulkiness_'.$offer.'_'.$block.'_'.$set; }

    private static function matrix(PDO $pdo,int $offer,int $block,int $set,bool $lock=false): ?array
    {
        $sql='SELECT m.* FROM offer_freight_matrices m JOIN offers o ON o.id=m.offer_id WHERE m.offer_id=:offer AND m.source_tariff_set_id=:set AND (m.tenant_id IS NULL OR m.tenant_id=o.tenant_id) AND '.($block>0?'m.block_instance_id=:block':'m.block_instance_id IS NULL').' ORDER BY m.id DESC LIMIT 1'.($lock?' FOR UPDATE':'');
        $params=[':offer'=>$offer,':set'=>$set];if($block>0)$params[':block']=$block;
        $s=$pdo->prepare($sql);$s->execute($params);return $s->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function revision(array $matrix): string { return hash('sha256',(string)$matrix['id'].'|'.(string)($matrix['bulkiness_rules_json']??'')); }

    public static function formData(PDO $pdo,int $offer,int $block,int $set): ?array
    {
        if ($set<=0 || !DatabaseSchema::cachedHasColumn($pdo,'offer_freight_matrices','bulkiness_rules_json')) return null;
        $matrix=self::matrix($pdo,$offer,$block,$set);if(!$matrix)return null;
        $draft=$_SESSION[self::draftKey($offer,$block,$set)]??null;
        return ['rows'=>$draft['post']['bulkiness_rows']??self::decode($matrix['bulkiness_rules_json']??null),
            'saved_lines'=>self::lines($matrix['bulkiness_rules_json']??null),'revision'=>self::revision($matrix),'error'=>$draft['error']??'', 'draft'=>$draft['post']??[]];
    }

    /** Must execute in the same transaction as the existing matrix save. Missing field = old form. */
    public static function save(PDO $pdo,int $offer,int $block,int $set,array $post,?int $actor): void
    {
        if (!array_key_exists('bulkiness_present',$post)) return;
        if (!$pdo->inTransaction()) throw new \LogicException('Sperrigkeit benötigt die Matrix-Speichertransaktion.');
        // Further tenants: the offer must belong to the workspace tenant (Paket C-I); previous path unchanged.
        \App\Tenancy\LegacyOfferTenantGate::requireOffer($offer);
        SysadminAccess::allows($pdo,(int)$actor,true);
        if (!Auth::can('offers.edit') || (int)(Auth::user()['id']??0)!==$actor) throw new DomainException('Zugriff verweigert.');
        $s=$pdo->prepare('SELECT * FROM offers WHERE id=:id FOR UPDATE');$s->execute([':id'=>$offer]);$owner=$s->fetch();
        if (!$owner || OfferEditLockService::isLocked($owner)) throw new DomainException('Das Angebot kann derzeit nicht bearbeitet werden.');
        if($block>0){$s=$pdo->prepare('SELECT id FROM offer_block_instances WHERE id=:id AND offer_id=:offer FOR UPDATE');$s->execute([':id'=>$block,':offer'=>$offer]);if(!$s->fetchColumn())throw new DomainException('Der Baustein gehört nicht zum Angebot.');}
        if (!DatabaseSchema::cachedHasColumn($pdo,'offer_freight_matrices','bulkiness_rules_json')) throw new DomainException('Für Sperrigkeit bitte zuerst Migration 408 bereitstellen.');
        $matrix=self::matrix($pdo,$offer,$block,$set,true);
        if(!$matrix)throw new DomainException('Die Angebotsmatrix ist nicht mehr verfügbar.');
        $savedRows=self::decode($matrix['bulkiness_rules_json']??null);
        // Only legacy forms need the catalog; new free-text rows have no unit lookup.
        $legacyRows=array_filter(is_array($post['bulkiness_rows']??null)?array_slice($post['bulkiness_rows'],0,100):[], static fn($row):bool=>is_array($row) && !array_key_exists('text',$row));
        $units=$legacyRows ? array_values(array_unique([...FreightBulkinessUnitCatalog::accepted(FreightBulkinessUnitCatalog::current($pdo)), ...array_column($savedRows,'unit')])) : [];
        $rows=self::normalize($post['bulkiness_rows']??[], $units);
        if (!is_string($post['bulkiness_revision']??null) || !hash_equals(self::revision($matrix),$post['bulkiness_revision'])) throw new DomainException('Die Sperrigkeit wurde inzwischen geändert. Gespeicherten Stand prüfen und die eigenen Eingaben erneut speichern.');
        // A new form displaying an unchanged historical rule must not rewrite its representation.
        foreach ($rows as $index=>&$row) {
            if (isset($row['text'], $savedRows[$index]) && $row['text']===self::line($savedRows[$index])) $row=$savedRows[$index];
        }
        unset($row);
        $json=json_encode($rows,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        if($savedRows===$rows)return;
        $pdo->prepare('UPDATE offer_freight_matrices SET bulkiness_rules_json=:rules,updated_by=:actor,updated_at=NOW() WHERE id=:id AND offer_id=:offer')->execute([':rules'=>$json,':actor'=>$actor,':id'=>$matrix['id'],':offer'=>$offer]);
        // Same transaction; a failed audit insert must also roll back the matrix write.
        $pdo->prepare('INSERT INTO audit_logs(user_id,event_type,entity_type,entity_id,new_data,created_at) VALUES(:actor,:event,:type,:id,:data,NOW())')->execute([':actor'=>$actor,':event'=>'offer.freight_bulkiness_saved',':type'=>'offer',':id'=>(string)$offer,':data'=>json_encode(['matrix_id'=>(int)$matrix['id'],'block_instance_id'=>$block,'rows'=>$rows],JSON_THROW_ON_ERROR)]);
    }
}
