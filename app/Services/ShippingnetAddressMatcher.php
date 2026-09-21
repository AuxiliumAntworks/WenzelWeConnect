<?php
declare(strict_types=1);
namespace App\Services;

use RuntimeException;

/** Calculation only: no database writes, numbering reservations, notifications or filesystem changes. */
final class ShippingnetAddressMatcher
{
    public static function calculate(array $records, array $snapshot, array $config, array $decisions = [], ?callable $progress = null): array
    {
        $customers = array_column($snapshot['customers'], null, 'id');
        $addresses = array_column($snapshot['addresses'], null, 'id');
        $identities=new ShippingnetAddressIdentityMatcher($snapshot);
        $mappings = []; $legacy = []; $counts = []; $seen = []; $unknownNumber = false;
        foreach ($snapshot['mappings'] as $mapping) $mappings['#'.$mapping['source_customer_number']][] = $mapping;
        foreach ($customers as $customer) {
            if ((string)($customer['external_customer_id'] ?? '') !== '') $legacy['#'.$customer['external_customer_id']][] = $customer;
        }
        foreach ($records as $record) {
            $number = $record['data']['BusinessPartnerNumber'] ?? ($record['key_hint'] ?? '');
            if ($number !== '') { $counts['#'.$number] = ($counts['#'.$number] ?? 0) + 1; $seen['#'.$number] = true; }
            else $unknownNumber = true;
        }
        $rows = []; $categoryCounts=[]; $total=count($records);
        $progress && $progress(['phase'=>'matching','processed'=>0,'total'=>$total,'counts'=>[]]);
        $append=static function(array $row)use(&$rows,&$categoryCounts,$total,$progress):void {
            $rows[]=$row;$categoryCounts[$row['status']]=($categoryCounts[$row['status']] ?? 0)+1;
            $progress && $progress(['phase'=>'matching','processed'=>count($rows),'total'=>$total,'counts'=>$categoryCounts]);
        };
        foreach ($records as $record) {
            $data = $record['data']; $number = $data['BusinessPartnerNumber'] ?? ($record['key_hint'] ?? '');
            $row = $record + ['number'=>$number, 'status'=>'manual', 'message'=>'Manuelle Zuordnung erforderlich; neuer Kunde vorgeschlagen.', 'suggestions'=>[], 'customer_id'=>null, 'customer_address_id'=>null, 'mapping_id'=>null, 'action'=>'', 'is_customer_flag'=>null];
            if ($record['error'] !== '') { $row['status']='error'; $row['message']=$record['error']; $append($row); continue; }
            $error = self::validate($data);
            if (($counts['#'.$number] ?? 0) > 1) $error = 'BusinessPartnerNumber mehrfach in der Datei: alle betroffenen Zeilen bleiben ungeändert.';
            if ($error !== '') { $row['status']='error'; $row['message']=$error; $append($row); continue; }
            $row['is_customer_flag'] = $data['IsCustomer'] === 'true' ? 1 : 0;
            if (self::excluded($data, $config)) { $row['status']='excluded'; $row['message']='Interner Datensatz: Ausschlusspräfix.'; $append($row); continue; }
            $exact = $mappings['#'.$number] ?? [];
            $old = $legacy['#'.$number] ?? [];
            if (count($exact) > 1 || (!$exact && count($old) > 1)) {
                $row['status']='error'; $row['message']='Mehrdeutige bestehende Kundennummer-Zuordnung. Stammdaten korrigieren.';
            } elseif ($exact || $old) {
                if (!empty($decisions[$record['line']]['action'])) throw new RuntimeException('Kundennummer in Zeile '.$record['line'].' ist inzwischen exakt zugeordnet. Bitte erneut prüfen.');
                $match = $exact[0] ?? ['customer_id'=>$old[0]['id'], 'customer_address_id'=>null, 'id'=>null];
                $row['customer_id']=(int)$match['customer_id']; $row['customer_address_id']=$match['customer_address_id']; $row['mapping_id']=$match['id'];
                if (!isset($customers[$row['customer_id']]) || ($row['customer_address_id'] && (!isset($addresses[$row['customer_address_id']]) || (int)$addresses[$row['customer_address_id']]['customer_id'] !== $row['customer_id']))) {
                    $row['status']='error'; $row['message']='Zugeordnetes Unternehmen oder Adresse fehlt.';
                } else {
                    $row['status']='matched'; $row['action']='sync'; $row['message']='Automatisch über exakte BusinessPartnerNumber zugeordnet.';
                    if (!$row['customer_address_id']) {
                        $source=ShippingnetAddressComparisonService::source($data);$current=$customers[$row['customer_id']];
                        if (trim((string)($current['legal_name'] ?? ''))!=='') $current['name']=$current['legal_name'];
                        foreach (['name','street','zip','city','country_code','uid_number'] as $field) {
                            if (!empty($current[$field]) && $source[$field]!=='' && ShippingnetAddressComparisonService::differs($source[$field],(string)$current[$field],$field)) {
                                $row['status']='manual';$row['action']='';$row['message']='Shipping.net weicht von der bestehenden Hauptadresse ab. VIES-Hauptadresse und Niederlassung bewusst prüfen.';break;
                            }
                        }
                    }
                }
            } else {
                $identity=$identities->find($data);
                if ($identity['match']) {
                    if (!empty($decisions[$record['line']]['action'])) throw new RuntimeException('Zeile '.$record['line'].' ist über UID, Firmenname und Adresse eindeutig zuordenbar. Vorgemerkte Entscheidung entfernen und erneut prüfen.');
                    $match=$identity['match'];
                    $row['customer_id']=$match['customer_id'];$row['customer_address_id']=$match['customer_address_id'];$row['mapping_id']=$match['id'];
                    $row['status']='matched';$row['action']='auto_assign';
                    $row['message']='Automatisch über identische UID, Firmenname und vollständige Adresse zugeordnet. Shipping.net-Kundennummer wird im echten Lauf ergänzt.';
                    $append($row);continue;
                }
                $row['suggestions']=self::suggestions($data, $snapshot['customers'], $config);
                if ($row['suggestions']) { $row['status']='branch'; $row['message']='Niederlassungsadresse beim bestehenden Kunden vorgeschlagen; Bestätigung erforderlich.'; }
                if ($identity['reason']!=='') {$row['status']='manual';$row['message']=$identity['reason'];}
                $decision = $decisions[$record['line']] ?? [];
                $action = (string)($decision['action'] ?? '');
                if ($action !== '') {
                    if (!in_array($action, ['assign','new_customer','new_branch'], true)) throw new RuntimeException('Ungültige Entscheidung in Zeile '.$record['line']);
                    $customerId = (int)($decision['customer_id'] ?? 0);
                    $addressId = (int)($decision['customer_address_id'] ?? 0);
                    if ($action !== 'new_customer' && !isset($customers[$customerId])) throw new RuntimeException('Bitte ein vorhandenes Unternehmen für Zeile '.$record['line'].' wählen.');
                    if ($action === 'assign' && $addressId && (!isset($addresses[$addressId]) || (int)$addresses[$addressId]['customer_id'] !== $customerId)) throw new RuntimeException('Die gewählte Adresse gehört nicht zum Unternehmen.');
                    $row['action']=$action; $row['customer_id']=$action === 'new_customer' ? null : $customerId;
                    $row['customer_address_id']=$action === 'assign' && $addressId ? $addressId : null;
                    $row['message']='Vorgeprüfte Entscheidung: '.(['assign'=>'zuordnen','new_customer'=>'neuer Kunde','new_branch'=>'neue Niederlassung'][$action]).'. Wird erst im echten Lauf gespeichert.';
                }
            }
            $append($row);
        }
        $progress && $progress(['phase'=>'checking','processed'=>$total,'total'=>$total,'counts'=>$categoryCounts]);
        $missing = [];
        $targets=[];
        foreach ($rows as $index=>$row) if (in_array($row['action'],['sync','auto_assign','assign'],true)) $targets[$row['customer_id'].':'.($row['customer_address_id'] ?? 'main')][]=$index;
        foreach ($targets as $indices) {
            $automatic=array_filter($indices,static fn($index)=>in_array($rows[$index]['action'],['sync','auto_assign'],true));
            if (count($indices)<2 || !$automatic) continue;
            foreach ($indices as $index) {
            $rows[$index]['action']=''; $rows[$index]['status']='error';
            $rows[$index]['message']='Mehrere Shipping.net-Kundennummern zeigen auf dieselbe WeConnect-Adresse. Zuordnungen prüfen; keine Zusammenführung oder überschreibende Mehrfachaktualisierung.';
            }
        }
        // A damaged line with no readable key cannot prove the absence of an address.
        if (!$unknownNumber) foreach ($snapshot['mappings'] as $mapping) {
            if ((string)$mapping['source_customer_number'] === '' || isset($seen['#'.$mapping['source_customer_number']])) continue;
            if (self::excluded(['AddressName1'=>$mapping['source_customer_name'] ?? '', 'InternalName'=>''], $config)) continue;
            $missing[] = $mapping + ['new_missing'=>empty($mapping['shippingnet_missing_since'])];
        }
        $progress && $progress(['phase'=>'checking','processed'=>$total,'total'=>$total,'counts'=>array_count_values(array_column($rows,'status'))]);
        return ['rows'=>$rows, 'missing'=>$missing, 'seen'=>array_keys($seen), 'missing_deferred'=>$unknownNumber];
    }

