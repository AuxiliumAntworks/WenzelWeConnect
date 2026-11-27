<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use DomainException;
use PDO;
use Throwable;

/**
 * Katalog der angebotenen Intermodal-Relationen (Terminal → Terminal), Migration 540.
 * Nutzerauftrag 25.11.2026: gemeinsam für alle Mandanten wie die Umschlagplätze, reine Übersicht
 * ohne Wirkung auf den Intermodal-Baustein. Ein Terminalpaar gibt es nur einmal; ist „vice versa“
 * gesetzt, ist auch die Gegenrichtung belegt.
 */
final class IntermodalTerminalRelationCatalog
{
    public const TABLE='offer_intermodal_terminal_relations';
    private const TEXT_MAX=190;
    private const NOTES_MAX=60000;
    private const DEPARTURES_MAX=60000;

    public static function ready(PDO $pdo): bool
    {
        return DatabaseSchema::tableExists($pdo,self::TABLE);
    }

    /** Alle Relationen mit Terminalnamen in einer Abfrage (keine Abfragen je Zeile). */
    public static function rows(PDO $pdo): array
    {
        if (!self::ready($pdo)) { return []; }
        return $pdo->query('SELECT r.*,f.name AS from_name,f.country_code AS from_country,f.is_active AS from_active,'
            .'t.name AS to_name,t.country_code AS to_country,t.is_active AS to_active FROM '.self::TABLE.' r '
            .'JOIN offer_intermodal_terminals f ON f.id=r.from_terminal_id '
            .'JOIN offer_intermodal_terminals t ON t.id=r.to_terminal_id '
            .'ORDER BY r.is_active DESC,r.sort_order,f.name,t.name,r.id')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Abbild der aktiven Relationen für den Intermodal-Baustein (Nutzerauftrag 25.11.2026: „Mögliche Relationen“
     * im PDF). Wird beim Speichern des Bausteins ins Angebot kopiert; spätere Katalogänderungen wirken erst nach
     * erneutem Speichern. Katalog-Sortierung, nur aktive Relationen.
     * @return list<array{relation_id:int,from:string,to:string,vice_versa:bool,departures:string,transit_time:string,notes:string}>
     */
    public static function snapshot(PDO $pdo): array
    {
        $out=[];
        foreach (self::rows($pdo) as $row) {
            if ((int)$row['is_active']!==1) { continue; }
            $out[]=['relation_id'=>(int)$row['id'],'from'=>(string)$row['from_name'],'to'=>(string)$row['to_name'],
                'vice_versa'=>(int)$row['vice_versa']===1,'departures'=>(string)$row['departures'],
                'transit_time'=>(string)$row['transit_time'],'notes'=>(string)($row['notes'] ?? '')];
        }
        return $out;
    }

    public static function find(PDO $pdo, int $id): ?array
    {
        if ($id<=0 || !self::ready($pdo)) { return null; }
        $stmt=$pdo->prepare('SELECT * FROM '.self::TABLE.' WHERE id=:id');
        $stmt->execute([':id'=>$id]);
        $row=$stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** Anzahl der Relationen, die einen Umschlagplatz als Start oder Ziel verwenden. */
    public static function terminalUsage(PDO $pdo, int $terminalId): int
    {
        if ($terminalId<=0 || !self::ready($pdo)) { return 0; }
        $stmt=$pdo->prepare('SELECT COUNT(*) FROM '.self::TABLE.' WHERE from_terminal_id=:from_id OR to_terminal_id=:to_id');
        $stmt->execute([':from_id'=>$terminalId,':to_id'=>$terminalId]);
        return (int)$stmt->fetchColumn();
    }

    /** Formularwerte aus dem Request bzw. einem gespeicherten Datensatz. */
    public static function form(array $source): array
    {
        return [
            'id'=>(int)($source['id'] ?? 0),
            'from_terminal_id'=>(int)($source['from_terminal_id'] ?? 0),
            'to_terminal_id'=>(int)($source['to_terminal_id'] ?? 0),
            'vice_versa'=>!empty($source['vice_versa']) ? 1 : 0,
            'departures'=>self::editorValue((string)($source['departures'] ?? '')),
            'transit_time'=>trim((string)($source['transit_time'] ?? '')),
            'notes'=>(string)($source['notes'] ?? ''),
            'sort_order'=>(int)($source['sort_order'] ?? 100),
            'is_active'=>!empty($source['is_active']) ? 1 : 0,
        ];
    }

    /**
     * Feldbezogene Prüfung. Schlüssel = Feldname, Wert = Meldung am Feld.
     * @return array<string,string>
     */
    public static function validate(PDO $pdo, array $form): array
    {
        $errors=[];
        $terminals=self::terminalIds($pdo,[$form['from_terminal_id'],$form['to_terminal_id']]);
        if ($form['from_terminal_id']<=0) { $errors['from_terminal_id']='Bitte einen Start-Umschlagplatz wählen.'; }
        elseif (!isset($terminals[$form['from_terminal_id']])) { $errors['from_terminal_id']='Dieser Umschlagplatz ist nicht mehr vorhanden.'; }
        if ($form['to_terminal_id']<=0) { $errors['to_terminal_id']='Bitte einen Ziel-Umschlagplatz wählen.'; }
        elseif (!isset($terminals[$form['to_terminal_id']])) { $errors['to_terminal_id']='Dieser Umschlagplatz ist nicht mehr vorhanden.'; }
        elseif ($form['to_terminal_id']===$form['from_terminal_id']) { $errors['to_terminal_id']='Start und Ziel müssen verschiedene Umschlagplätze sein.'; }
        // Abfahrten mehrzeilig mit Editor.js (Nutzerentscheidung 25.11.2026, Migration 541: Spalte TEXT).
        if (strlen($form['departures'])>self::DEPARTURES_MAX) { $errors['departures']='Die Abfahrten sind zu lang.'; }
        if (mb_strlen($form['transit_time'])>self::TEXT_MAX) { $errors['transit_time']='Höchstens '.self::TEXT_MAX.' Zeichen.'; }
        if (strlen($form['notes'])>self::NOTES_MAX) { $errors['notes']='Der Hinweis ist zu lang.'; }
        if (!isset($errors['from_terminal_id']) && !isset($errors['to_terminal_id'])) {
            $conflict=self::conflict($pdo,$form);
            if ($conflict!==null) { $errors['to_terminal_id']=$conflict; }
        }
        return $errors;
    }

    /**
     * Speichert eine Relation; Duplikatprüfung und Schreiben in derselben Transaktion.
     * @return array{id:int,created:bool}
     * @throws RelationValidationException
     */
    public static function save(PDO $pdo, array $form, int $userId): array
    {
        if (!self::ready($pdo)) { throw new DomainException('Für die Relationen fehlt Migration 540.'); }
        $now=date('Y-m-d H:i:s');
        $notes=editorjs_has_visible_content($form['notes']) ? $form['notes'] : null;
        $pdo->beginTransaction();
        try {
            $errors=self::validate($pdo,$form);
            if ($form['id']>0 && self::find($pdo,$form['id'])===null) { $errors['from_terminal_id']='Diese Relation wurde inzwischen gelöscht. Bitte die Seite neu laden.'; }
            if ($errors!==[]) { throw new RelationValidationException($errors); }
            // Jeder Platzhalter nur einmal je Anweisung (native Prepared Statements in MariaDB).
            $params=[':from_id'=>$form['from_terminal_id'],':to_id'=>$form['to_terminal_id'],':vice_versa'=>$form['vice_versa'],
                ':departures'=>$form['departures'],':transit_time'=>$form['transit_time'],':notes'=>$notes,
                ':sort_order'=>$form['sort_order'],':is_active'=>$form['is_active'],':user'=>$userId,':now'=>$now];
            if ($form['id']>0) {
                $pdo->prepare('UPDATE '.self::TABLE.' SET from_terminal_id=:from_id,to_terminal_id=:to_id,vice_versa=:vice_versa,'
                    .'departures=:departures,transit_time=:transit_time,notes=:notes,sort_order=:sort_order,is_active=:is_active,'
                    .'updated_by=:user,updated_at=:now WHERE id=:id')->execute($params+[':id'=>$form['id']]);
                $id=$form['id'];$created=false;
            } else {
                $pdo->prepare('INSERT INTO '.self::TABLE.' (from_terminal_id,to_terminal_id,vice_versa,departures,transit_time,notes,'
                    .'sort_order,is_active,created_by,updated_by,created_at,updated_at) VALUES (:from_id,:to_id,:vice_versa,:departures,'
                    .':transit_time,:notes,:sort_order,:is_active,:user,:user_updated,:now,:now_updated)')
                    ->execute($params+[':user_updated'=>$userId,':now_updated'=>$now]);
                $id=self::idOfPair($pdo,$form['from_terminal_id'],$form['to_terminal_id']);$created=true;
            }
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $error;
        }
        return ['id'=>$id,'created'=>$created];
    }

    /** @return array{from_terminal_id:int,to_terminal_id:int}|null gelöschter Datensatz */
    public static function delete(PDO $pdo, int $id): ?array
    {
        $row=self::find($pdo,$id);
        if ($row===null) { return null; }
        $pdo->prepare('DELETE FROM '.self::TABLE.' WHERE id=:id LIMIT 1')->execute([':id'=>$id]);
        return ['from_terminal_id'=>(int)$row['from_terminal_id'],'to_terminal_id'=>(int)$row['to_terminal_id']];
    }

    /** Leerer Editor.js-Inhalt wird als leerer Text gespeichert; Bestandstext bleibt unverändert. */
    private static function editorValue(string $value): string
    {
        $value=trim($value);
        return editorjs_is_json($value) && !editorjs_has_visible_content($value) ? '' : $value;
    }

    /**
     * Abfahrten als Klartext mit Zeilenumbrüchen: Editor.js-Daten (neu) oder bisheriger einzeiliger Text.
     */
    public static function departuresText(string $value): string
    {
        $value=trim($value);
        if ($value==='') { return ''; }
        return editorjs_is_json($value) ? editorjs_multiline_plain_text(editorjs_html($value)) : $value;
    }

    /** Anzeige „A → B“ bzw. „A ↔ B“. */
    public static function label(string $from, string $to, bool $viceVersa): string
    {
        return $from.($viceVersa ? ' ↔ ' : ' → ').$to;
    }

    private static function conflict(PDO $pdo, array $form): ?string
    {
        if (!self::ready($pdo)) { return null; }
        // Gleiche Richtung immer; Gegenrichtung, wenn eine der beiden Relationen „vice versa“ ist.
        $stmt=$pdo->prepare('SELECT id,from_terminal_id,vice_versa FROM '.self::TABLE
            .' WHERE id<>:id AND ((from_terminal_id=:from_a AND to_terminal_id=:to_a) OR (from_terminal_id=:to_b AND to_terminal_id=:from_b))');
        $stmt->execute([':id'=>$form['id'],':from_a'=>$form['from_terminal_id'],':to_a'=>$form['to_terminal_id'],
            ':to_b'=>$form['to_terminal_id'],':from_b'=>$form['from_terminal_id']]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            if ((int)$row['from_terminal_id']===$form['from_terminal_id']) { return 'Diese Relation ist bereits angelegt.'; }
            if ((int)$row['vice_versa']===1) { return 'Die Gegenrichtung ist bereits mit „vice versa“ angelegt.'; }
            if ($form['vice_versa']===1) { return 'Die Gegenrichtung ist bereits als eigene Relation angelegt; „vice versa“ ist daher nicht möglich.'; }
        }
        return null;
    }

    /** @param list<int> $ids @return array<int,true> */
    private static function terminalIds(PDO $pdo, array $ids): array
    {
        $ids=array_values(array_unique(array_filter(array_map('intval',$ids),static fn(int $id): bool=>$id>0)));
        if ($ids===[]) { return []; }
        $placeholders=[];$params=[];
        foreach ($ids as $index=>$id) { $placeholders[]=':t'.$index;$params[':t'.$index]=$id; }
        $stmt=$pdo->prepare('SELECT id FROM offer_intermodal_terminals WHERE id IN ('.implode(',',$placeholders).')');
        $stmt->execute($params);
        return array_fill_keys(array_map('intval',$stmt->fetchAll(PDO::FETCH_COLUMN) ?: []),true);
    }

    /** ID über den eindeutigen Paarindex statt lastInsertId (AuditedPDO liefert dort eine Protokoll-ID). */
    private static function idOfPair(PDO $pdo, int $from, int $to): int
    {
        $stmt=$pdo->prepare('SELECT id FROM '.self::TABLE.' WHERE from_terminal_id=:from_id AND to_terminal_id=:to_id');
        $stmt->execute([':from_id'=>$from,':to_id'=>$to]);
        return (int)$stmt->fetchColumn();
    }
}
