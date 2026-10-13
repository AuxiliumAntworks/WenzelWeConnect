<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

/** Maintains the existing contact-group and booking-placeholder catalog defaults. */
final class OfferContactCatalogService
{
    public static function ensureContactGroup(PDO $pdo, bool $strict = false): void {
        // v475: Runtime-Upsert, damit der neue Gesamtbaustein "Kontakt" auch auf
        // bestehenden Installationen ohne manuelles Ausführen einzelner Migrationen sofort im Picker vorhanden ist.
        try {
            if (!$strict && OfferContactCatalogPreparation::completed($pdo)) { return; }
            if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_blocks') || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_block_categories')) { if ($strict) { throw new \RuntimeException('Kontaktkatalog-Voraussetzung fehlt.'); } return; }

            if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_block_groups')) {
                $stmt = $pdo->prepare('SELECT id FROM offer_block_groups WHERE code=:code LIMIT 1');
                $stmt->execute([':code' => 'contact_group']);
                $groupId = (int)$stmt->fetchColumn();
                if ($groupId) {
                    $upd = $pdo->prepare('UPDATE offer_block_groups SET name=:name, description=:description, is_active=1, updated_at=NOW() WHERE id=:id');
                    $upd->execute([':name'=>'Kontakt', ':description'=>'Gesamtbaustein fuer Unternehmen, Ansprechpartner und Auftragskontakt.', ':id'=>$groupId]);
                } else {
                    $cols = \App\Core\DatabaseSchema::cachedColumns($pdo, 'offer_block_groups');
                    $data = ['code'=>'contact_group','name'=>'Kontakt','description'=>'Gesamtbaustein fuer Unternehmen, Ansprechpartner und Auftragskontakt.','sort_order'=>260,'is_active'=>1,'created_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s')];
                    if (isset($cols['default_number_prefix'])) { $data['default_number_prefix'] = ''; }
                    if (isset($cols['is_required_offer'])) { $data['is_required_offer'] = 0; }
                    if (isset($cols['is_required_pdf'])) { $data['is_required_pdf'] = 0; }
                    if (isset($cols['is_validation_relevant'])) { $data['is_validation_relevant'] = 0; }
                    $keys = array_values(array_intersect(array_keys($data), array_keys($cols)));
                    if ($keys) {
                        $sql = 'INSERT INTO offer_block_groups (`'.implode('`,`',$keys).'`) VALUES (:'.implode(',:',$keys).')';
                        $params=[]; foreach($keys as $k){ $params[':'.$k]=$data[$k]; }
                        $pdo->prepare($sql)->execute($params);
                    }
                }
            }

            $catStmt = $pdo->query("SELECT id FROM offer_block_categories WHERE code='contact' LIMIT 1");
            $categoryId = (int)($catStmt ? $catStmt->fetchColumn() : 0);
            if (!$categoryId) {
                $catStmt = $pdo->query("SELECT id FROM offer_block_categories WHERE code='terms' LIMIT 1");
                $categoryId = (int)($catStmt ? $catStmt->fetchColumn() : 0);
            }
            if (!$categoryId) {
                $catStmt = $pdo->query('SELECT MIN(id) FROM offer_block_categories');
                $categoryId = (int)($catStmt ? $catStmt->fetchColumn() : 0);
            }
            if (!$categoryId) { if ($strict) { throw new \RuntimeException('Kontaktkatalog-Voraussetzung fehlt.'); } return; }

            $stmt = $pdo->prepare('SELECT id FROM offer_blocks WHERE code=:code LIMIT 1');
            $stmt->execute([':code' => 'wenzel.contact_group']);
            $blockId = (int)$stmt->fetchColumn();
            $defaultData = json_encode(['editor'=>'contact_group','loaded_from_block'=>true,'contact_child_ids'=>[],'contact_child_ids_touched'=>false], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            $config = json_encode(['editor'=>'contact_group','combines'=>['company_contact','contact_persons','booking_contact']], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            if ($blockId) {
                $cols = \App\Core\DatabaseSchema::cachedColumns($pdo, 'offer_blocks');
                $sets = [];
                $params = [':id'=>$blockId];
                $assign = [
                    'category_id'=>$categoryId,
                    'name'=>'Kontakt',
                    'description'=>'Gesamtbaustein: buendelt Unternehmen, Ansprechpartner und Auftragskontakt in der PDF-Ausgabe unter einem gemeinsamen Punkt.',
                    'block_type'=>'custom',
                    'group_code'=>'contact_group',
                    'default_display_number'=>'18',
                    'default_title'=>'Kontakt',
                    'default_content'=>'',
                    'default_data_json'=>$defaultData,
                    'config_json'=>$config,
                    'is_required'=>0,
                    'is_repeatable'=>0,
                    'sort_order'=>260,
                    'is_active'=>1,
                    'updated_at'=>date('Y-m-d H:i:s'),
                ];
                foreach ($assign as $col=>$val) {
                    if (isset($cols[$col])) { $sets[] = '`'.$col.'`=:' . $col; $params[':'.$col] = $val; }
                }
                if ($sets) { $pdo->prepare('UPDATE offer_blocks SET '.implode(',', $sets).' WHERE id=:id')->execute($params); }
                return;
            }

            $cols = \App\Core\DatabaseSchema::cachedColumns($pdo, 'offer_blocks');
            $data = [
                'category_id'=>$categoryId,
                'code'=>'wenzel.contact_group',
                'name'=>'Kontakt',
                'description'=>'Gesamtbaustein: buendelt Unternehmen, Ansprechpartner und Auftragskontakt in der PDF-Ausgabe unter einem gemeinsamen Punkt.',
                'block_type'=>'custom',
                'group_code'=>'contact_group',
                'default_display_number'=>'18',
                'default_title'=>'Kontakt',
                'default_content'=>'',
                'default_data_json'=>$defaultData,
                'config_json'=>$config,
                'is_required'=>0,
                'is_repeatable'=>0,
                'sort_order'=>260,
                'is_active'=>1,
                'created_at'=>date('Y-m-d H:i:s'),
                'updated_at'=>date('Y-m-d H:i:s'),
            ];
            $keys = array_values(array_intersect(array_keys($data), array_keys($cols)));
            if ($keys) {
                $sql = 'INSERT INTO offer_blocks (`'.implode('`,`',$keys).'`) VALUES (:'.implode(',:',$keys).')';
                $params=[]; foreach($keys as $k){ $params[':'.$k]=$data[$k]; }
                $pdo->prepare($sql)->execute($params);
            }
        } catch (Throwable $e) {
            if ($strict) { throw $e; }
            // Darf die Angebotsseite nie blockieren. Falls nötig, ist der Fehler über die bestehende Diagnose sichtbar.
        }
    }

    public static function ensureBookingPlaceholder(PDO $pdo, bool $strict = false): void {
        try {
            if (!$strict && OfferContactCatalogPreparation::completed($pdo)) { return; }
            if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_blocks') || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_block_categories')) { if ($strict) { throw new \RuntimeException('Kontaktkatalog-Voraussetzung fehlt.'); } return; }
            $catStmt = $pdo->query("SELECT id FROM offer_block_categories WHERE code='contact' LIMIT 1");
            $categoryId = (int)($catStmt ? $catStmt->fetchColumn() : 0);
            if (!$categoryId) { $catStmt = $pdo->query("SELECT id FROM offer_block_categories WHERE code='terms' LIMIT 1"); $categoryId = (int)($catStmt ? $catStmt->fetchColumn() : 0); }
            if (!$categoryId) { $catStmt = $pdo->query('SELECT MIN(id) FROM offer_block_categories'); $categoryId = (int)($catStmt ? $catStmt->fetchColumn() : 0); }
            if (!$categoryId) { if ($strict) { throw new \RuntimeException('Kontaktkatalog-Voraussetzung fehlt.'); } return; }
            if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_block_groups')) {
                $cols = \App\Core\DatabaseSchema::cachedColumns($pdo, 'offer_block_groups');
                $data = ['code'=>'booking_contact','name'=>'Auftragskontakt','description'=>'Allgemeine Telefon- und Mailadresse fuer Auftragsbuchungen je Bereich.','sort_order'=>263,'is_active'=>1,'created_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s')];
                if (isset($cols['default_number_prefix'])) { $data['default_number_prefix']=''; }
                if (isset($cols['is_required_offer'])) { $data['is_required_offer']=0; }
                if (isset($cols['is_required_pdf'])) { $data['is_required_pdf']=0; }
                if (isset($cols['is_validation_relevant'])) { $data['is_validation_relevant']=0; }
                $st=$pdo->prepare('SELECT id FROM offer_block_groups WHERE code=:code LIMIT 1'); $st->execute([':code'=>'booking_contact']); $gid=(int)$st->fetchColumn();
                if ($gid) {
                    $sets=[]; $params=[':id'=>$gid]; foreach($data as $k=>$v){ if($k!=='code' && isset($cols[$k])){ $sets[]='`'.$k.'`=:'.$k; $params[':'.$k]=$v; } }
                    if($sets){ $pdo->prepare('UPDATE offer_block_groups SET '.implode(',', $sets).' WHERE id=:id')->execute($params); }
                } else {
                    $keys=array_values(array_intersect(array_keys($data), array_keys($cols))); if($keys){ $params=[]; foreach($keys as $k){$params[':'.$k]=$data[$k];} $pdo->prepare('INSERT INTO offer_block_groups (`'.implode('`,`',$keys).'`) VALUES (:'.implode(',:',$keys).')')->execute($params); }
                }
            }
            $defaultData = json_encode([
                'editor'=>'contact_placeholder','is_locked'=>true,'placeholder_source'=>'booking_contact','loaded_from_block'=>true,
                'booking_headline'=>'Auftragsabwicklung',
                'booking_intro_text'=>'Für Abrufe, Transportaufträge und Sendungsanmeldungen verwenden Sie bitte ausschließlich folgende Kontaktdaten.',
                'booking_footer_text'=>'Diese Angaben dienen der eindeutigen und schnellen Zuordnung Ihrer Aufträge.'
            ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            $config = json_encode(['editor'=>'contact_placeholder','locked'=>true,'source'=>'booking_contact','placeholder_source'=>'booking_contact','texts_from_block'=>true,'qr_prepared'=>true], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            $data = ['category_id'=>$categoryId,'code'=>'wenzel.booking_contact_placeholder','name'=>'Auftragskontakt','description'=>'Gesperrter Platzhalter-Baustein. Die Ausgabe kommt aus den allgemeinen Buchungskontakten je Bereich. Texte sind im Baustein wartbar.','block_type'=>'contact','group_code'=>'booking_contact','default_display_number'=>'','default_title'=>'Auftragskontakt','default_content'=>'','default_data_json'=>$defaultData,'config_json'=>$config,'is_required'=>0,'is_repeatable'=>0,'sort_order'=>263,'is_active'=>1,'created_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s')];
            $cols = \App\Core\DatabaseSchema::cachedColumns($pdo, 'offer_blocks');
            $st=$pdo->prepare('SELECT id FROM offer_blocks WHERE code=:code LIMIT 1'); $st->execute([':code'=>'wenzel.booking_contact_placeholder']); $bid=(int)$st->fetchColumn();
            if ($bid) {
                $sets=[]; $params=[':id'=>$bid]; foreach($data as $k=>$v){ if($k!=='code' && isset($cols[$k])){ $sets[]='`'.$k.'`=:'.$k; $params[':'.$k]=$v; } }
                if($sets){ $pdo->prepare('UPDATE offer_blocks SET '.implode(',', $sets).' WHERE id=:id')->execute($params); }
            } else {
                $keys=array_values(array_intersect(array_keys($data), array_keys($cols))); if($keys){ $params=[]; foreach($keys as $k){$params[':'.$k]=$data[$k];} $pdo->prepare('INSERT INTO offer_blocks (`'.implode('`,`',$keys).'`) VALUES (:'.implode(',:',$keys).')')->execute($params); }
            }
        } catch (Throwable $e) { if ($strict) { throw $e; } }
    }
}
