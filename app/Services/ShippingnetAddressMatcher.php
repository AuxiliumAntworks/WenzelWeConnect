<?php
declare(strict_types=1);
namespace App\Services;

use RuntimeException;

/** Calculation only: no database writes, numbering reservations, notifications or filesystem changes. */
final class ShippingnetAddressMatcher
{
    public const SALES_VOLUME_COLUMN = 'HasSalesVolumeSince2022';

    public static function calculate(array $records, array $snapshot, array $config, array $decisions = [], ?callable $progress = null): array
    {
        $customers = array_column($snapshot['customers'], null, 'id');
        $addresses = array_column($snapshot['addresses'], null, 'id');
        $identities=new ShippingnetAddressIdentityMatcher($snapshot);
        $mappings = []; $legacy = []; $counts = []; $seen = []; $unknownNumber = false;
        foreach ($snapshot['mappings'] as $mapping) $mappings['#'.$mapping['source_customer_number']][] = $mapping;
        // Shipping.net numbers already linked per WeConnect address (several numbers of one company may share an address).
        $targetNumbers=[];
        foreach ($snapshot['mappings'] as $mapping) if ((string)$mapping['source_customer_number']!=='') $targetNumbers[$mapping['customer_id'].':'.($mapping['customer_address_id'] ?: 'main')][(string)$mapping['source_customer_number']]=true;
        foreach ($snapshot['customers'] as $customer) if ((string)($customer['external_customer_id'] ?? '')!=='') $targetNumbers[$customer['id'].':main'][(string)$customer['external_customer_id']]=true;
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
        $processed=0;
        $append=static function(array $row)use(&$rows,&$categoryCounts,&$processed,$total,$progress):void {
            $rows[]=$row;$categoryCounts[$row['status']]=($categoryCounts[$row['status']] ?? 0)+1;$processed++;
            $progress && $progress(['phase'=>'matching','processed'=>$processed,'total'=>$total,'counts'=>$categoryCounts]);
        };
        // Skipped rows are counted for progress only; they do not appear in the report.
        $skip=static function()use(&$categoryCounts,&$processed,$total,$progress):void {
            $processed++;
            $progress && $progress(['phase'=>'matching','processed'=>$processed,'total'=>$total,'counts'=>$categoryCounts]);
        };
        foreach ($records as $record) {
            $data = $record['data']; $number = $data['BusinessPartnerNumber'] ?? ($record['key_hint'] ?? '');
            $row = $record + ['number'=>$number, 'status'=>'manual', 'message'=>'Manuelle Zuordnung erforderlich; neuer Kunde vorgeschlagen.', 'suggestions'=>[], 'customer_id'=>null, 'customer_address_id'=>null, 'mapping_id'=>null, 'action'=>'', 'is_customer_flag'=>null];
            if ($record['error'] !== '') { $row['status']='error'; $row['message']=$record['error']; $append($row); continue; }
            $duplicate = ($counts['#'.$number] ?? 0) > 1;
            $exact = $mappings['#'.$number] ?? [];
            $old = $legacy['#'.$number] ?? [];
            // Sales-volume filter (user decision 20.11.2026): unlinked numbers without sales since 2022 are skipped
            // before format validation and not reported at all; already linked numbers keep being synchronized.
            if (!$duplicate && !empty($config['sales_volume_only']) && array_key_exists(self::SALES_VOLUME_COLUMN, $data) && !$exact && !$old) {
                $sales = strtolower(trim((string)$data[self::SALES_VOLUME_COLUMN]));
                if (!in_array($sales, ['true','false'], true)) { $row['status']='error'; $row['message']=self::SALES_VOLUME_COLUMN.' muss true oder false sein.'; $append($row); continue; }
                if ($sales === 'false') { $skip(); continue; }
            }
            $error = self::validate($data);
            if ($duplicate) $error = 'BusinessPartnerNumber mehrfach in der Datei: alle betroffenen Zeilen bleiben ungeändert.';
            if ($error !== '') { $row['status']='error'; $row['message']=$error; $append($row); continue; }
            $row['is_customer_flag'] = $data['IsCustomer'] === 'true' ? 1 : 0;
            if (self::excluded($data, $config)) { $row['status']='excluded'; $row['message']='Interner Datensatz: Ausschlusspräfix.'; $append($row); continue; }
            if (count($exact) > 1 || (!$exact && count($old) > 1)) {
                $row['status']='error'; $row['message']='Mehrdeutige bestehende Kundennummer-Zuordnung. Stammdaten korrigieren.';
            } elseif ($exact || $old) {
                if (!empty($decisions[$record['line']]['action'])) throw new RuntimeException('Kundennummer in Zeile '.$record['line'].' ist inzwischen exakt zugeordnet. Bitte erneut prüfen.');
                $match = $exact[0] ?? ['customer_id'=>$old[0]['id'], 'customer_address_id'=>null, 'id'=>null];
                $row['customer_id']=(int)$match['customer_id']; $row['customer_address_id']=$match['customer_address_id']; $row['mapping_id']=$match['id'];
                if (!isset($customers[$row['customer_id']]) || ($row['customer_address_id'] && (!isset($addresses[$row['customer_address_id']]) || (int)$addresses[$row['customer_address_id']]['customer_id'] !== $row['customer_id']))) {
                    $row['status']='error'; $row['message']='Zugeordnetes Unternehmen oder Adresse fehlt.';
                } elseif (($snUid=ShippingnetAddressIdentityMatcher::uid((string)($data['_uid'] ?? '')))!=='' && ($wcUid=ShippingnetAddressIdentityMatcher::uid((string)($customers[$row['customer_id']]['uid_number'] ?? '')))!=='' && $snUid!==$wcUid) {
                    // Different UID means a different company (user decision 20.11.2026): report, change nothing.
                    $row['status']='error'; $row['message']='UID weicht ab (Shipping.net '.$snUid.', WeConnect '.$wcUid.'): andere Firma. Bestehende Zuordnung prüfen; keine Aktualisierung.';
                } else {
                    $row['status']='matched'; $row['action']='sync'; $row['message']='Automatisch über exakte BusinessPartnerNumber zugeordnet.';
                    $snUid=ShippingnetAddressIdentityMatcher::uid((string)($data['_uid'] ?? ''));
                    $wcUid=ShippingnetAddressIdentityMatcher::uid((string)($customers[$row['customer_id']]['uid_number'] ?? ''));
                    if ($snUid!=='' && $snUid===$wcUid && count($targetNumbers[$row['customer_id'].':'.($row['customer_address_id'] ?: 'main')] ?? [])>1) {
                        // User decision 20.11.2026: several numbers of the same company on one address are only linked.
                        $row['link_only']=true; $row['message'].=' '.'Weitere Shipping.net-Kundennummer derselben Firma (gleiche UID) an dieser Adresse: nur Verknüpfung, keine Datenübernahme.';
                    } elseif (!$row['customer_address_id']) {
                        $source=ShippingnetAddressComparisonService::source($data);$current=$customers[$row['customer_id']];
                        if (trim((string)($current['legal_name'] ?? ''))!=='') $current['name']=$current['legal_name'];
                        foreach (['name','street','zip','city','country_code','uid_number'] as $field) {
                            if (!empty($current[$field]) && $source[$field]!=='' && ShippingnetAddressComparisonService::differs($source[$field],(string)$current[$field],$field)) {
                                $row['status']='manual';$row['action']='';$row['message']='Shipping.net weicht von der bestehenden Hauptadresse ab. VIES-Hauptadresse und Niederlassung bewusst prüfen.';break;
                            }
                        }
                        if ($row['status']==='manual' && $snUid!=='' && $snUid===$wcUid) {
                            $moved=self::branchForMainMismatch($data,$customers[$row['customer_id']],$identities);
                            if ($moved['reason']!=='') $row['message'].=' '.$moved['reason'];
                            elseif ($moved['action']!=='') {
                                $row['status']='matched';$row['action']=$moved['action'];$row['customer_address_id']=$moved['address_id'];$row['link_only']=true;
                                $row['message']=$moved['message'];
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
                    $row['status']='matched';
                    if (!empty($match['shared'])) $row['link_only']=true;
                    if ($identity['new_branch']) {
                        $row['action']='auto_branch';
                        $row['message']='Automatisch über gleiche UID zugeordnet. Adresse ist neu: wird im echten Lauf als Niederlassung angelegt und mit der Shipping.net-Kundennummer verknüpft.';
                    } else {
                        $row['action']='auto_assign';
                        $row['message']='Automatisch über gleiche UID und Adresse zugeordnet. Shipping.net-Kundennummer wird im echten Lauf ergänzt.'.(!empty($row['link_only']) ? ' '.'Weitere Shipping.net-Kundennummer derselben Firma (gleiche UID) an dieser Adresse: nur Verknüpfung, keine Datenübernahme.' : '');
                    }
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
        foreach ($rows as $index=>$row) {
            if (in_array($row['action'],['sync','auto_assign','assign','move_branch'],true)) $targets[$row['customer_id'].':'.($row['customer_address_id'] ?? 'main')][]=$index;
            // Several new branches with the same address at one company would create duplicates.
            elseif (in_array($row['action'],['auto_branch','move_new_branch'],true)) $targets[$row['customer_id'].':new:'.ShippingnetAddressIdentityMatcher::addressKey(['street'=>$row['data']['AddressLine1'] ?? '','zip'=>$row['data']['AddressPostalCode'] ?? '','country_code'=>$row['data']['AddressCountryID'] ?? ''])][]=$index;
        }
        foreach ($targets as $targetKey=>$indices) {
            $automatic=array_filter($indices,static fn($index)=>in_array($rows[$index]['action'],['sync','auto_assign','auto_branch','move_branch','move_new_branch'],true));
            if (count($indices)<2 || !$automatic) continue;
            // Same company (every row carries the target company's UID): link all numbers, change no data.
            $first=$rows[$indices[0]];$companyUid=ShippingnetAddressIdentityMatcher::uid((string)($customers[$first['customer_id']]['uid_number'] ?? ''));
            $sameCompany=$companyUid!=='' && !array_filter($indices,static fn($index)=>ShippingnetAddressIdentityMatcher::uid((string)($rows[$index]['data']['_uid'] ?? ''))!==$companyUid);
            if ($sameCompany && in_array($first['action'],['auto_branch','move_new_branch'],true)) {
                // Same new address, same company: one branch for all numbers (user decision 21.11.2026).
                foreach ($indices as $position=>$index) {
                    $rows[$index]['branch_key']=(string)$targetKey;
                    if ($position>0) $rows[$index]['message'].=' Gemeinsame Niederlassung mit weiteren Shipping.net-Kundennummern derselben Firma.';
                }
                continue;
            }
            if ($sameCompany) {
                foreach ($indices as $index) if (empty($rows[$index]['link_only'])) { $rows[$index]['link_only']=true; $rows[$index]['message'].=' '.'Weitere Shipping.net-Kundennummer derselben Firma (gleiche UID) an dieser Adresse: nur Verknüpfung, keine Datenübernahme.'; }
                continue;
            }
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

    /**
     * Number linked to the main address, Shipping.net address (street/PLZ/country) differs (user decision 21.11.2026):
     * the Shipping.net address is a branch, the main address stays unchanged. The number moves to the branch chosen by
     * pickBranch() or to a new branch; only linked, no data taken over.
     */
    private static function branchForMainMismatch(array $data, array $customer, ShippingnetAddressIdentityMatcher $identities): array
    {
        $none=['action'=>'','address_id'=>null,'message'=>'','reason'=>''];
        $sn=ShippingnetAddressIdentityMatcher::addressKey(['street'=>$data['AddressLine1'] ?? '','zip'=>$data['AddressPostalCode'] ?? '','country_code'=>$data['AddressCountryID'] ?? '']);
        $mainKey=ShippingnetAddressIdentityMatcher::addressKey($customer);
        if ($sn===null || $mainKey===null || $sn===$mainKey) return $none;
        $picked=$identities->pickBranch($identities->branchesAt((int)$customer['id'],$sn));
        if (!$picked['new']) return ['action'=>'move_branch','address_id'=>$picked['address_id'],'reason'=>'',
            'message'=>'Shipping.net-Adresse weicht von der Hauptadresse ab und ist eine Niederlassung. Shipping.net-Kundennummer wird von der Hauptadresse an diese Niederlassung umgehängt (nur Verknüpfung).'];
        return ['action'=>'move_new_branch','address_id'=>null,'reason'=>'',
            'message'=>'Shipping.net-Adresse weicht von der Hauptadresse ab: wird als neue Niederlassung angelegt und die Shipping.net-Kundennummer dorthin umgehängt.'];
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
        $uid=ShippingnetAddressIdentityMatcher::uid((string)($data['_uid'] ?? ''));
        foreach ($customers as $customer) {
            // Different UID means a different company: name similarity only helps where one side has no UID.
            $customerUid=ShippingnetAddressIdentityMatcher::uid((string)($customer['uid_number'] ?? ''));
            if ($uid!=='' && $customerUid!=='' && $uid!==$customerUid) continue;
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