    private static function validate(array $d): string
    {
        foreach (['ID'=>190,'BusinessPartnerNumber'=>100,'AddressName1'=>255,'AddressLine1'=>255,'AddressPostalCode'=>20,'AddressCity'=>150,'AddressEmail'=>255,'AddressTel1'=>80] as $key=>$length) {
            if (mb_strlen($d[$key]) > $length) return $key.': Wert zu lang.';
        }
        if ($d['ID'] === '' || $d['BusinessPartnerNumber'] === '' || $d['AddressName1'] === '') return 'ID, BusinessPartnerNumber oder Firmenname fehlt.';
        if (($d['_uid'] ?? '') !== '' && !preg_match('/^[A-Z]{2}[A-Z0-9]{2,48}$/D',$d['_uid'])) return 'UID hat kein gültiges Format mit Länderpräfix.';
        if (!preg_match('/^[A-Z]{2}$/D', $d['AddressCountryID'])) return 'AddressCountryID muss ein zweistelliger Ländercode sein.';
        if (!in_array($d['IsCustomer'], ['true','false'], true) || !in_array($d['IsSubCarrier'], ['true','false'], true)) return 'IsCustomer/IsSubCarrier muss true oder false sein.';
        if (mb_strtolower($d['AddressCity']) === 'ort' || $d['AddressPostalCode'] === '0000' || ($d['AddressName1'] === $d['BusinessPartnerNumber'] && ctype_digit($d['AddressName1']))) return 'Platzhalter-/Testadresse: Zeile fehlerhaft.';
        return '';
    }

