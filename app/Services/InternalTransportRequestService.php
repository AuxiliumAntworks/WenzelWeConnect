<?php
declare(strict_types=1);
namespace App\Services;

use InvalidArgumentException;
use PDO;

final class InternalTransportRequestService
{
    public function recipients(PDO $pdo): array
    {
        $context=\App\Tenancy\TenantCustomerRelation::context($pdo);
        $rows = $pdo->query('SELECT id,name,email FROM wenzel_contacts wc WHERE is_active=1'.\App\Tenancy\TenantContactScope::optionPredicate($pdo,$context['tenant']??null).' ORDER BY name,id')->fetchAll(PDO::FETCH_ASSOC);
        $users = $pdo->query('SELECT * FROM users ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $result = [];
        foreach ($rows as $row) {
            if (!filter_var($row['email'], FILTER_VALIDATE_EMAIL)) { continue; }
            $linked = array_values(array_filter($users, static fn(array $user): bool => (int)($user['wenzel_contact_id'] ?? 0) === (int)$row['id']));
            // An explicit link takes precedence, including an inactive linked account.
            $matches = $linked ?: array_values(array_filter($users, static fn(array $user): bool => empty($user['wenzel_contact_id']) && strcasecmp(trim((string)($user['email'] ?? '')), trim($row['email'])) === 0));
            $matches = array_values(array_filter($matches, [UserNotificationPreferenceService::class,'active']));
            if (count($matches) !== 1) { continue; }
            $row['user_id'] = (int)$matches[0]['id'];
            $result[] = $row;
        }
        return $result;
    }

    public function customer(PDO $pdo, int $id): ?array
    {
        $context = \App\Tenancy\TenantCustomerRelation::context($pdo);
        if ($context !== null) {
            $relation = (new \App\Tenancy\TenantCustomerRelation($pdo))->row($context['tenant'], $id);
            if ($relation === null || in_array($relation['status'] ?? 'active', ['blocked','archived'], true)) return null;
        }
        $stmt = $pdo->prepare('SELECT * FROM customers WHERE id=:id');
        $stmt->execute([':id'=>$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row || ($context === null && ($row['status'] ?? '') === 'archived')) { return null; }
        $result = [];
        foreach (['id','name','main_customer_number','email','phone','street','zip','city','country_code','uid_number'] as $key) { $result[$key] = $row[$key] ?? ''; }
        $stmt = $pdo->prepare('SELECT * FROM customer_contacts WHERE customer_id=:id ORDER BY id');
        $stmt->execute([':id'=>$id]);
        $result['contacts'] = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $contact) {
            if (($contact['status'] ?? '') === 'archived') { continue; }
            $result['contacts'][] = ['id'=>(int)$contact['id'], 'name'=>trim(($contact['first_name'] ?? '').' '.($contact['last_name'] ?? '')) ?: (string)($contact['name'] ?? ''), 'email'=>(string)($contact['email'] ?? ''), 'phone'=>(string)(($contact['phone'] ?? '') ?: ($contact['mobile'] ?? ''))];
        }
        return $result;
    }

    public function packages(PDO $pdo): array
    {
        return LoadUnitOptionOrder::sortMap(LoadEquipmentCatalogService::labels($pdo) + ['carton'=>'Karton', 'crate'=>'Kiste', 'bundle'=>'Bund', 'custom'=>'Sonderformat']);
    }

    /** Does not write or send anything. All posted identity fields are checked against master data. */
    public function validate(PDO $pdo, array $input): array
    {
        $errors = [];
        $text = static function(string $key, int $max = 255) use ($input, &$errors): string {
            $v = $input[$key] ?? '';
            if (!is_scalar($v)) { $errors[] = 'Ungültige Eingabe: '.$key; return ''; }
            $v = trim((string)$v);
            if (mb_strlen($v) > $max) { $errors[] = 'Eingabe zu lang: '.$key.' (max. '.$max.' Zeichen).'; }
            return $v;
        };
        $customerId = filter_var($text('customer_id'), FILTER_VALIDATE_INT) ?: 0;
        $customer = $this->customer($pdo, $customerId);
        if (!$customer) { $errors[] = 'Bitte einen vorhandenen Kunden auswählen.'; }
        $recipient = null;
        foreach ($this->recipients($pdo) as $row) { if ((string)$row['id'] === $text('recipient_id')) { $recipient = $row; break; } }
        if (!$recipient) { $errors[] = 'Bitte einen aktiven Wenzel-Ansprechpartner mit gültiger E-Mail und eindeutig zugeordnetem aktivem Benutzerkonto auswählen.'; }
        $contactId = filter_var($text('customer_contact_id'), FILTER_VALIDATE_INT) ?: 0;
        $contact = null;
        foreach ($customer['contacts'] ?? [] as $row) { if ((int)$row['id'] === $contactId) { $contact = $row; break; } }
        if ($contactId && !$contact) { $errors[] = 'Der Ansprechpartner gehört nicht zum ausgewählten Kunden.'; }
        $mode = $text('service_type', 80);
        if (!isset(InternalTransportRequestFields::MODES[$mode])) { $errors[] = 'Bitte eine gültige Transportart auswählen.'; }
        $data = ['request_kind'=>'request', 'request_origin'=>'internal', 'customer_id'=>$customerId, 'customer_contact_id'=>$contactId ?: null,
            'company_name'=>$customer['name'] ?? '', 'contact_name'=>$contact['name'] ?? $text('contact_name'),
            'email'=>$text('email'), 'phone'=>$text('phone', 120), 'service_type'=>$mode,
            'privacy_accepted'=>0, 'phone_contact_requested'=>0, 'delivery_date_mode'=>'specific',
            'internal_recipient'=>$recipient, 'transport_details'=>[], 'selected_services'=>[]];
        foreach (['street','zip','city','country_code','uid_number'] as $key) { $data[$key] = $customer[$key] ?? ''; }
        if ($data['email'] !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) { $errors[] = 'Bitte eine gültige Kontakt-E-Mail eingeben.'; }
        $validDate = static function(string $value, string $label) use (&$errors): void {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            if ($value !== '' && (!$date || $date->format('Y-m-d') !== $value)) { $errors[] = $label.': Bitte ein gültiges Datum angeben.'; }
        };
        foreach (['pickup'=>'Abholung','delivery'=>'Zustellung'] as $prefix=>$label) {
            foreach (['company'=>255,'street'=>255,'zip'=>30,'city'=>120,'country'=>5,'equipment'=>80,'time_window'=>120] as $field=>$limit) { $data[$prefix.'_'.$field] = $text($prefix.'_'.$field, $limit); }
            $country = strtoupper($data[$prefix.'_country']);
            $data[$prefix.'_country'] = $country;
            if (($country !== '' && !isset(CountryCatalogService::options($pdo, true)[$country])) || ($mode !== 'warehouse' && $country === '')) { $errors[] = $label.': Bitte ein gültiges Land auswählen.'; }
            if (in_array($mode, ['general_cargo','ltl','ftl','other'], true) && $data[$prefix.'_city'] === '') { $errors[] = $label.': Ort ist erforderlich.'; }
            if ($data[$prefix.'_equipment'] !== '' && !isset(PublicRequestFormatter::equipmentOptions()[$data[$prefix.'_equipment']])) { $errors[] = $label.': Ungültige Ausstattung.'; }
            $date = $text($prefix.'_date', 10); $validDate($date, $label); $data[$prefix.'_date'] = $date ?: null;
        }
        if ($data['pickup_date'] && $data['delivery_date'] && $data['delivery_date'] < $data['pickup_date']) { $errors[] = 'Die Zustellung darf nicht vor der Abholung liegen.'; }
        foreach (['delivery_phone'=>120,'goods_description'=>4000,'frequency'=>80,'target_price'=>120,'current_forwarder'=>255,'notes'=>10000] as $key=>$max) { $data[$key] = $text($key, $max); }
        $data['delivery_customer_type'] = $text('delivery_customer_type') ?: 'company';
        if (!in_array($data['delivery_customer_type'], ['company','private'], true)) { $errors[] = 'Ungültige Empfängerart.'; }
        if ($data['delivery_customer_type'] === 'private' && $data['delivery_phone'] === '') { $errors[] = 'Für private Warenempfänger ist eine Telefonnummer erforderlich.'; }
        $data['delivery_aviso_type'] = $text('delivery_aviso_type') ?: 'none';
        if (!in_array($data['delivery_aviso_type'], ['none','driver','depot'], true)) { $errors[] = 'Ungültiges Aviso.'; }
        $data['delivery_aviso_requested'] = $data['delivery_aviso_type'] !== 'none' ? 1 : 0;
        $value = str_replace(',', '.', $text('goods_value', 20));
        if ($value !== '' && (!is_numeric($value) || (float)$value < 0 || (float)$value > 9999999999)) { $errors[] = 'Ungültiger Warenwert.'; }
        $data['goods_value'] = $value !== '' ? (float)$value : null;
        foreach (InternalTransportRequestFields::sections() as [$title, $modes, $fields]) {
            if (!in_array($mode, $modes, true)) { continue; }
            foreach ($fields as $key=>[$label, $type]) {
                $v = $text($key, $type === 'textarea' ? 4000 : 255);
                if (!empty($fields[$key][3]) && $v === '') { $errors[] = $label.' ist erforderlich.'; }
                if ($type === 'select' && $v !== '' && !isset($fields[$key][2][$v])) { $errors[] = $label.': Ungültige Auswahl.'; }
                if ($type === 'number' && $v !== '' && (!is_numeric(str_replace(',', '.', $v)) || (float)str_replace(',', '.', $v) <= 0 || (float)str_replace(',', '.', $v) > 10000000)) { $errors[] = $label.': Bitte eine positive Zahl eingeben.'; }
                if (in_array($key, ['vehicle_count','container_count','unit_count','storage_places'], true) && $v !== '' && !ctype_digit($v)) { $errors[] = $label.': Bitte eine ganze Anzahl eingeben.'; }
                if ($type === 'date') { $validDate($v, $label); }
                if ($v !== '') { $data['transport_details'][$key] = ['label'=>$label, 'value'=>$type === 'select' ? ($fields[$key][2][$v] ?? $v) : $v]; }
            }
        }
        if ($mode === 'sea' && $text('sea_load') === 'fcl' && ($text('container_type') === '' || $text('container_count') === '')) { $errors[] = 'Bei FCL bitte Containertyp und Anzahl erfassen.'; }
        if ($mode === 'warehouse' && $text('storage_from') && $text('storage_until') && $text('storage_until') < $text('storage_from')) { $errors[] = 'Das Lagerende darf nicht vor dem Beginn liegen.'; }
        if ($mode === 'ftl') {
            if ($data['goods_description'] === '') { $errors[] = 'Bei Komplettladung bitte den Inhalt / die Ware beschreiben.'; }
            // Legacy NOT NULL columns remain empty totals; no fabricated cargo positions.
            $data += ['load_items'=>[], 'package_count'=>0, 'package_type'=>'', 'weight_kg'=>0,
                'stackable'=>'unknown', 'dangerous_goods'=>0, 'length_cm'=>null, 'width_cm'=>null,
                'height_cm'=>null, 'loading_meter'=>null, 'volume_m3'=>null];
        } else {
            $items = $input['load_items'] ?? [];
            if (!is_array($items) || count($items) < 1 || count($items) > 50) { $errors[] = 'Bitte 1 bis 50 Ladungspositionen erfassen.'; $items = []; }
            $items = array_values($items);
            foreach ($items as $i=>$item) {
                if (!is_array($item)) { $errors[] = 'Ungültige Ladungsposition.'; continue; }
                foreach ($item as $v) { if (!is_scalar($v) || mb_strlen((string)$v) > 4000) { $errors[] = 'Ungültige Eingabe in Ladungsposition.'; } }
                foreach (['package_type'=>80,'custom_label'=>255,'un_number'=>40] as $key=>$limit) { if (isset($item[$key]) && is_scalar($item[$key]) && mb_strlen((string)$item[$key]) > $limit) { $errors[] = 'Ladungsposition '.($i+1).': Eingabe zu lang.'; } }
                foreach (['quantity','length_cm','width_cm','height_cm','weight_per_colli_kg','loading_meter'] as $key) {
                    $v = $item[$key] ?? '';
                    if (!is_scalar($v)) { continue; }
                    $v = str_replace(',', '.', trim((string)$v));
                    if ($v !== '' && (!is_numeric($v) || !is_finite((float)$v) || (float)$v <= 0 || (float)$v > 1000000 || ($key === 'quantity' && !ctype_digit($v)))) { $errors[] = 'Ladungsposition '.($i+1).': Ungültige Menge, Maße oder Gewicht.'; }
                }
                if (!empty($item['dangerous_goods']) && (!is_string($item['un_number'] ?? null) || !preg_match('/^(?:UN\s*)?\d{4}$/i', trim($item['un_number'])))) { $errors[] = 'Ladungsposition '.($i+1).': Bei Gefahrgut bitte die vierstellige UN-Nummer angeben.'; }
            }
            if (!$errors) {
                $normalized = PublicRequestLoadItemService::normalize(['load_items'=>$items], array_keys($this->packages($pdo)), true, null);
                $errors = $normalized['errors'];
                if (!$errors) { PublicRequestLoadItemService::applyLegacyTotals($data, $normalized['items']); }
                if (!$errors && ($data['weight_kg'] > 9999999999 || ($data['volume_m3'] ?? 0) > 999999999 || ($data['loading_meter'] ?? 0) > 999999999)) { $errors[] = 'Die Ladung überschreitet die zulässige Gesamtmenge.'; }
            }
        }
        $extra = [];
        if ($recipient) { $extra[] = 'Interner Empfänger: '.$recipient['name'].' <'.$recipient['email'].'>'; }
        $extra[] = 'Transportart: '.(InternalTransportRequestFields::MODES[$mode] ?? $mode);
        foreach ($data['transport_details'] as $field) { $extra[] = $field['label'].': '.$field['value']; }
        $data['notes'] = trim($data['notes']."\n\n".implode("\n", $extra));
        return ['data'=>$data, 'errors'=>array_values(array_unique($errors))];
    }

    public function create(PDO $pdo, array $input, int $actor): array
    {
        $result = $this->validate($pdo, $input);
        if ($result['errors']) { throw new InvalidArgumentException(implode("\n", $result['errors'])); }
        $data = $result['data'];
        $owner = (int)$data['internal_recipient']['user_id'];
        $created = PublicRequestRepository::create($pdo, $data, 'request', 'Anfrage', (int)$data['customer_id'], (int)$data['customer_contact_id'], null, $actor, $owner);
        $base = rtrim((string)SettingsReader::offer($pdo, 'app_base_url', ''), '/');
        $body = '<h2>Interne Transportanfrage</h2><p>'.e($created['token']).'</p><pre>'.e(PublicRequestFormatter::summary($data)).'</pre>';
        if ($data['load_items']) { $body .= '<h3>Ladungspositionen</h3><pre>'.e(PublicRequestFormatter::loadItemsText($data['load_items'])).'</pre>'; }
        if ($base !== '') { $body .= '<p><a href="'.e($base.'/system/leads/show?id='.$created['lead_id']).'">Anfrage bearbeiten</a></p>'; }
        // This is an explicit internal send, not a public customer acknowledgement.
        try { $sent = PublicRequestMailService::sendNotification($pdo, $created['lead_id'], 'internal_request', $data['internal_recipient']['email'], 'Interne Anfrage '.$created['token'].' – '.$data['company_name'], $body); }
        catch (\Throwable $error) { error_log('Internal request mail failed for lead '.$created['lead_id'].': '.$error->getMessage()); $sent = false; }
        return $created + ['mail_sent'=>$sent];
    }
}