    private static function excluded(array $data, array $config): bool
    {
        foreach ($config['excluded_prefixes'] as $prefix) foreach (['AddressName1','InternalName'] as $key) {
            if ($prefix !== '' && str_starts_with(mb_strtoupper((string)($data[$key] ?? '')), mb_strtoupper($prefix))) return true;
        }
        return false;
    }

    public static function suggestions(array $data, array $customers, array $config): array
    {
        $suggestions=[];
        foreach ($customers as $customer) {
            $name=self::score(ShippingnetTextNormalizer::key($data['AddressName1'],'name'), ShippingnetTextNormalizer::key(trim((string)($customer['legal_name'] ?? ''))!=='' ? $customer['legal_name'] : $customer['name'],'name'));
            if ($name < $config['name_threshold']) continue;
            $postal=self::score($data['AddressPostalCode'], (string)$customer['zip']);
            $city=self::score($data['AddressCity'], (string)$customer['city']);
            $country=$data['AddressCountryID'] === $customer['country_code'] ? 100 : 0;
            // A branch in another city must still be proposed for an identical company name.
            $score=(int)round($name * .85 + $postal * .05 + $city * .07 + $country * .03);
            if ($score >= $config['score_threshold']) $suggestions[]=['customer_id'=>(int)$customer['id'],'name'=>$customer['name'],'name_score'=>$name,'score'=>$score,'location'=>trim($customer['zip'].' '.$customer['city'].' '.ShippingnetAddressFormatService::countryName((string)$customer['country_code']))];
        }
        usort($suggestions, static fn($a,$b) => $b['score'] <=> $a['score'] ?: $a['customer_id'] <=> $b['customer_id']);
        return array_slice($suggestions,0,5);
    }

    private static function score(string $a, string $b): int
    {
        $normalize=static function(string $s): string {
            $s=strtr(mb_strtoupper(html_entity_decode($s, ENT_QUOTES|ENT_HTML5, 'UTF-8')), ['Ä'=>'AE','Ö'=>'OE','Ü'=>'UE','ẞ'=>'SS','ß'=>'SS','&'=>' UND ']);
            return trim(preg_replace('/[^A-Z0-9]+/', ' ', $s));
        };
        $a=$normalize($a); $b=$normalize($b);
        if ($a === '' || $b === '') return 0;
        similar_text($a, $b, $score);
        return (int)round($score);
    }
}
