<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Auth\Auth;
use PDO;
use RuntimeException;
use Throwable;

final class SpotPriceRequestService
{
    public static function mailTemplateMap(array $request, array $payload, array $user): array {
        $requestId = (int)($request['id'] ?? 0);
        $url = \App\Services\ApplicationUrlService::absoluteAdmin($_SERVER, '/system/offers/price-requests/show?id='.$requestId);
        $rejectUrl = \App\Services\ApplicationUrlService::absoluteAdmin($_SERVER, '/system/offers/price-requests/reject?id='.$requestId);
        $typeLabel = \App\Services\SpotPriceRequestService::typeLabel((string)($request['request_type'] ?? ($payload['type'] ?? 'ltl')));
        $routeLabel = \App\Services\SpotPriceRequestService::routeLabel($payload);
        $customerLabel = trim((string)($request['customer_name'] ?? '')) !== '' ? (string)$request['customer_name'] : 'ohne Kunde';
        $offerLabel = trim((string)($request['offer_number'] ?? '')) !== '' ? trim((string)$request['offer_number'].' '.(string)($request['offer_title'] ?? '')) : 'noch nicht zugeordnet';
        $summary = trim(implode("\n", array_filter([
            'Kunde: '.$customerLabel,
            'Angebot: '.$offerLabel,
            'Art: '.$typeLabel,
            'Gewünschte Preisart: '.SpotPriceResponseService::requestedLabel($payload),
            $routeLabel !== '' ? 'Relation: '.$routeLabel : '',
            \App\Services\SpotPriceRequestService::dateLabel($payload) !== '' ? 'Ladedatum: '.\App\Services\SpotPriceRequestService::dateLabel($payload) : '',
            self::addressScheduleSummary($payload),
        ], static fn($v) => trim((string)$v) !== '')));
        $userName = (string)($user['name'] ?? $user['username'] ?? '');
        $userEmail = (string)($user['email'] ?? '');
        return [
            '{price_request.id}' => (string)$requestId,
            '{price_request.number}' => '#'.$requestId,
            '{price_request.title}' => (string)($request['title'] ?? ''),
            '{price_request.type}' => $typeLabel,
            '{price_request.status}' => \App\Services\SpotPriceRequestService::statusLabel((string)($request['status_code'] ?? 'submitted')),
            '{price_request.route}' => $routeLabel,
            '{price_request.summary}' => $summary,
            '{price_request.url}' => $url,
            '{price_request.reject_url}' => $rejectUrl,
            '{customer.name}' => $customerLabel,
            '{offer.number}' => (string)($request['offer_number'] ?? ''),
            '{offer.title}' => (string)($request['offer_title'] ?? ''),
            '{offer.label}' => $offerLabel,
            '{created_by.name}' => (string)($request['created_by_name'] ?? ''),
            '{user.name}' => $userName,
            ...UserPhoneVariableService::forUser(\App\Core\Database::optionalPdo(), $user),
            '{user.email}' => $userEmail,
        ] + MailCompanyVariableService::values(\App\Core\Database::optionalPdo(), $request);
    }

    public static function dispatcherUsers(PDO $pdo): array {
        \App\Services\SpotPriceRequestSchemaService::schemaEnsure($pdo);
        // Decision W1: in the tenant offer path only members of the tenant with the tenant role "disponent".
        if (\App\Tenancy\LegacyOfferTenantGate::active()) { return \App\Tenancy\TenantPriceRequestAccess::current()->dispatchers(); }
        try {
            if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'roles') || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'user_roles')) { return []; }
            $sql = 'SELECT DISTINCT u.id, u.name, u.email, u.status,'.PersonNameQueryService::columns($pdo,'users','u').'
                    FROM users u
                    JOIN user_roles ur ON ur.user_id=u.id
                    JOIN roles r ON r.id=ur.role_id
                    WHERE (LOWER(r.code) IN ("dispatcher","disponent") OR LOWER(r.name) IN ("disponent","disposition"))
                      AND COALESCE(u.status,"active") IN ("active","invited")
                    ORDER BY u.name, u.email';
            return $pdo->query($sql)->fetchAll() ?: [];
        } catch (Throwable $e) { error_log('dispatcher users load failed: '.$e->getMessage()); return []; }
    }

    public static function filterDispatcherUserIds(PDO $pdo, array $userIds): array {
        $allowed = [];
        foreach (\App\Services\SpotPriceRequestService::dispatcherUsers($pdo) as $user) {
            $id = (int)($user['id'] ?? 0);
            if ($id > 0) { $allowed[$id] = true; }
        }
        $out = [];
        foreach ($userIds as $id) {
            $id = (int)$id;
            if ($id > 0 && isset($allowed[$id])) { $out[$id] = $id; }
        }
        return array_values($out);
    }

    public static function responsibleDispatcherUserId(array $request): int {
        $assigned = [];
        foreach ((array)($request['dispatchers'] ?? []) as $dispatcher) {
            $userId = (int)($dispatcher['user_id'] ?? 0);
            if ($userId > 0) { $assigned[$userId] = true; }
        }
        $respondedBy = (int)($request['responded_by'] ?? 0);
        if ($respondedBy > 0 && (isset($assigned[$respondedBy]) || !$assigned)) { return $respondedBy; }
        return $assigned ? (int)array_key_first($assigned) : max(0, $respondedBy);
    }

    public static function statuses(): array {
        return ['submitted'=>'Neu', 'in_progress'=>'In Bearbeitung', 'answered'=>'Beantwortet', 'rejected'=>'Abgelehnt', 'cancelled'=>'Storniert'];
    }

    public static function statusLabel(string $status): string { $m=\App\Services\SpotPriceRequestService::statuses(); return $m[$status] ?? ucfirst(str_replace('_',' ', $status)); }

    public static function typeNormalize(string $type): string {
        $type = strtolower(trim($type));
        if (in_array($type, ['ltl','ftl','piecegut'], true)) { return $type; }
        if (in_array($type, ['stueckgut','stückgut','sg'], true)) { return 'piecegut'; }
        return 'ltl';
    }

    public static function typeLabel(string $type): string {
        return match (\App\Services\SpotPriceRequestService::typeNormalize($type)) {
            'ftl' => 'Komplettladung',
            'piecegut' => 'Stückgut',
            default => 'Teilladung',
        };
    }

    public static function countryTokens(mixed $value): array {
        if (is_array($value)) { $raw = implode(',', array_map('strval', $value)); }
        else { $raw = (string)$value; }
        $raw = str_replace(["\r", "\n", ';', '|', '/'], ',', $raw);
        $parts = preg_split('/,+/', $raw) ?: [];
        $out = [];
        foreach ($parts as $part) {
            $part = trim((string)$part);
            if ($part === '') { continue; }
            $key = strtoupper($part);
            if (strlen($key) === 2) { $part = $key; }
            $out[$key] = $part;
        }
        return array_values($out);
    }

    public static function countryInputValue(array $payload, string $side): string {
        $multiKey = $side === 'recipient' ? 'recipient_countries' : 'sender_countries';
        $singleKey = $side === 'recipient' ? 'recipient_country' : 'sender_country';
        $tokens = \App\Services\SpotPriceRequestService::countryTokens($payload[$multiKey] ?? ($payload[$singleKey] ?? ''));
        return implode(', ', $tokens);
    }

    public static function countryLabel(array $payload, string $side): string {
        $multiKey = $side === 'recipient' ? 'recipient_countries' : 'sender_countries';
        $singleKey = $side === 'recipient' ? 'recipient_country' : 'sender_country';
        $tokens = \App\Services\SpotPriceRequestService::countryTokens($payload[$multiKey] ?? ($payload[$singleKey] ?? ''));
        $labels = [];
        foreach ($tokens as $token) {
            $token = trim((string)$token);
            if ($token === '') { continue; }
            $labels[] = strlen($token) === 2 ? \App\Services\CountryCatalogService::name(\App\Core\Database::pdo(), $token) : $token;
        }
        return implode(', ', array_values(array_unique($labels)));
    }

    public static function countryCodeList(array $payload, string $side): string {
        $multiKey = $side === 'recipient' ? 'recipient_countries' : 'sender_countries';
        $singleKey = $side === 'recipient' ? 'recipient_country' : 'sender_country';
        $tokens = \App\Services\SpotPriceRequestService::countryTokens($payload[$multiKey] ?? ($payload[$singleKey] ?? ''));
        return implode(', ', $tokens);
    }

    public static function firstCountryCode(mixed $value, string $fallback = 'AT'): string {
        $tokens = \App\Services\SpotPriceRequestService::countryTokens($value);
        $code = strtoupper(trim((string)($tokens[0] ?? '')));
        if ($code === '') { $code = strtoupper(trim($fallback)); }
        return $code !== '' ? $code : 'AT';
    }

    public static function routeLabel(array $payload): string {
        $relations = (array)($payload['relations'] ?? []);
        if ($relations) {
            $labels = [];
            foreach ($relations as $rel) {
                if (!is_array($rel)) { continue; }
                $label = \App\Services\SpotPriceRequestService::relationRouteLabel($rel);
                if ($label !== '') { $labels[] = $label; }
            }
            $labels = array_values(array_unique($labels));
            if (!$labels) { return ''; }
            if (count($labels) === 1) { return $labels[0]; }
            return $labels[0] . ' +' . (count($labels) - 1) . ' weitere';
        }
        $senderCountry = \App\Services\SpotPriceRequestService::countryLabel($payload, 'sender');
        $recipientCountry = \App\Services\SpotPriceRequestService::countryLabel($payload, 'recipient');
        $senderZip = trim((string)($payload['sender_zip'] ?? ''));
        $recipientZip = trim((string)($payload['recipient_zip'] ?? ''));
        $left = trim(($senderCountry !== '' ? $senderCountry . ' ' : '') . $senderZip);
        $right = trim(($recipientCountry !== '' ? $recipientCountry . ' ' : '') . $recipientZip);
        if ($left === '' && $right === '') { return ''; }
        return ($left !== '' ? $left : '—') . ' → ' . ($right !== '' ? $right : '—');
    }

    public static function ltlPositionsFromRelation(array $relation): array {
        $positionsRaw = (array)($relation['positions'] ?? []);
        $labels = \App\Services\LoadEquipmentCatalogService::labels(\App\Core\Database::pdo());
        $positions = [];
        foreach ($positionsRaw as $pos) {
            if (!is_array($pos)) { continue; }
            $qty = trim((string)($pos['quantity'] ?? ''));
            $code = trim((string)($pos['loading_unit_code'] ?? ''));
            $dim = trim((string)($pos['dimensions'] ?? ''));
            $height = trim((string)($pos['height_cm'] ?? ''));
            $weight = trim((string)($pos['weight_kg'] ?? ''));
            $price = trim((string)($pos['price'] ?? ''));
            if ($qty === '' && $code === '' && $dim === '' && $height === '' && $weight === '' && $price === '') { continue; }
            $positions[] = [
                'quantity' => $qty !== '' ? $qty : '1',
                'loading_unit_code' => $code,
                'loading_unit_label' => (string)($labels[$code] ?? $code),
                'dimensions' => $dim,
                'height_cm' => $height,
                'weight_kg' => $weight,
                'price' => $price,
            ];
        }
        return $positions;
    }

    public static function stopNormalize(array $stop, string $defaultCountry = 'AT'): array {
        $country = strtoupper(trim((string)($stop['country'] ?? $stop['country_code'] ?? $stop['land'] ?? $defaultCountry)));
        $zip = trim((string)($stop['zip'] ?? $stop['postal_code'] ?? $stop['plz'] ?? ''));
        $city = trim((string)($stop['city'] ?? $stop['ort'] ?? ''));
        $street = trim((string)($stop['street'] ?? $stop['strasse'] ?? $stop['straße'] ?? ''));
        $name = trim((string)($stop['name'] ?? $stop['label'] ?? $stop['company'] ?? $stop['bezeichnung'] ?? ''));
        return [
            'name' => $name,
            'street' => $street,
            'country' => $country !== '' ? $country : $defaultCountry,
            'zip' => $zip,
            'city' => $city,
            'loading_schedule_hint' => trim((string)($stop['loading_schedule_hint'] ?? '')),
        ];
    }

    public static function stopHasData(array $stop): bool {
        foreach (['name','street','zip','city'] as $key) {
            if (trim((string)($stop[$key] ?? '')) !== '') { return true; }
        }
        return strtoupper(trim((string)($stop['country'] ?? 'AT'))) !== 'AT';
    }

    public static function countryValuePresent(mixed $value): bool {
        if (is_array($value)) {
            foreach ($value as $entry) {
                if (\App\Services\SpotPriceRequestService::countryValuePresent($entry)) { return true; }
            }
            return false;
        }
        return trim((string)$value) !== '';
    }

    public static function relationStops(array $relation, string $side, bool $forForm = false): array {
        $side = $side === 'recipient' ? 'recipient' : 'sender';
        $raw = $relation[$side.'_stops'] ?? [];
        $stops = [];
        if (is_array($raw)) {
            foreach ($raw as $stop) {
                if (!is_array($stop)) { continue; }
                $normalized = \App\Services\SpotPriceRequestService::stopNormalize($stop);
                if ($forForm || \App\Services\SpotPriceRequestService::stopHasData($normalized) || \App\Services\SpotPriceRequestService::countryValuePresent($stop['country'] ?? $stop['country_code'] ?? $stop['land'] ?? '')) { $stops[] = $normalized; }
            }
        }
        if (!$stops) {
            $countryValuePresent = \App\Services\SpotPriceRequestService::countryValuePresent($relation[$side.'_country'] ?? '') || \App\Services\SpotPriceRequestService::countryValuePresent($relation[$side.'_countries'] ?? []);
            $countryRaw = $relation[$side.'_country'] ?? (($relation[$side.'_countries'][0] ?? null) ?: 'AT');
            if (is_array($countryRaw)) { $countryRaw = $countryRaw[0] ?? 'AT'; }
            $legacy = \App\Services\SpotPriceRequestService::stopNormalize([
                'country' => $countryRaw,
                'zip' => $relation[$side.'_zip'] ?? '',
                'city' => $relation[$side.'_city'] ?? '',
                'street' => $relation[$side.'_street'] ?? '',
                'name' => $relation[$side.'_name'] ?? '',
            ]);
            if ($forForm || \App\Services\SpotPriceRequestService::stopHasData($legacy) || $countryValuePresent) { $stops[] = $legacy; }
        }
        if ($forForm && !$stops) { $stops[] = \App\Services\SpotPriceRequestService::stopNormalize([]); }
        return array_values($stops);
    }

    public static function relationFirstStop(array $stops): array {
        return isset($stops[0]) && is_array($stops[0]) ? \App\Services\SpotPriceRequestService::stopNormalize($stops[0]) : \App\Services\SpotPriceRequestService::stopNormalize([]);
    }

    public static function stopLabel(array $stop, ?array $countryOptions = null): string {
        $stop = \App\Services\SpotPriceRequestService::stopNormalize($stop);
        $parts = [];
        if ($stop['name'] !== '') { $parts[] = $stop['name']; }
        if ($stop['street'] !== '') { $parts[] = $stop['street']; }
        $countryName = $countryOptions === null
            ? \App\Services\CountryCatalogService::name(\App\Core\Database::pdo(), $stop['country'])
            : \App\Services\CountryDisplayService::name($stop['country'], $countryOptions);
        // „Name, Straße, PLZ Ort, Land“; nur Ort und Land z. B. „Beerse, Belgien“ (Nutzerauftrag 26.11.2026, alle Mandanten).
        $place = trim($stop['zip'].' '.$stop['city']);
        if ($place !== '') { $parts[] = $place; }
        if (trim((string)$countryName) !== '') { $parts[] = trim((string)$countryName); }
        return implode(', ', array_values(array_filter($parts, static fn($v) => trim((string)$v) !== '')));
    }

    public static function stopsCompactLabel(array $stops, ?array $countryOptions = null): string {
        $labels = [];
        foreach ($stops as $stop) {
            if (!is_array($stop)) { continue; }
            $label = \App\Services\SpotPriceRequestService::stopLabel($stop, $countryOptions);
            if ($label !== '') { $labels[] = $label; }
        }
        if (!$labels) { return ''; }
        if (count($labels) === 1) { return $labels[0]; }
        return $labels[0].' +'.(count($labels)-1);
    }

    public static function stopsFullLabel(array $stops, string $separator = "\n", ?array $countryOptions = null): string {
        $labels = [];
        foreach ($stops as $stop) {
            if (!is_array($stop)) { continue; }
            $label = \App\Services\SpotPriceRequestService::stopLabel($stop, $countryOptions);
            $schedule = trim((string)($stop['loading_schedule_hint'] ?? ''));
            if ($label !== '' && $schedule !== '') { $label .= "\nLade- / Entladezeiten:\n".$schedule; }
            if ($label !== '') { $labels[] = (count($stops) > 1 ? (count($labels)+1).'. ' : '').$label; }
        }
        return implode($separator, $labels);
    }

    public static function addressScheduleSummary(array $payload): string {
        $lines = [];
        $relations = self::formRelations($payload, (string)($payload['type'] ?? 'ltl'));
        foreach ($relations as $index => $relation) {
            foreach (['sender'=>'Ladezeiten', 'recipient'=>'Entladezeiten'] as $side => $label) {
                foreach (self::relationStops($relation, $side) as $stop) {
                    $hint = trim((string)($stop['loading_schedule_hint'] ?? ''));
                    if ($hint !== '') {
                        $lines[] = 'Relation '.($index + 1).' · '.$label.' · '.self::stopLabel($stop, [])."\n".$hint;
                    }
                }
            }
        }
        return implode("\n\n", $lines);
    }

    public static function customerMasterAddresses(PDO $pdo, int $customerId): array {
        if ($customerId <= 0) { return []; }
        $items = \App\Services\RouteAddressService::addressSearchItems($pdo, '', $customerId, 60);
        $scheduleHints = OfferAddressScheduleService::hints($pdo, $customerId, array_map(
            static fn(array $item): array => ['id'=>(int)($item['customer_address_id'] ?? 0)], $items
        ));
        $addresses = [];
        foreach ($items as $item) {
            if (!is_array($item)) { continue; }
            $street = trim((string)($item['street'] ?? ''));
            $zip = trim((string)($item['zip'] ?? ''));
            $city = trim((string)($item['city'] ?? ''));
            if ($street.$zip.$city === '') { continue; }
            $addresses[] = [
                'name' => trim((string)($item['company'] ?? $item['customer_name'] ?? '')),
                'street' => $street,
                'country' => strtoupper(trim((string)($item['country_code'] ?? 'AT'))) ?: 'AT',
                'zip' => $zip,
                'city' => $city,
                'label' => trim((string)($item['display'] ?? $item['address_label'] ?? 'Kundenstammdaten')),
                'subline' => trim((string)($item['subline'] ?? '')),
                'type_label' => trim((string)($item['type_label'] ?? '')),
                'loading_schedule_hint' => (string)($scheduleHints[(int)($item['customer_address_id'] ?? 0)] ?? ''),
                'address_quality_status' => trim((string)($item['address_quality_status'] ?? '')),
                'address_quality_warning' => trim((string)($item['address_quality_warning'] ?? '')),
            ];
        }
        return $addresses;
    }

    public static function ltlRelationsFromPost(): array {
        $raw = (array)($_POST['spot_request_ltl_relations'] ?? []);
        if (!$raw && isset($_POST['spot_request_ltl_relations_marker'])) { return []; }
        $relations = [];
        foreach ($raw as $rel) {
            if (!is_array($rel)) { continue; }
            $positions = \App\Services\SpotPriceRequestService::ltlPositionsFromRelation($rel);
            $senderStops = \App\Services\SpotPriceRequestService::relationStops($rel, 'sender');
            $recipientStops = \App\Services\SpotPriceRequestService::relationStops($rel, 'recipient');
            $firstSender = \App\Services\SpotPriceRequestService::relationFirstStop($senderStops);
            $firstRecipient = \App\Services\SpotPriceRequestService::relationFirstStop($recipientStops);
            $hasRoute = $senderStops || $recipientStops;
            if (!$hasRoute && !$positions && empty($rel['adr']) && empty($rel['b2c']) && empty($rel['aviso']) && empty($rel['tail_lift'])) { continue; }
            $relations[] = [
                'sender_stops' => $senderStops,
                'recipient_stops' => $recipientStops,
                'sender_countries' => array_values(array_unique(array_column($senderStops, 'country'))),
                'sender_country' => $firstSender['country'],
                'sender_zip' => $firstSender['zip'],
                'sender_city' => $firstSender['city'],
                'sender_street' => $firstSender['street'],
                'sender_name' => $firstSender['name'],
                'recipient_countries' => array_values(array_unique(array_column($recipientStops, 'country'))),
                'recipient_country' => $firstRecipient['country'],
                'recipient_zip' => $firstRecipient['zip'],
                'recipient_city' => $firstRecipient['city'],
                'recipient_street' => $firstRecipient['street'],
                'recipient_name' => $firstRecipient['name'],
                'positions' => $positions,
                'adr' => !empty($rel['adr']) ? '1' : '0',
                'b2c' => !empty($rel['b2c']) ? '1' : '0',
                'aviso' => !empty($rel['aviso']) ? '1' : '0',
                'tail_lift' => !empty($rel['tail_lift']) ? '1' : '0',
            ];
        }
        if ($relations) { return $relations; }

        // Fallback für ältere Paketstände und bestehende Browser-Forms.
        $positions = \App\Services\SpotPriceRequestService::ltlPositionsFromLegacyPost();
        $senderCountries = \App\Services\SpotPriceRequestService::countryTokens($_POST['spot_request_ltl_sender_countries'] ?? ($_POST['spot_request_ltl_sender_country'] ?? 'AT'));
        $recipientCountries = \App\Services\SpotPriceRequestService::countryTokens($_POST['spot_request_ltl_recipient_countries'] ?? ($_POST['spot_request_ltl_recipient_country'] ?? 'AT'));
        $senderStops = [\App\Services\SpotPriceRequestService::stopNormalize(['country'=>$senderCountries[0] ?? 'AT','zip'=>$_POST['spot_request_ltl_sender_zip'] ?? ''])];
        $recipientStops = [\App\Services\SpotPriceRequestService::stopNormalize(['country'=>$recipientCountries[0] ?? 'AT','zip'=>$_POST['spot_request_ltl_recipient_zip'] ?? ''])];
        return [[
            'sender_stops' => $senderStops,
            'recipient_stops' => $recipientStops,
            'sender_countries' => $senderCountries,
            'sender_country' => $senderStops[0]['country'],
            'sender_zip' => $senderStops[0]['zip'],
            'recipient_countries' => $recipientCountries,
            'recipient_country' => $recipientStops[0]['country'],
            'recipient_zip' => $recipientStops[0]['zip'],
            'positions' => $positions,
            'adr' => !empty($_POST['spot_request_ltl_adr']) ? '1' : '0',
            'b2c' => !empty($_POST['spot_request_ltl_b2c']) ? '1' : '0',
            'aviso' => !empty($_POST['spot_request_ltl_aviso']) ? '1' : '0',
            'tail_lift' => !empty($_POST['spot_request_ltl_tail_lift']) ? '1' : '0',
        ]];
    }

    public static function ltlPositionsFromLegacyPost(): array {
        $quantities = (array)($_POST['spot_request_ltl_quantity'] ?? []);
        $codes = (array)($_POST['spot_request_ltl_loading_unit_code'] ?? []);
        $dimensions = (array)($_POST['spot_request_ltl_dimensions'] ?? []);
        $heights = (array)($_POST['spot_request_ltl_height_cm'] ?? []);
        $weights = (array)($_POST['spot_request_ltl_weight_kg'] ?? []);
        $labels = \App\Services\LoadEquipmentCatalogService::labels(\App\Core\Database::pdo());
        $max = max(count($quantities), count($codes), count($dimensions), count($heights), count($weights));
        $positions = [];
        for ($i = 0; $i < $max; $i++) {
            $qty = trim((string)($quantities[$i] ?? ''));
            $code = trim((string)($codes[$i] ?? ''));
            $dim = trim((string)($dimensions[$i] ?? ''));
            $height = trim((string)($heights[$i] ?? ''));
            $weight = trim((string)($weights[$i] ?? ''));
            if ($qty === '' && $code === '' && $dim === '' && $height === '' && $weight === '') { continue; }
            $positions[] = [
                'quantity' => $qty !== '' ? $qty : '1',
                'loading_unit_code' => $code,
                'loading_unit_label' => (string)($labels[$code] ?? $code),
                'dimensions' => $dim,
                'height_cm' => $height,
                'weight_kg' => $weight,
                'price' => '',
            ];
        }
        if ($positions) { return $positions; }
        $legacyUnit = trim((string)($_POST['spot_request_ltl_loading_unit'] ?? ''));
        $legacyDim = trim((string)($_POST['spot_request_ltl_dimensions'] ?? ''));
        $legacyWeight = trim((string)($_POST['spot_request_ltl_weight_kg'] ?? ''));
        $legacyHeight = trim((string)($_POST['spot_request_ltl_height_cm'] ?? ''));
        if ($legacyUnit !== '' || $legacyDim !== '' || $legacyWeight !== '' || $legacyHeight !== '') {
            return [[
                'quantity' => '1',
                'loading_unit_code' => '',
                'loading_unit_label' => $legacyUnit,
                'dimensions' => $legacyDim,
                'height_cm' => $legacyHeight,
                'weight_kg' => $legacyWeight,
                'price' => '',
            ]];
        }
        return [];
    }

    public static function ftlRelationsFromPost(): array {
        $raw = (array)($_POST['spot_request_ftl_relations'] ?? []);
        if (!$raw && isset($_POST['spot_request_ftl_relations_marker'])) { return []; }
        $relations = [];
        foreach ($raw as $rel) {
            if (!is_array($rel)) { continue; }
            $senderStops = \App\Services\SpotPriceRequestService::relationStops($rel, 'sender');
            $recipientStops = \App\Services\SpotPriceRequestService::relationStops($rel, 'recipient');
            $firstSender = \App\Services\SpotPriceRequestService::relationFirstStop($senderStops);
            $firstRecipient = \App\Services\SpotPriceRequestService::relationFirstStop($recipientStops);
            $trailer = trim((string)($rel['trailer'] ?? 'Standard-Planentrailer')) ?: 'Standard-Planentrailer';
            $loadingType = \App\Services\FreightLoadingTypeService::normalize((string)($rel['loading_type'] ?? 'side'));
            $loadingTypeOther = trim((string)($rel['loading_type_other'] ?? ''));
            $relations[] = [
                'sender_stops' => $senderStops,
                'recipient_stops' => $recipientStops,
                'sender_countries' => array_values(array_unique(array_column($senderStops, 'country'))),
                'sender_country' => $firstSender['country'],
                'sender_zip' => $firstSender['zip'],
                'sender_city' => $firstSender['city'],
                'sender_street' => $firstSender['street'],
                'sender_name' => $firstSender['name'],
                'recipient_countries' => array_values(array_unique(array_column($recipientStops, 'country'))),
                'recipient_country' => $firstRecipient['country'],
                'recipient_zip' => $firstRecipient['zip'],
                'recipient_city' => $firstRecipient['city'],
                'recipient_street' => $firstRecipient['street'],
                'recipient_name' => $firstRecipient['name'],
                'trailer' => $trailer,
                'quantity' => trim((string)($rel['quantity'] ?? '')) ?: '1',
                'loading_type' => $loadingType,
                'loading_type_other' => $loadingType === 'other' ? $loadingTypeOther : '',
                'price' => trim((string)($rel['price'] ?? '')),
                'description' => trim((string)($rel['description'] ?? '')),
                'adr' => !empty($rel['adr']) ? '1' : '0',
                'b2c' => !empty($rel['b2c']) ? '1' : '0',
                'aviso' => !empty($rel['aviso']) ? '1' : '0',
                'pallet_exchange' => !empty($rel['pallet_exchange']) ? '1' : '0',
            ];
        }
        if ($relations) { return $relations; }

        $senderCountries = \App\Services\SpotPriceRequestService::countryTokens($_POST['spot_request_ftl_sender_countries'] ?? ($_POST['spot_request_ftl_sender_country'] ?? 'AT'));
        $recipientCountries = \App\Services\SpotPriceRequestService::countryTokens($_POST['spot_request_ftl_recipient_countries'] ?? ($_POST['spot_request_ftl_recipient_country'] ?? 'AT'));
        $loadingType = \App\Services\FreightLoadingTypeService::normalize((string)($_POST['spot_request_ftl_loading_type'] ?? 'side'));
        $loadingTypeOther = trim((string)($_POST['spot_request_ftl_loading_type_other'] ?? ''));
        $senderStops = [\App\Services\SpotPriceRequestService::stopNormalize(['country'=>$senderCountries[0] ?? 'AT','zip'=>$_POST['spot_request_ftl_sender_zip'] ?? ''])];
        $recipientStops = [\App\Services\SpotPriceRequestService::stopNormalize(['country'=>$recipientCountries[0] ?? 'AT','zip'=>$_POST['spot_request_ftl_recipient_zip'] ?? ''])];
        return [[
            'sender_stops' => $senderStops,
            'recipient_stops' => $recipientStops,
            'sender_countries' => $senderCountries,
            'sender_country' => $senderStops[0]['country'],
            'sender_zip' => $senderStops[0]['zip'],
            'recipient_countries' => $recipientCountries,
            'recipient_country' => $recipientStops[0]['country'],
            'recipient_zip' => $recipientStops[0]['zip'],
            'trailer' => trim((string)($_POST['spot_request_ftl_trailer'] ?? 'Standard-Planentrailer')) ?: 'Standard-Planentrailer',
            'quantity' => trim((string)($_POST['spot_request_ftl_quantity'] ?? '')) ?: '1',
            'loading_type' => $loadingType,
            'loading_type_other' => $loadingType === 'other' ? $loadingTypeOther : '',
            'price' => trim((string)($_POST['spot_request_ftl_price'] ?? '')),
            'adr' => !empty($_POST['spot_request_ftl_adr']) ? '1' : '0',
            'b2c' => !empty($_POST['spot_request_ftl_b2c']) ? '1' : '0',
            'aviso' => !empty($_POST['spot_request_ftl_aviso']) ? '1' : '0',
            'pallet_exchange' => !empty($_POST['spot_request_ftl_pallet_exchange']) ? '1' : '0',
        ]];
    }

    public static function relationRouteLabel(array $relation): string {
        $senderStops = \App\Services\SpotPriceRequestService::relationStops($relation, 'sender');
        $recipientStops = \App\Services\SpotPriceRequestService::relationStops($relation, 'recipient');
        $left = \App\Services\SpotPriceRequestService::stopsCompactLabel($senderStops);
        $right = \App\Services\SpotPriceRequestService::stopsCompactLabel($recipientStops);
        if ($left === '' && $right === '') { return ''; }
        return ($left !== '' ? $left : '—').' → '.($right !== '' ? $right : '—');
    }

    public static function payloadFromPost(array $dataJson): array {
        $type = strtolower(trim((string)($_POST['spot_request_type'] ?? ($dataJson['spot_request_type'] ?? 'ltl'))));
        $type = \App\Services\SpotPriceRequestService::typeNormalize($type);
        $payload = [
            'type' => $type,
            'requested_price_mode' => isset($_POST['spot_request_price_mode']) ? SpotPriceResponseService::requestedMode($_POST) : (string)($dataJson['requested_price_mode'] ?? ''),
            'loading_date_from' => trim((string)($_POST['spot_request_loading_date_from'] ?? '')),
            'loading_date_to' => trim((string)($_POST['spot_request_loading_date_to'] ?? '')),
            'transit_time' => trim((string)($_POST['spot_request_transit_time'] ?? '')),
            'note' => trim((string)($_POST['spot_request_note'] ?? '')),
            // Bereits versandte Anforderungen bleiben als Snapshot erhalten, auch wenn
            // Stammdaten oder die Transportpositionen später bearbeitet werden.
            'load_securing' => is_array($dataJson['load_securing'] ?? null) ? $dataJson['load_securing'] : [],
        ];
        if ($type === 'ftl') {
            $relations = \App\Services\SpotPriceRequestService::ftlRelationsFromPost();
            $first = $relations[0] ?? [];
            $payload += [
                'relations' => $relations,
                'sender_stops' => (array)($first['sender_stops'] ?? []),
                'recipient_stops' => (array)($first['recipient_stops'] ?? []),
                'sender_countries' => (array)($first['sender_countries'] ?? []),
                'sender_country' => (string)($first['sender_country'] ?? ''),
                'sender_zip' => (string)($first['sender_zip'] ?? ''),
                'recipient_countries' => (array)($first['recipient_countries'] ?? []),
                'recipient_country' => (string)($first['recipient_country'] ?? ''),
                'recipient_zip' => (string)($first['recipient_zip'] ?? ''),
                'trailer' => trim((string)($first['trailer'] ?? 'Standard-Planentrailer')) ?: 'Standard-Planentrailer',
                'loading_type' => trim((string)($first['loading_type'] ?? 'side')) ?: 'side',
                'loading_type_other' => trim((string)($first['loading_type_other'] ?? '')),
                'adr' => (string)($first['adr'] ?? '0'),
                'b2c' => (string)($first['b2c'] ?? '0'),
                'aviso' => (string)($first['aviso'] ?? '0'),
                'pallet_exchange' => (string)($first['pallet_exchange'] ?? '0'),
            ];
        } else {
            $relations = \App\Services\SpotPriceRequestService::ltlRelationsFromPost();
            $first = $relations[0] ?? [];
            $positions = (array)($first['positions'] ?? []);
            $firstPosition = $positions[0] ?? [];
            $payload += [
                'relations' => $relations,
                'sender_stops' => (array)($first['sender_stops'] ?? []),
                'recipient_stops' => (array)($first['recipient_stops'] ?? []),
                'sender_countries' => (array)($first['sender_countries'] ?? []),
                'sender_country' => (string)($first['sender_country'] ?? ''),
                'sender_zip' => (string)($first['sender_zip'] ?? ''),
                'recipient_countries' => (array)($first['recipient_countries'] ?? []),
                'recipient_country' => (string)($first['recipient_country'] ?? ''),
                'recipient_zip' => (string)($first['recipient_zip'] ?? ''),
                'positions' => $positions,
                // Legacy-Felder für bestehende Anzeigen/Übernahmen und einfache Auswertungen.
                'loading_unit' => trim((string)($firstPosition['loading_unit_label'] ?? '')),
                'loading_unit_code' => trim((string)($firstPosition['loading_unit_code'] ?? '')),
                'dimensions' => trim((string)($firstPosition['dimensions'] ?? '')),
                'height_cm' => trim((string)($firstPosition['height_cm'] ?? '')),
                'weight_kg' => trim((string)($firstPosition['weight_kg'] ?? '')),
                'adr' => (string)($first['adr'] ?? '0'),
                'b2c' => (string)($first['b2c'] ?? '0'),
                'aviso' => (string)($first['aviso'] ?? '0'),
                'tail_lift' => (string)($first['tail_lift'] ?? '0'),
            ];
        }
        return $payload;
    }

    public static function notifyCreatorStatus(PDO $pdo, int $requestId, string $oldStatus, string $newStatus, string $trigger = ''): void {
        $oldStatus = trim($oldStatus) !== '' ? trim($oldStatus) : 'submitted';
        $newStatus = trim($newStatus) !== '' ? trim($newStatus) : 'submitted';
        if ($oldStatus === $newStatus) { return; }
        $r = \App\Services\SpotPriceRequestService::full($pdo, $requestId);
        if (!$r) { return; }
        $st = $pdo->prepare('SELECT u.name, u.email FROM users u JOIN spot_price_requests spr ON spr.created_by=u.id WHERE spr.id=:id LIMIT 1');
        $st->execute([':id'=>$requestId]);
        $creator = $st->fetch() ?: [];
        $to = trim((string)($creator['email'] ?? ''));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { return; }
        [$fromEmail,$fromName,$replyTo] = \App\Services\MailSenderService::context(Auth::user() ?: []);
        $bcc = trim((string)\App\Services\SettingsReader::offer($pdo, 'offer_mail_archive_bcc',''));
        $payload = is_array($r['payload'] ?? null) ? $r['payload'] : [];
        $customer = trim((string)($r['customer_name'] ?? '')) !== '' ? (string)$r['customer_name'] : 'ohne Kunde';
        if (!UserNotificationPreferenceService::allowsEmail($pdo,$to,'spot_price_changed')) { return; }
        $subject = 'Statusänderung Tagespreis-Preisanfrage #'.$requestId.': '.\App\Services\SpotPriceRequestService::statusLabel($newStatus);
        $actor = trim((string)((Auth::user()['name'] ?? '') ?: 'System'));
        $link = \App\Services\ApplicationUrlService::absoluteAdmin($_SERVER, '/system/offers/price-requests/show?id='.(int)$requestId);
        $price = \App\Services\SpotPriceRequestService::priceSummary($r);
        $note = trim((string)($r['dispatcher_note'] ?? ''));
        $body = '<div style="'.\App\Services\MailStyleService::base('1.55').';max-width:760px"><div style="background:#111429;color:#fff;padding:18px 20px;border-radius:16px 16px 0 0"><div style="font-size:13px;letter-spacing:.04em;text-transform:uppercase;color:#b9c3d0;font-weight:800">Tagespreis-Preisanfrage</div><h2 style="margin:6px 0 0;font-size:22px;line-height:1.25;color:#fff">Status geändert: '.e(\App\Services\SpotPriceRequestService::statusLabel($newStatus)).'</h2></div><div style="border:1px solid #e4e8ef;border-top:0;border-radius:0 0 16px 16px;padding:18px 20px;background:#fff"><p style="margin-top:0">Die Preisanfrage <strong>#'.(int)$requestId.'</strong> wurde von <strong>'.e($actor).'</strong> geändert.</p><table role="presentation" cellspacing="0" cellpadding="0" style="width:100%;border-collapse:separate;border-spacing:0 8px;margin:12px 0"><tr><td style="width:150px;padding:9px 11px;background:#f5f7f9;border-radius:8px 0 0 8px;color:#667085;font-size:13px;font-weight:700">Status vorher</td><td style="padding:9px 11px;background:#f5f7f9;border-radius:0 8px 8px 0;font-weight:700">'.e(\App\Services\SpotPriceRequestService::statusLabel($oldStatus)).'</td></tr><tr><td style="width:150px;padding:9px 11px;background:#f5f7f9;border-radius:8px 0 0 8px;color:#667085;font-size:13px;font-weight:700">Status neu</td><td style="padding:9px 11px;background:#f5f7f9;border-radius:0 8px 8px 0;font-weight:800">'.e(\App\Services\SpotPriceRequestService::statusLabel($newStatus)).'</td></tr><tr><td style="width:150px;padding:9px 11px;background:#f5f7f9;border-radius:8px 0 0 8px;color:#667085;font-size:13px;font-weight:700">Kunde</td><td style="padding:9px 11px;background:#f5f7f9;border-radius:0 8px 8px 0;font-weight:700">'.e($customer).'</td></tr><tr><td style="width:150px;padding:9px 11px;background:#f5f7f9;border-radius:8px 0 0 8px;color:#667085;font-size:13px;font-weight:700">Preisantwort</td><td style="padding:9px 11px;background:#f5f7f9;border-radius:0 8px 8px 0;font-weight:700">'.e($price !== '' ? $price : 'offen').'</td></tr></table>'.($note !== '' ? '<div style="margin:12px 0;padding:12px 13px;background:#f5f7f9;border-radius:12px"><strong>Hinweis / Antwort</strong><br>'.nl2br(e($note)).'</div>' : '').'<p style="margin-bottom:0"><a href="'.e($link).'" style="display:inline-block;background:#82BC21;color:#111429;text-decoration:none;font-weight:800;padding:12px 16px;border-radius:10px">Preisanfrage öffnen</a></p></div></div>';
        try {
            if (($mailTenant = \App\Tenancy\TenantPriceRequestMail::tenantOf($pdo, $r)) !== null) { \App\Tenancy\TenantPriceRequestMail::send($pdo, $mailTenant, $to, $subject, $body, Auth::user() ?: []); }
            else { \App\Services\MailDeliveryService::text($to, $subject, $body, $fromEmail, $fromName, $replyTo, '', $bcc, true); }
        } catch (Throwable $e) {
            error_log('Spot price request creator status mail failed: '.$e->getMessage());
        }
    }

    public static function setStatus(PDO $pdo, int $requestId, string $newStatus, string $note = '', bool $markResponded = false): void {
        $r = \App\Services\SpotPriceRequestService::full($pdo, $requestId);
        if (!$r) { throw new RuntimeException('Preisanfrage nicht gefunden.'); }
        if (!isset(\App\Services\SpotPriceRequestService::statuses()[$newStatus])) { throw new RuntimeException('Ungültiger Status.'); }
        $oldStatus = (string)($r['status_code'] ?? 'submitted');
        $uid = (int)(current_user_id() ?: 0);
        $extra = '';
        $params = [':status'=>$newStatus, ':uid'=>$uid, ':id'=>$requestId];
        if ($note !== '') { $extra .= ', dispatcher_note=:note'; $params[':note'] = $note; }
        if ($markResponded || in_array($newStatus, ['answered','rejected','cancelled'], true)) { $extra .= ', responded_by=:uid2, responded_at=NOW()'; $params[':uid2'] = $uid; }
        $pdo->prepare('UPDATE spot_price_requests SET status_code=:status, updated_by=:uid, updated_at=NOW()'.$extra.' WHERE id=:id')->execute($params);
        \App\Services\SpotPriceRequestService::notifyCreatorStatus($pdo, $requestId, $oldStatus, $newStatus, 'status_update');
    }

    public static function responseStatuses(): array {
        return ['pending'=>'Offen', 'answered'=>'Preis abgegeben', 'rejected'=>'Abgelehnt'];
    }

    public static function responseStatusLabel(string $status): string {
        $statuses = \App\Services\SpotPriceRequestService::responseStatuses();
        return $statuses[$status] ?? $statuses['pending'];
    }

    public static function responseCounts(array $request): array {
        $counts = ['total'=>0, 'pending'=>0, 'answered'=>0, 'rejected'=>0];
        foreach ((array)($request['dispatchers'] ?? []) as $d) {
            $counts['total']++;
            $status = (string)($d['response_status'] ?? 'pending');
            if (!isset($counts[$status])) { $status = 'pending'; }
            $counts[$status]++;
        }
        return $counts;
    }

    public static function syncResponseStatus(PDO $pdo, int $requestId): void {
        $r = \App\Services\SpotPriceRequestService::full($pdo, $requestId);
        if (!$r) { return; }
        $oldStatus = (string)($r['status_code'] ?? 'submitted');
        $counts = \App\Services\SpotPriceRequestService::responseCounts($r);
        $newStatus = 'submitted';
        if ($counts['answered'] > 0) { $newStatus = 'answered'; }
        elseif ($counts['total'] > 0 && $counts['rejected'] === $counts['total']) { $newStatus = 'rejected'; }
        elseif (($counts['answered'] + $counts['rejected']) > 0) { $newStatus = 'in_progress'; }
        $uid = (int)(current_user_id() ?: 0);
        $pdo->prepare('UPDATE spot_price_requests SET status_code=:status, updated_by=:uid, updated_at=NOW() WHERE id=:id')->execute([':status'=>$newStatus, ':uid'=>$uid, ':id'=>$requestId]);
        \App\Services\SpotPriceRequestService::notifyCreatorStatus($pdo, $requestId, $oldStatus, $newStatus, 'dispatcher_response');
    }

    public static function saveDispatcherResponse(PDO $pdo, int $requestId, int $userId, string $status, string $price, string $note, array $payload = []): void {
        if ($requestId <= 0 || $userId <= 0) { throw new RuntimeException('Antwort konnte keinem User zugeordnet werden.'); }
        $statuses = \App\Services\SpotPriceRequestService::responseStatuses();
        if (!isset($statuses[$status])) { $status = 'pending'; }
        $positionDraft = ($payload['response_price_mode'] ?? '') === 'positions' && !self::payloadPricesComplete($payload);
        if ($status === 'pending' && !$positionDraft && ($price !== '' || $note !== '')) { $status = 'answered'; }
        $json = $payload ? json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) : null;
        $responded = ($status !== 'pending' || $price !== '' || $note !== '');
        \App\Services\SpotPriceRequestService::insertDispatcher($pdo, $requestId, $userId);
        $pdo->prepare('UPDATE spot_price_request_dispatchers SET response_status=:status, response_price=:price, response_note=:note, response_data_json=:json, responded_at='.($responded ? 'NOW()' : 'NULL').' WHERE request_id=:rid AND user_id=:uid')
            ->execute([':status'=>$status, ':price'=>$price, ':note'=>$note, ':json'=>$json, ':rid'=>$requestId, ':uid'=>$userId]);
        try { Audit::log('spot.price_request.dispatcher_response', $userId, 'spot_price_request', (string)$requestId, ['status'=>$status, 'price'=>$price]); } catch (Throwable) {}
        \App\Services\SpotPriceRequestService::syncResponseStatus($pdo, $requestId);
    }

    public static function payloadPriceValues(array $payload): array {
        $prices = [];
        $topPayloadPrice = trim((string)($payload['price'] ?? ''));
        if ($topPayloadPrice !== '') { $prices[$topPayloadPrice] = $topPayloadPrice; }
        $relations = (array)($payload['relations'] ?? []);
        foreach ($relations as $rel) {
            if (!is_array($rel)) { continue; }
            $relPrice = trim((string)($rel['price'] ?? ''));
            if ($relPrice !== '') { $prices[$relPrice] = $relPrice; }
            foreach ((array)($rel['positions'] ?? []) as $pos) {
                if (!is_array($pos)) { continue; }
                $posPrice = trim((string)($pos['price'] ?? ''));
                if ($posPrice !== '') { $prices[$posPrice] = $posPrice; }
            }
        }
        return array_values($prices);
    }

    public static function payloadPriceItems(array $payload): array {
        $items = [];
        $type = strtolower((string)($payload['type'] ?? 'ltl'));
        $relations = (array)($payload['relations'] ?? []);
        if (!$relations) {
            if ($type === 'ftl') {
                $relations = [[
                    'price' => (string)($payload['price'] ?? ''),
                    'quantity' => trim((string)($payload['quantity'] ?? '')) ?: '1',
                ]];
            } else {
                $positions = (array)($payload['positions'] ?? []);
                if (!$positions && trim((string)($payload['price'] ?? '')) !== '') {
                    $positions = [['price' => (string)$payload['price'], 'quantity' => (string)($payload['quantity'] ?? '1')]];
                }
                $relations = [['positions' => $positions, 'price' => (string)($payload['price'] ?? '')]];
            }
        }
        foreach ($relations as $relIndex => $rel) {
            if (!is_array($rel)) { continue; }
            if ($type === 'ftl') {
                $price = trim((string)($rel['price'] ?? ''));
                $quantity = trim((string)($rel['quantity'] ?? '1'));
                if ($price !== '') { $items[] = ['label' => 'Komplettladung-Relation '.((int)$relIndex + 1), 'price' => $price, 'quantity' => $quantity !== '' ? $quantity : '1']; }
                continue;
            }
            $positions = (array)($rel['positions'] ?? []);
            if (!$positions && trim((string)($rel['price'] ?? '')) !== '') {
                $positions = [['price' => (string)$rel['price'], 'quantity' => (string)($rel['quantity'] ?? '1')]];
            }
            foreach ($positions as $posIndex => $pos) {
                if (!is_array($pos)) { continue; }
                $price = trim((string)($pos['price'] ?? ''));
                $quantity = trim((string)($pos['quantity'] ?? '1'));
                if ($price !== '') { $items[] = ['label' => \App\Services\SpotPriceRequestService::typeLabel($type).'-Position '.((int)$relIndex + 1).'.'.((int)$posIndex + 1), 'price' => $price, 'quantity' => $quantity !== '' ? $quantity : '1']; }
            }
        }
        return $items;
    }

    public static function expectedPriceCount(array $payload): int {
        $type = strtolower((string)($payload['type'] ?? 'ltl'));
        $relations = (array)($payload['relations'] ?? []);
        if (!$relations) {
            if ($type === 'ftl') { return 1; }
            $positions = (array)($payload['positions'] ?? []);
            return max(1, count(array_filter($positions, static fn($p) => is_array($p))));
        }
        $count = 0;
        foreach ($relations as $rel) {
            if (!is_array($rel)) { continue; }
            if ($type === 'ftl') { $count++; continue; }
            $positions = (array)($rel['positions'] ?? []);
            $posCount = count(array_filter($positions, static fn($p) => is_array($p)));
            $count += max(1, $posCount);
        }
        return max(1, $count);
    }

    public static function payloadPricesComplete(array $payload): bool {
        $items = \App\Services\SpotPriceRequestService::payloadPriceItems($payload);
        return count($items) >= \App\Services\SpotPriceRequestService::expectedPriceCount($payload);
    }

    public static function parseMoneyAmount(string $raw): ?float {
        $value = trim($raw);
        if ($value === '' || !preg_match('/\d/u', $value)) { return null; }
        $value = preg_replace('/[^0-9,\.\-]/u', '', $value) ?? '';
        if ($value === '' || !preg_match('/\d/u', $value)) { return null; }
        $commaPos = strrpos($value, ',');
        $dotPos = strrpos($value, '.');
        if ($commaPos !== false && $dotPos !== false) {
            if ($commaPos > $dotPos) {
                $value = str_replace('.', '', $value);
                $value = str_replace(',', '.', $value);
            } else {
                $value = str_replace(',', '', $value);
            }
        } elseif ($commaPos !== false) {
            $value = str_replace('.', '', $value);
            $value = str_replace(',', '.', $value);
        } elseif (substr_count($value, '.') > 1) {
            $last = strrpos($value, '.');
            $value = str_replace('.', '', substr($value, 0, $last)) . substr($value, $last);
        }
        return is_numeric($value) ? (float)$value : null;
    }

    public static function priceCurrency(string $raw): string {
        $upper = strtoupper($raw);
        if (str_contains($upper, 'USD') || str_contains($upper, '$')) { return 'USD'; }
        if (str_contains($upper, 'CHF')) { return 'CHF'; }
        return 'EUR';
    }

    public static function calculatedPriceSummary(array $payload): string {
        $items = \App\Services\SpotPriceRequestService::payloadPriceItems($payload);
        $expected = \App\Services\SpotPriceRequestService::expectedPriceCount($payload);
        if (!$items) { return ''; }
        if (count($items) < $expected) { return count($items).' von '.$expected.' Positionspreisen erfasst'; }
        $sum = 0.0;
        $currency = null;
        foreach ($items as $item) {
            $raw = (string)($item['price'] ?? '');
            $amount = \App\Services\SpotPriceRequestService::parseMoneyAmount($raw);
            $itemCurrency = \App\Services\SpotPriceRequestService::priceCurrency($raw);
            if ($amount === null) { return count($items) === 1 ? $raw : count($items).' Positionspreise erfasst'; }
            if ($currency === null) { $currency = $itemCurrency; }
            elseif ($currency !== $itemCurrency) { return count($items).' Positionspreise erfasst'; }
            $quantity = \App\Services\SpotPriceRequestService::parseMoneyAmount((string)($item['quantity'] ?? '1'));
            if ($quantity === null || $quantity <= 0) { $quantity = 1.0; }
            $sum += $amount * $quantity;
        }
        return number_format($sum, 2, ',', '.') . ' ' . ($currency ?: 'EUR');
    }

    public static function priceSummary(array $request): string {
        $payload = $request['payload'] ?? json_decode((string)($request['data_json'] ?? ''), true);
        if (!is_array($payload)) { $payload = []; }
        $calculated = \App\Services\SpotPriceRequestService::calculatedPriceSummary($payload);
        if ($calculated !== '') { return $calculated; }
        // Legacy-Fallback: ältere Datensätze können noch einen manuellen Gesamtpreis enthalten.
        return trim((string)($request['dispatcher_price'] ?? ''));
    }

    public static function dateLabel(array $payload): string {
        $from = trim((string)($payload['loading_date_from'] ?? ''));
        $to = trim((string)($payload['loading_date_to'] ?? ''));
        $parts = [];
        if ($from !== '') { $ts = strtotime($from); $parts[] = $ts ? date('d.m.Y', $ts) : $from; }
        if ($to !== '' && $to !== $from) { $ts = strtotime($to); $parts[] = $ts ? date('d.m.Y', $ts) : $to; }
        return implode(' bis ', $parts);
    }

    public static function counts(array $payload): array {
        $type = \App\Services\SpotPriceRequestService::typeNormalize((string)($payload['type'] ?? 'ltl'));
        $relations = \App\Services\SpotPriceRequestService::formRelations($payload, $type);
        $relationCount = count($relations);
        if ($type === 'ftl') { return ['relations'=>$relationCount, 'positions'=>$relationCount]; }
        $positions = 0;
        foreach ($relations as $rel) {
            if (!is_array($rel)) { continue; }
            $pos = (array)($rel['positions'] ?? []);
            $positions += max(1, count(array_filter($pos, static fn($p) => is_array($p))));
        }
        return ['relations'=>$relationCount, 'positions'=>max(1, $positions)];
    }

    public static function optionLabels(array $relation, string $type): array {
        $map = $type === 'ftl'
            ? ['adr'=>'ADR','b2c'=>'B2C','aviso'=>'Aviso','pallet_exchange'=>'Lademitteltausch']
            : ['adr'=>'ADR','b2c'=>'B2C','aviso'=>'Aviso','tail_lift'=>'Ladebordwand'];
        $labels = [];
        foreach ($map as $key => $label) {
            if (\App\Views\TextDisplay::yesNo($relation[$key] ?? '0') === 'Ja') { $labels[] = $label; }
        }
        return $labels;
    }

    public static function hasPrice(array $request): bool {
        $payload = $request['payload'] ?? json_decode((string)($request['data_json'] ?? ''), true);
        if (!is_array($payload)) { $payload = []; }
        if (\App\Services\SpotPriceRequestService::payloadPriceItems($payload)) {
            return \App\Services\SpotPriceRequestService::payloadPricesComplete($payload);
        }
        return trim((string)($request['dispatcher_price'] ?? '')) !== '';
    }

    public static function titleFromPayload(array $payload): string {
        $type = strtolower((string)($payload['type'] ?? 'ltl'));
        $type = \App\Services\SpotPriceRequestService::typeNormalize($type);
        $route = \App\Services\SpotPriceRequestService::routeLabel($payload);
        $titleParts = [\App\Services\SpotPriceRequestService::typeLabel($type).' Tagespreis'];
        if (trim(str_replace('→','',$route)) !== '') { $titleParts[] = $route; }
        if ($type === 'ftl' && trim(str_replace('→','',$route)) === '') { $titleParts[] = (string)($payload['trailer'] ?? 'Standard-Planentrailer'); }
        $title = trim(implode(' · ', array_filter($titleParts, static fn($v) => trim((string)$v) !== '')));
        return $title !== '' ? $title : 'Tagespreis-Preisanfrage';
    }

    public static function formRelations(array $payload, string $type): array {
        $type = \App\Services\SpotPriceRequestService::typeNormalize($type);
        $relations = (array)($payload['relations'] ?? []);
        if ($relations) { return array_values(array_filter($relations, static fn($r) => is_array($r))); }
        if ($type === 'ftl') {
            return [[
                'sender_countries' => (array)($payload['sender_countries'] ?? []),
                'sender_country' => (string)($payload['sender_country'] ?? 'AT'),
                'sender_zip' => (string)($payload['sender_zip'] ?? ''),
                'recipient_countries' => (array)($payload['recipient_countries'] ?? []),
                'recipient_country' => (string)($payload['recipient_country'] ?? 'AT'),
                'recipient_zip' => (string)($payload['recipient_zip'] ?? ''),
                'trailer' => (string)($payload['trailer'] ?? 'Standard-Planentrailer'),
                'loading_type' => (string)($payload['loading_type'] ?? 'side'),
                'loading_type_other' => (string)($payload['loading_type_other'] ?? ''),
                'price' => (string)($payload['price'] ?? ''),
                'adr' => (string)($payload['adr'] ?? '0'),
                'b2c' => (string)($payload['b2c'] ?? '0'),
                'aviso' => (string)($payload['aviso'] ?? '0'),
                'pallet_exchange' => (string)($payload['pallet_exchange'] ?? '0'),
            ]];
        }
        $positions = (array)($payload['positions'] ?? []);
        if (!$positions && (trim((string)($payload['loading_unit'] ?? '')) !== '' || trim((string)($payload['loading_unit_code'] ?? '')) !== '' || trim((string)($payload['weight_kg'] ?? '')) !== '' || trim((string)($payload['height_cm'] ?? '')) !== '' || trim((string)($payload['dimensions'] ?? '')) !== '')) {
            $positions = [[
                'quantity' => '1',
                'loading_unit_label' => (string)($payload['loading_unit'] ?? ''),
                'loading_unit_code' => (string)($payload['loading_unit_code'] ?? ''),
                'dimensions' => (string)($payload['dimensions'] ?? ''),
                'height_cm' => (string)($payload['height_cm'] ?? ''),
                'weight_kg' => (string)($payload['weight_kg'] ?? ''),
                'price' => (string)($payload['price'] ?? ''),
            ]];
        }
        return [[
            'sender_countries' => (array)($payload['sender_countries'] ?? []),
            'sender_country' => (string)($payload['sender_country'] ?? 'AT'),
            'sender_zip' => (string)($payload['sender_zip'] ?? ''),
            'recipient_countries' => (array)($payload['recipient_countries'] ?? []),
            'recipient_country' => (string)($payload['recipient_country'] ?? 'AT'),
            'recipient_zip' => (string)($payload['recipient_zip'] ?? ''),
            'positions' => $positions,
            'adr' => (string)($payload['adr'] ?? '0'),
            'b2c' => (string)($payload['b2c'] ?? '0'),
            'aviso' => (string)($payload['aviso'] ?? '0'),
            'tail_lift' => (string)($payload['tail_lift'] ?? '0'),
        ]];
    }

    public static function update(PDO $pdo, int $requestId, array $payload, array $dispatcherUserIds, ?int $customerId = null, ?int $customerContactId = null): void {
        \App\Services\SpotPriceRequestSchemaService::schemaEnsure($pdo);
        if ($requestId <= 0) { throw new RuntimeException('Preisanfrage fehlt.'); }
        $dispatcherUserIds = \App\Services\SpotPriceRequestService::filterDispatcherUserIds($pdo, $dispatcherUserIds);
        if (!$dispatcherUserIds) { throw new RuntimeException('Bitte mindestens einen User mit der Rolle Disponent auswählen.'); }
        $customerId = $customerId !== null && $customerId > 0 ? $customerId : null;
        $customerContactId = $customerContactId !== null && $customerContactId > 0 ? $customerContactId : null;
        $type = strtolower((string)($payload['type'] ?? 'ltl'));
        $type = \App\Services\SpotPriceRequestService::typeNormalize($type);
        $title = \App\Services\SpotPriceRequestService::titleFromPayload($payload);
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json === false) { throw new RuntimeException('Preisanfrage konnte nicht serialisiert werden.'); }
        $uid = (int)(current_user_id() ?: 0);
        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare('UPDATE spot_price_requests SET customer_id=:customer_id, customer_contact_id=:customer_contact_id, request_type=:type, title=:title, data_json=:data_json, updated_by=:uid, updated_at=NOW() WHERE id=:id');
            $upd->execute([':customer_id'=>$customerId, ':customer_contact_id'=>$customerContactId, ':type'=>$type, ':title'=>$title, ':data_json'=>$json, ':uid'=>$uid, ':id'=>$requestId]);
            $existingStmt = $pdo->prepare('SELECT user_id FROM spot_price_request_dispatchers WHERE request_id=:id');
            $existingStmt->execute([':id'=>$requestId]);
            $existing = [];
            foreach ($existingStmt->fetchAll() ?: [] as $row) { $existing[(int)$row['user_id']] = true; }
            $selected = [];
            foreach ($dispatcherUserIds as $dispatcherUserId) { $selected[(int)$dispatcherUserId] = true; }
            $del = $pdo->prepare('DELETE FROM spot_price_request_dispatchers WHERE request_id=:rid AND user_id=:uid');
            foreach (array_keys($existing) as $existingUserId) {
                if (!isset($selected[$existingUserId])) { $del->execute([':rid'=>$requestId, ':uid'=>$existingUserId]); }
            }
            foreach (array_keys($selected) as $selectedUserId) { \App\Services\SpotPriceRequestService::insertDispatcher($pdo, $requestId, (int)$selectedUserId); }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
        try { Audit::log('spot.price_request.updated', $uid, 'spot_price_request', (string)$requestId, ['customer_id'=>$customerId,'contact_id'=>$customerContactId,'type'=>$type,'dispatchers'=>array_keys($selected)]); } catch (Throwable) {}
    }

    public static function lockState(PDO $pdo, array $request): array {
        $uid = (int)(current_user_id() ?: 0);
        $lockedBy = (int)($request['locked_by'] ?? 0);
        $lockedAt = (string)($request['locked_at'] ?? '');
        $lockExpired = true;
        if ($lockedBy > 0 && $lockedAt !== '') { $lockExpired = (strtotime($lockedAt) < time() - 1800); }
        return ['uid'=>$uid, 'locked_by'=>$lockedBy, 'locked_at'=>$lockedAt, 'expired'=>$lockExpired, 'locked_by_other'=>($lockedBy > 0 && $lockedBy !== $uid && !$lockExpired)];
    }

    public static function acquireLock(PDO $pdo, int $requestId, array $request): array {
        $state = \App\Services\SpotPriceRequestService::lockState($pdo, $request);
        if ($state['uid'] > 0 && !$state['locked_by_other']) {
            $pdo->prepare('UPDATE spot_price_requests SET locked_by=:uid, locked_at=NOW(), status_code=IF(status_code="submitted","in_progress",status_code), updated_at=NOW(), updated_by=:uid2 WHERE id=:id')->execute([':uid'=>$state['uid'], ':uid2'=>$state['uid'], ':id'=>$requestId]);
            return \App\Services\SpotPriceRequestService::full($pdo, $requestId);
        }
        return $request;
    }

    public static function releaseLock(PDO $pdo, int $requestId, array $request): bool {
        $uid = (int)(current_user_id() ?: 0);
        if ($uid <= 0 || (int)($request['locked_by'] ?? 0) !== $uid) { return false; }
        $pdo->prepare('UPDATE spot_price_requests SET locked_by=NULL, locked_at=NULL, updated_by=:uid, updated_at=NOW() WHERE id=:id')->execute([':uid'=>$uid, ':id'=>$requestId]);
        try { Audit::log('spot.price_request.unlocked', $uid, 'spot_price_request', (string)$requestId, []); } catch (Throwable) {}
        return true;
    }

    public static function resolveInsertId(PDO $pdo, string $title, string $json, ?int $offerId, ?int $blockInstanceId, ?int $customerId, ?int $customerContactId): int {
        $requestId = 0;
        try { $requestId = (int)$pdo->lastInsertId(); } catch (Throwable) { $requestId = 0; }
        if ($requestId <= 0) {
            try { $requestId = (int)$pdo->query('SELECT LAST_INSERT_ID()')->fetchColumn(); } catch (Throwable) { $requestId = 0; }
        }
        if ($requestId > 0) {
            try {
                $chk = $pdo->prepare('SELECT id FROM spot_price_requests WHERE id=:id LIMIT 1');
                $chk->execute([':id'=>$requestId]);
                if ((int)$chk->fetchColumn() === $requestId) { return $requestId; }
            } catch (Throwable) {}
        }

        // Fallback für Server/Connectoren, bei denen PDO::lastInsertId() nicht zuverlässig ist.
        // Die Kombination aus Titel, JSON, Ersteller und kurzer Zeitspanne identifiziert den
        // gerade erzeugten Datensatz ausreichend robust für den direkten Redirect.
        try {
            $uid = (int)(current_user_id() ?: 0);
            $sql = 'SELECT id FROM spot_price_requests
                    WHERE title=:title
                      AND data_json=:data_json
                      AND COALESCE(offer_id,0)=:offer_id
                      AND COALESCE(block_instance_id,0)=:block_id
                      AND COALESCE(customer_id,0)=:customer_id
                      AND COALESCE(customer_contact_id,0)=:contact_id
                      AND COALESCE(created_by,0)=:uid
                      AND created_at >= DATE_SUB(NOW(), INTERVAL 2 MINUTE)
                    ORDER BY id DESC LIMIT 1';
            $st = $pdo->prepare($sql);
            $st->execute([
                ':title'=>$title,
                ':data_json'=>$json,
                ':offer_id'=>(int)($offerId ?: 0),
                ':block_id'=>(int)($blockInstanceId ?: 0),
                ':customer_id'=>(int)($customerId ?: 0),
                ':contact_id'=>(int)($customerContactId ?: 0),
                ':uid'=>$uid,
            ]);
            $requestId = (int)$st->fetchColumn();
        } catch (Throwable) { $requestId = 0; }
        return $requestId;
    }

    public static function nextManualId(PDO $pdo, string $table): int {
        try {
            $safeTable = str_replace('`', '``', $table);
            return max(1, (int)$pdo->query('SELECT COALESCE(MAX(id),0)+1 FROM `'.$safeTable.'`')->fetchColumn());
        } catch (Throwable) { return 1; }
    }

    public static function insertDispatcher(PDO $pdo, int $requestId, int $dispatcherUserId): void {
        if ($requestId <= 0 || $dispatcherUserId <= 0) { return; }
        try {
            $chk = $pdo->prepare('SELECT id FROM spot_price_request_dispatchers WHERE request_id=:rid AND user_id=:uid LIMIT 1');
            $chk->execute([':rid'=>$requestId, ':uid'=>$dispatcherUserId]);
            if ((int)$chk->fetchColumn() > 0) { return; }
        } catch (Throwable) {}

        $params = [':rid'=>$requestId, ':uid'=>$dispatcherUserId];
        if (\App\Services\SpotPriceRequestSchemaService::columnIsAutoIncrement($pdo, 'spot_price_request_dispatchers')) {
            try {
                $pdo->prepare('INSERT IGNORE INTO spot_price_request_dispatchers (request_id,user_id,created_at) VALUES (:rid,:uid,NOW())')->execute($params);
                return;
            } catch (Throwable $e) {
                error_log('spot dispatcher insert auto failed: '.$e->getMessage());
            }
        }

        // Fallback für Alt-Tabellen ohne AUTO_INCREMENT auf id.
        for ($i = 0; $i < 3; $i++) {
            $manualId = \App\Services\SpotPriceRequestService::nextManualId($pdo, 'spot_price_request_dispatchers') + $i;
            try {
                $pdo->prepare('INSERT IGNORE INTO spot_price_request_dispatchers (id,request_id,user_id,created_at) VALUES (:id,:rid,:uid,NOW())')->execute([':id'=>$manualId, ':rid'=>$requestId, ':uid'=>$dispatcherUserId]);
                return;
            } catch (Throwable $e) {
                error_log('spot dispatcher insert manual failed: '.$e->getMessage());
            }
        }
    }

    public static function delete(PDO $pdo, int $requestId): bool {
        \App\Services\SpotPriceRequestSchemaService::schemaEnsure($pdo);
        if ($requestId <= 0) { return false; }
        $r = \App\Services\SpotPriceRequestService::full($pdo, $requestId);
        if (!$r) { return false; }
        $uid = (int)(current_user_id() ?: 0);
        $pdo->beginTransaction();
        try {
            $pdo->prepare('DELETE FROM spot_price_request_dispatchers WHERE request_id=:id')->execute([':id'=>$requestId]);
            $del = $pdo->prepare('DELETE FROM spot_price_requests WHERE id=:id LIMIT 1');
            $del->execute([':id'=>$requestId]);
            $deleted = (int)$del->rowCount() > 0;
            $pdo->commit();
            if ($deleted) {
                try { Audit::log('spot.price_request.deleted', $uid, 'spot_price_request', (string)$requestId, ['title'=>(string)($r['title'] ?? ''), 'customer_id'=>(int)($r['customer_id'] ?? 0), 'offer_id'=>(int)($r['offer_id'] ?? 0)]); } catch (Throwable) {}
            }
            return $deleted;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
    }

    public static function create(PDO $pdo, ?int $offerId, ?int $blockInstanceId, array $payload, array $dispatcherUserIds, ?int $customerId = null, ?int $customerContactId = null, string $sourceCode = 'quick'): int {
        \App\Services\SpotPriceRequestSchemaService::schemaEnsure($pdo);
        $offerId = $offerId !== null && $offerId > 0 ? $offerId : null;
        $blockInstanceId = $blockInstanceId !== null && $blockInstanceId > 0 ? $blockInstanceId : null;
        $customerId = $customerId !== null && $customerId > 0 ? $customerId : null;
        $customerContactId = $customerContactId !== null && $customerContactId > 0 ? $customerContactId : null;
        if ($offerId !== null && $customerId === null) {
            try {
                $st = $pdo->prepare('SELECT customer_id FROM offers WHERE id=:id LIMIT 1');
                $st->execute([':id'=>$offerId]);
                $cid = (int)$st->fetchColumn();
                if ($cid > 0) { $customerId = $cid; }
            } catch (Throwable) {}
        }
        if ($customerId !== null && (!is_array($payload['load_securing'] ?? null) || !$payload['load_securing'])) {
            try {
                $payload['load_securing'] = \App\Services\LoadSecuringService::snapshot($pdo, $customerId, $offerId);
            } catch (Throwable $e) {
                error_log('Load securing snapshot for price request failed: '.$e->getMessage());
            }
        }
        $dispatcherUserIds = \App\Services\SpotPriceRequestService::filterDispatcherUserIds($pdo, $dispatcherUserIds);
        if (!$dispatcherUserIds) { throw new RuntimeException('Bitte mindestens einen User mit der Rolle Disponent auswählen.'); }
        $type = strtolower((string)($payload['type'] ?? 'ltl'));
        $type = \App\Services\SpotPriceRequestService::typeNormalize($type);
        $route = \App\Services\SpotPriceRequestService::routeLabel($payload);
        $titleParts = [\App\Services\SpotPriceRequestService::typeLabel($type).' Tagespreis'];
        if (trim(str_replace('→','',$route)) !== '') { $titleParts[] = $route; }
        if ($type === 'ftl' && trim(str_replace('→','',$route)) === '') { $titleParts[] = (string)($payload['trailer'] ?? 'Standard-Planentrailer'); }
        $title = trim(implode(' · ', array_filter($titleParts)));
        if ($title === '') { $title = 'Tagespreis-Preisanfrage'; }
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json === false) { throw new RuntimeException('Preisanfrage konnte nicht serialisiert werden.'); }

        $uid = (int)(current_user_id() ?: 0);
        $requestId = 0;
        // Paket C-II-b2: a request created in the tenant offer path belongs to the current tenant (NULL = previous path).
        $tenantAccess = \App\Tenancy\TenantPriceRequestAccess::current();
        $pdo->beginTransaction();
        try {
            $insertParams = [':offer_id'=>$offerId, ':block_id'=>$blockInstanceId, ':customer_id'=>$customerId, ':customer_contact_id'=>$customerContactId, ':type'=>$type, ':source_code'=>$sourceCode ?: 'quick', ':title'=>$title, ':data_json'=>$json, ':created_by'=>$uid, ':updated_by'=>$uid];
            if (\App\Services\SpotPriceRequestSchemaService::columnIsAutoIncrement($pdo, 'spot_price_requests')) {
                try {
                    $ins = $pdo->prepare('INSERT INTO spot_price_requests (offer_id,block_instance_id,customer_id,customer_contact_id,request_type,status_code,source_code,title,data_json,created_by,updated_by,created_at,updated_at) VALUES (:offer_id,:block_id,:customer_id,:customer_contact_id,:type,"submitted",:source_code,:title,:data_json,:created_by,:updated_by,NOW(),NOW())');
                    $ins->execute($insertParams);
                    $requestId = \App\Services\SpotPriceRequestService::resolveInsertId($pdo, $title, $json, $offerId, $blockInstanceId, $customerId, $customerContactId);
                } catch (Throwable $e) {
                    error_log('spot price request auto insert failed, retry manual id: '.$e->getMessage());
                    $requestId = 0;
                }
            }
            if ($requestId <= 0) {
                $requestId = \App\Services\SpotPriceRequestService::nextManualId($pdo, 'spot_price_requests');
                $manualParams = $insertParams + [':id'=>$requestId];
                $ins = $pdo->prepare('INSERT INTO spot_price_requests (id,offer_id,block_instance_id,customer_id,customer_contact_id,request_type,status_code,source_code,title,data_json,created_by,updated_by,created_at,updated_at) VALUES (:id,:offer_id,:block_id,:customer_id,:customer_contact_id,:type,"submitted",:source_code,:title,:data_json,:created_by,:updated_by,NOW(),NOW())');
                $ins->execute($manualParams);
            }
            if ($requestId <= 0) {
                throw new RuntimeException('Preisanfrage wurde gespeichert, die neue Datensatz-ID konnte aber nicht ermittelt werden. Bitte die Tabellenstruktur spot_price_requests prüfen.');
            }
            if ($tenantAccess) { $pdo->prepare('UPDATE spot_price_requests SET tenant_id=:tenant WHERE id=:id')->execute([':tenant'=>$tenantAccess->tenant(), ':id'=>$requestId]); }
            if (\App\Services\SpotPriceRequestService::payloadPricesComplete($payload)) {
                $pdo->prepare('UPDATE spot_price_requests SET status_code="answered", responded_by=:uid, responded_at=NOW(), updated_by=:uid2, updated_at=NOW() WHERE id=:id')->execute([':uid'=>$uid, ':uid2'=>$uid, ':id'=>$requestId]);
            }
            foreach ($dispatcherUserIds as $dispatcherUid) { \App\Services\SpotPriceRequestService::insertDispatcher($pdo, $requestId, (int)$dispatcherUid); }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }

        try {
            \App\Services\SpotPriceRequestService::sendMail($pdo, $requestId);
        } catch (Throwable $e) {
            error_log('spot price request mail send/status update failed after create #'.$requestId.': '.$e->getMessage());
        }
        try { Audit::log('spot.price_request.created', $uid, 'spot_price_request', (string)$requestId, ['offer_id'=>$offerId,'block_instance_id'=>$blockInstanceId,'customer_id'=>$customerId,'type'=>$type,'source'=>$sourceCode,'dispatchers'=>$dispatcherUserIds]); } catch (Throwable) {}
        return $requestId;
    }

    public static function sendMail(PDO $pdo, int $requestId): void {
        $st = $pdo->prepare('SELECT spr.*, o.offer_number, o.title AS offer_title, COALESCE(c_direct.name,c_offer.name) AS customer_name, u.name AS created_by_name FROM spot_price_requests spr LEFT JOIN offers o ON o.id=spr.offer_id LEFT JOIN customers c_offer ON c_offer.id=o.customer_id LEFT JOIN customers c_direct ON c_direct.id=spr.customer_id LEFT JOIN users u ON u.id=spr.created_by WHERE spr.id=:id LIMIT 1');
        $st->execute([':id'=>$requestId]); $r=$st->fetch(); if(!$r){return;}
        $r['tenant_id']=TenantMailTemplateStore::relatedTenant($pdo,$r);
        $payload = json_decode((string)($r['data_json'] ?? ''), true); if(!is_array($payload)){$payload=[];}
        $dst = $pdo->prepare('SELECT d.*, u.name, u.email FROM spot_price_request_dispatchers d JOIN users u ON u.id=d.user_id WHERE d.request_id=:id ORDER BY u.name');
        $dst->execute([':id'=>$requestId]); $dispatchers=$dst->fetchAll() ?: [];
        [$fromEmail,$fromName,$replyTo] = \App\Services\MailSenderService::context(Auth::user() ?: []);
        $bcc = trim((string)\App\Services\SettingsReader::offer($pdo, 'offer_mail_archive_bcc',''));
        $defaultSubject = 'Tagespreis-Preisanfrage {price_request.type} · {offer.number} {price_request.number}';
        $defaultBody = "Hallo,\n\nbitte prüfen Sie die folgende Tagespreis-Preisanfrage und speichern Sie Ihre eigene Preisantwort oder Ablehnung direkt im System.\n\n{price_request.summary}\n\nPreisantwort abgeben:\n{price_request.url}\n\nAblehnen:\n{price_request.reject_url}\n\nAndere Empfänger können unabhängig davon ebenfalls antworten oder ablehnen.\n\nFreundliche Grüße\n{user.name}";
        $subjectTemplate = \App\Services\SettingsReader::offer($pdo, 'spot_price_request_mail_subject', $defaultSubject, TenantMailTemplateStore::forRecord($pdo, $r));
        $bodyTemplate = \App\Services\SettingsReader::offer($pdo, 'spot_price_request_mail_body', $defaultBody, TenantMailTemplateStore::forRecord($pdo, $r));
        $subject = trim(MailEditorService::plainWithMap($subjectTemplate, \App\Services\SpotPriceRequestService::mailTemplateMap($r, $payload, Auth::user() ?: [])));
        if ($subject === '') { $subject = trim(PhoneClearLineService::replace($defaultSubject, \App\Services\SpotPriceRequestService::mailTemplateMap($r, $payload, Auth::user() ?: []))); }
        $body = \App\Services\MailBadgeService::withBadge(\App\Services\SpotPriceRequestRenderer::mailTemplateHtml($bodyTemplate, $r, $payload, Auth::user() ?: []), \App\Services\MailBadgeService::value('spot_price_request_mail_eyebrow', '', TenantMailTemplateStore::forRecord($pdo, $r), $pdo));
        $body = MailFooterService::attach($body, 'spot_price_request_mail', TenantMailTemplateStore::forRecord($pdo, $r), $pdo);
        $upd = $pdo->prepare('UPDATE spot_price_request_dispatchers SET mail_status=:status, mail_error=:error, sent_at=IF(:status_for_sent="sent",NOW(),sent_at) WHERE id=:id');
        foreach($dispatchers as $d){
            $to=trim((string)($d['email'] ?? '')); $status='failed'; $error='';
            if (!UserNotificationPreferenceService::allowsEmail($pdo,$to,'spot_price_request')) { continue; }
            try {
                if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Keine gültige E-Mail-Adresse beim Disponenten.'); }
                $sent = ($mailTenant = \App\Tenancy\TenantPriceRequestMail::tenantOf($pdo, $r)) !== null
                    ? \App\Tenancy\TenantPriceRequestMail::send($pdo, $mailTenant, $to, $subject, $body, Auth::user() ?: [])
                    : \App\Services\MailDeliveryService::text($to,$subject,$body,$fromEmail,$fromName,$replyTo,'',$bcc,true);
                if (!$sent) { throw new RuntimeException('Mail konnte nicht übergeben werden.'); }
                $status='sent';
            } catch (Throwable $e) { $error=$e->getMessage(); error_log('Spot price request mail failed: '.$error); }
            try {
                $upd->execute([':status'=>$status, ':status_for_sent'=>$status, ':error'=>$error, ':id'=>(int)$d['id']]);
            } catch (Throwable $e) {
                error_log('Spot price request mail-status update failed: '.$e->getMessage());
            }
        }
    }

    public static function full(PDO $pdo, int $requestId): array {
        \App\Services\SpotPriceRequestSchemaService::schemaEnsure($pdo);
        $st=$pdo->prepare('SELECT spr.*, o.offer_number, o.title AS offer_title, COALESCE(c_direct.name,c_offer.name) AS customer_name, cb.title AS block_title, u.name AS created_by_name, lu.name AS locked_by_name, ru.name AS responded_by_name FROM spot_price_requests spr LEFT JOIN offers o ON o.id=spr.offer_id LEFT JOIN customers c_offer ON c_offer.id=o.customer_id LEFT JOIN customers c_direct ON c_direct.id=spr.customer_id LEFT JOIN offer_block_instances cb ON cb.id=spr.block_instance_id LEFT JOIN users u ON u.id=spr.created_by LEFT JOIN users lu ON lu.id=spr.locked_by LEFT JOIN users ru ON ru.id=spr.responded_by WHERE spr.id=:id'.\App\Tenancy\TenantPriceRequestAccess::scope($pdo).' LIMIT 1');
        $st->execute([':id'=>$requestId]); $r=$st->fetch(); if(!$r){return [];}
        $r['payload'] = json_decode((string)($r['data_json'] ?? ''), true); if(!is_array($r['payload'])){$r['payload']=[];}
        $dst=$pdo->prepare('SELECT d.*, u.name, u.email FROM spot_price_request_dispatchers d JOIN users u ON u.id=d.user_id WHERE d.request_id=:id ORDER BY u.name');
        $dst->execute([':id'=>$requestId]); $r['dispatchers']=$dst->fetchAll() ?: [];
        return $r;
    }

    public static function toSpotRows(array $request): array {
        $payload = $request['payload'] ?? json_decode((string)($request['data_json'] ?? ''), true);
        if (!is_array($payload)) { $payload = []; }
        $type = strtolower((string)($payload['type'] ?? $request['request_type'] ?? 'ltl'));
        // Leistungszeitraum und Laufzeit werden im SPOT-Baustein als Kopfdaten gedruckt,
        // nicht als wiederholter Positionshinweis.
        $dateParts = [];
        $requestNote = trim((string)($payload['note'] ?? ''));
        $dispatcherNote = trim((string)($request['dispatcher_note'] ?? ''));
        $hasPayloadPrices = (bool)\App\Services\SpotPriceRequestService::payloadPriceItems($payload);
        $price = '';
        if (!$hasPayloadPrices) {
            $price = trim((string)($request['dispatcher_price'] ?? ''));
            if ($price === '') { $price = trim((string)($payload['price'] ?? '')); }
        }
        $rows = [];
        $relations = (array)($payload['relations'] ?? []);
        if (!$relations) {
            if ($type === 'ftl') {
                $relations = [[
                    'sender_countries' => (array)($payload['sender_countries'] ?? []),
                    'sender_country' => (string)($payload['sender_country'] ?? ''),
                    'sender_zip' => (string)($payload['sender_zip'] ?? ''),
                    'recipient_countries' => (array)($payload['recipient_countries'] ?? []),
                    'recipient_country' => (string)($payload['recipient_country'] ?? ''),
                    'recipient_zip' => (string)($payload['recipient_zip'] ?? ''),
                    'trailer' => (string)($payload['trailer'] ?? 'Standard-Planentrailer'),
                    'loading_type' => (string)($payload['loading_type'] ?? 'side'),
                    'loading_type_other' => (string)($payload['loading_type_other'] ?? ''),
                    'adr' => (string)($payload['adr'] ?? '0'),
                    'b2c' => (string)($payload['b2c'] ?? '0'),
                    'aviso' => (string)($payload['aviso'] ?? '0'),
                    'pallet_exchange' => (string)($payload['pallet_exchange'] ?? '0'),
                ]];
            } else {
                $positions = (array)($payload['positions'] ?? []);
                if (!$positions) {
                    $positions = [[
                        'quantity' => '1',
                        'loading_unit_code' => (string)($payload['loading_unit_code'] ?? ''),
                        'loading_unit_label' => (string)($payload['loading_unit'] ?? 'Teilladung/Stückgut / Colli'),
                        'dimensions' => (string)($payload['dimensions'] ?? ''),
                        'height_cm' => (string)($payload['height_cm'] ?? ''),
                        'weight_kg' => (string)($payload['weight_kg'] ?? ''),
                    ]];
                }
                $relations = [[
                    'sender_countries' => (array)($payload['sender_countries'] ?? []),
                    'sender_country' => (string)($payload['sender_country'] ?? ''),
                    'sender_zip' => (string)($payload['sender_zip'] ?? ''),
                    'recipient_countries' => (array)($payload['recipient_countries'] ?? []),
                    'recipient_country' => (string)($payload['recipient_country'] ?? ''),
                    'recipient_zip' => (string)($payload['recipient_zip'] ?? ''),
                    'positions' => $positions,
                    'adr' => (string)($payload['adr'] ?? '0'),
                    'b2c' => (string)($payload['b2c'] ?? '0'),
                    'aviso' => (string)($payload['aviso'] ?? '0'),
                    'tail_lift' => (string)($payload['tail_lift'] ?? '0'),
                ]];
            }
        }
        foreach ($relations as $relIndex => $rel) {
            if (!is_array($rel)) { continue; }
            $senderStops = \App\Services\SpotPriceRequestService::relationStops($rel, 'sender');
            $recipientStops = \App\Services\SpotPriceRequestService::relationStops($rel, 'recipient');
            $firstSender = \App\Services\SpotPriceRequestService::relationFirstStop($senderStops);
            $firstRecipient = \App\Services\SpotPriceRequestService::relationFirstStop($recipientStops);
            $route = \App\Services\SpotPriceRequestService::relationRouteLabel($rel);
            $relForOptions = $rel;
            $relForOptions['spot_type'] = $type;
            $flags = \App\Services\OfferFreightSpotService::relationOptionLines($relForOptions);
            // v1294: Der Angebot-/PDF-Baustein kennt Relation und Tagespreis-Art bereits über strukturierte Felder.
            // Diese Werte werden deshalb nicht zusätzlich in die Positionsbeschreibung geschrieben.
            // Der Kommentar der Disposition ist eine interne Arbeitsnotiz und darf nicht im Kunden-PDF erscheinen.
            $baseDesc = [];
            if ($dateParts) { $baseDesc[] = implode(' · ', $dateParts); }
            // Optionsangaben nicht in die Beschreibung schreiben: ADR/B2C/Aviso/Ladebordwand
            // werden im PDF aus den strukturierten Feldern genau einmal erzeugt.
            if ($requestNote !== '') { $baseDesc[] = 'Info: '.$requestNote; }
            if ($type === 'ftl') {
                $loadingType = \App\Services\FreightLoadingTypeService::label((string)($rel['loading_type'] ?? 'side'), (string)($rel['loading_type_other'] ?? ''));
                $desc = $baseDesc;
                $desc[] = 'Beladung: '.$loadingType;
                $rowPrice = trim((string)($rel['price'] ?? ''));
                if ($rowPrice === '') { $rowPrice = $price; }
                $rows[] = [
                    'spot_type' => 'ftl',
                    'relation_uid' => 'ftl-'.(string)$relIndex,
                    'sender_stops' => $senderStops,
                    'recipient_stops' => $recipientStops,
                    'sender_country' => $firstSender['country'],
                    'sender_zip' => $firstSender['zip'],
                    'recipient_country' => $firstRecipient['country'],
                    'recipient_zip' => $firstRecipient['zip'],
                    'quantity' => trim((string)($rel['quantity'] ?? '')) ?: '1',
                    'loading_unit_code' => '',
                    'loading_unit_label' => trim((string)($rel['trailer'] ?? 'Standard-Planentrailer')) ?: 'Standard-Planentrailer',
                    'loading_type' => \App\Services\FreightLoadingTypeService::normalize((string)($rel['loading_type'] ?? 'side')),
                    'loading_type_other' => trim((string)($rel['loading_type_other'] ?? '')),
                    'dimensions' => '',
                    'weight_kg' => '',
                    'pallet_height_cm' => '',
                    'description' => implode("\n", array_filter($desc)),
                    'price' => $rowPrice,
                    'adr' => \App\Services\OfferFreightSpotService::boolValue($rel['adr'] ?? '0') ? '1' : '0',
                    'b2c' => \App\Services\OfferFreightSpotService::boolValue($rel['b2c'] ?? '0') ? '1' : '0',
                    'aviso' => \App\Services\OfferFreightSpotService::boolValue($rel['aviso'] ?? '0') ? '1' : '0',
                    'tail_lift' => '0',
                    'pallet_exchange' => \App\Services\OfferFreightSpotService::boolValue($rel['pallet_exchange'] ?? '0') ? '1' : '0',
                ];
                continue;
            }
            $positions = (array)($rel['positions'] ?? []);
            if (!$positions) { $positions = [['quantity'=>'1','loading_unit_code'=>'','loading_unit_label'=>'Teilladung/Stückgut / Colli','dimensions'=>'','height_cm'=>'','weight_kg'=>'']]; }
            foreach ($positions as $pos) {
                if (!is_array($pos)) { continue; }
                $desc = $baseDesc;
                $rowPrice = trim((string)($pos['price'] ?? ''));
                if ($rowPrice === '') { $rowPrice = trim((string)($rel['price'] ?? '')); }
                if ($rowPrice === '') { $rowPrice = $price; }
                $rows[] = [
                    'spot_type' => $type === 'piecegut' ? 'piecegut' : 'ltl',
                    'relation_uid' => ($type === 'piecegut' ? 'piecegut-' : 'ltl-').(string)$relIndex,
                    'sender_stops' => $senderStops,
                    'recipient_stops' => $recipientStops,
                    'sender_country' => $firstSender['country'],
                    'sender_zip' => $firstSender['zip'],
                    'recipient_country' => $firstRecipient['country'],
                    'recipient_zip' => $firstRecipient['zip'],
                    'quantity' => trim((string)($pos['quantity'] ?? '1')) ?: '1',
                    'loading_unit_code' => trim((string)($pos['loading_unit_code'] ?? '')),
                    'loading_unit_label' => trim((string)($pos['loading_unit_label'] ?? '')) ?: (trim((string)($pos['loading_unit_code'] ?? '')) ?: ($type === 'piecegut' ? 'Stückgut / Colli' : 'Teilladung / Colli')),
                    'dimensions' => trim((string)($pos['dimensions'] ?? '')),
                    'weight_kg' => trim((string)($pos['weight_kg'] ?? '')),
                    'pallet_height_cm' => trim((string)($pos['height_cm'] ?? '')),
                    'description' => implode("\n", array_filter($desc)),
                    'price' => $rowPrice,
                    'adr' => \App\Services\OfferFreightSpotService::boolValue($rel['adr'] ?? '0') ? '1' : '0',
                    'b2c' => \App\Services\OfferFreightSpotService::boolValue($rel['b2c'] ?? '0') ? '1' : '0',
                    'aviso' => \App\Services\OfferFreightSpotService::boolValue($rel['aviso'] ?? '0') ? '1' : '0',
                    'tail_lift' => \App\Services\OfferFreightSpotService::boolValue($rel['tail_lift'] ?? '0') ? '1' : '0',
                    'pallet_exchange' => '0',
                ];
            }
        }
        return $rows ?: [\App\Services\OfferFreightSpotService::emptyRow()];
    }

    public static function toSpotRow(array $request): array {
        $rows = \App\Services\SpotPriceRequestService::toSpotRows($request);
        return $rows[0] ?? \App\Services\OfferFreightSpotService::emptyRow();
    }

    public static function takeoverRows(array $request): array {
        $payload = $request['payload'] ?? json_decode((string)($request['data_json'] ?? ''), true);
        if (!is_array($payload)) { $payload = []; }
        $hasIndividualPrices = (bool)\App\Services\SpotPriceRequestService::payloadPriceItems($payload);
        $rows = \App\Services\SpotPriceRequestService::toSpotRows($request);
        if (!$rows) { return []; }

        // v1293: "Werte übernehmen" bedeutet Transport-/Positionswerte übernehmen.
        // Fehlende Preise blockieren die Übernahme nicht mehr; sie bleiben im Angebot leer und können dort geprüft/ergänzt werden.
        // Legacy-Schutz bleibt aber wichtig: ein alter Gesamtpreis darf bei mehreren Zeilen nicht auf jede Position verteilt werden.
        $dispatcherPrice = trim((string)($request['dispatcher_price'] ?? ''));
        if (!$hasIndividualPrices && $dispatcherPrice !== '' && count($rows) > 1) {
            foreach ($rows as &$legacyRow) {
                if (is_array($legacyRow)) { $legacyRow['price'] = ''; }
            }
            unset($legacyRow);
        }

        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) { continue; }
            $row = \App\Services\OfferFreightSpotService::normalizeRows([$row])[0] ?? [];
            if (!$row) { continue; }
            $meaningful = trim(implode('', [
                \App\Services\SpotPriceRequestService::stopsCompactLabel((array)($row['sender_stops'] ?? [])),
                \App\Services\SpotPriceRequestService::stopsCompactLabel((array)($row['recipient_stops'] ?? [])),
                (string)($row['sender_zip'] ?? ''),
                (string)($row['recipient_zip'] ?? ''),
                (string)($row['loading_unit_code'] ?? ''),
                (string)($row['loading_unit_label'] ?? ''),
                (string)($row['weight_kg'] ?? ''),
                (string)($row['pallet_height_cm'] ?? ''),
                (string)($row['description'] ?? ''),
                (string)($row['price'] ?? ''),
            ])) !== '';
            if ($meaningful) { $out[] = $row; }
        }
        return SpotPriceOfferTransferService::packageRows($out, $request);
    }

    public static function takeoverReady(array $request): bool {
        return count(\App\Services\SpotPriceRequestService::takeoverRows($request)) > 0;
    }

    public static function applyToBlock(PDO $pdo, int $offerId, int $blockInstanceId, int $requestId, array $post = []): array {
        \App\Services\SpotPriceRequestSchemaService::schemaEnsure($pdo);
        if ($offerId <= 0 || $blockInstanceId <= 0) { return ['ok'=>false, 'error'=>'invalid_target']; }
        if ($requestId <= 0) { return ['ok'=>false, 'error'=>'no_selection']; }
        $r = \App\Services\SpotPriceRequestService::full($pdo, $requestId);
        if (!$r) { return ['ok'=>false, 'error'=>'missing']; }
        $answerUserId = (int)($post['response_user_id'] ?? 0);
        if ($answerUserId > 0) {
            try { $r = SpotPriceOfferTransferService::select($r, $answerUserId); }
            catch (\InvalidArgumentException) { return ['ok'=>false, 'error'=>'response_unavailable']; }
        }
        if (!\App\Services\SpotPriceRequestService::takeoverReady($r)) { return ['ok'=>false, 'error'=>'not_ready']; }
        $dispatcherUserId = $answerUserId > 0 ? $answerUserId : \App\Services\SpotPriceRequestService::responsibleDispatcherUserId($r);

        $bst = $pdo->prepare('SELECT data_json FROM offer_block_instances WHERE id=:id AND offer_id=:offer_id LIMIT 1');
        $bst->execute([':id'=>$blockInstanceId, ':offer_id'=>$offerId]);
        $raw = $bst->fetchColumn();
        if ($raw === false) { return ['ok'=>false, 'error'=>'block_missing']; }

        $data = json_decode((string)$raw, true);
        if (!is_array($data)) { $data = []; }

        $hasPostedSpotRows = isset($post['spot_quantity'])
            || isset($post['spot_ltl_relations_marker'])
            || isset($post['spot_ftl_relations_marker'])
            || isset($post['spot_ltl_relations'])
            || isset($post['spot_ftl_relations'])
            || isset($post['spot_other_rows']);

        if ($hasPostedSpotRows) {
            // Preserve unsaved direct values before appending the selected request rows.
            $data['spot_rows'] = \App\Services\OfferFreightSpotService::rowsFromPost($post, \App\Services\LoadEquipmentCatalogService::labels($pdo));
        }
        if (array_key_exists('spot_service_date_from', $post)) { $data['spot_service_date_from'] = trim((string)$post['spot_service_date_from']); }
        if (array_key_exists('spot_service_date_to', $post)) { $data['spot_service_date_to'] = trim((string)$post['spot_service_date_to']); }
        if (array_key_exists('spot_service_description', $post)) { $data['spot_service_description'] = trim((string)$post['spot_service_description']); }

        $rows = \App\Services\OfferFreightSpotService::filterBusinessRows(\App\Services\OfferFreightSpotService::normalizeRows($data['spot_rows'] ?? []));
        $takeoverRows = \App\Services\SpotPriceRequestService::takeoverRows($r);
        if (!$takeoverRows) { return ['ok'=>false, 'error'=>'not_ready']; }
        foreach ($takeoverRows as $spotRow) { $rows[] = $spotRow; }

        $data['editor'] = 'freight_spot';
        $data['spot_rows'] = $rows;
        $data['spot_dispatcher_user_id'] = $dispatcherUserId;
        $data['spot_dispatcher_source'] = $dispatcherUserId > 0 ? 'price_request' : '';
        $data['spot_price_request_id'] = $requestId;
        if (empty($data['spot_service_date_from']) && !empty($r['payload']['loading_date_from'])) { $data['spot_service_date_from'] = (string)$r['payload']['loading_date_from']; }
        if (empty($data['spot_service_date_to']) && !empty($r['payload']['loading_date_to'])) { $data['spot_service_date_to'] = (string)$r['payload']['loading_date_to']; }
        if (empty($data['spot_transit_time']) && !empty($r['payload']['transit_time'])) { $data['spot_transit_time'] = (string)$r['payload']['transit_time']; }
        if (empty($data['spot_service_description'])) { $data['spot_service_description'] = 'Übernommen aus Tagespreis-Preisanfrage #'.$requestId; }

        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        $set = 'data_json=:json, updated_at=NOW()';
        $params = [':json'=>$json, ':id'=>$blockInstanceId, ':offer_id'=>$offerId];
        if (array_key_exists('content', $post)) { $set = 'content=:content, '.$set; $params[':content'] = trim((string)$post['content']); }
        $pdo->prepare('UPDATE offer_block_instances SET '.$set.' WHERE id=:id AND offer_id=:offer_id')->execute($params);
        \App\Services\OfferSpotDispatcherService::save($pdo, $offerId, $dispatcherUserId);

        try {
            $pdo->prepare('UPDATE spot_price_requests SET offer_id=COALESCE(offer_id,:offer_id), block_instance_id=COALESCE(block_instance_id,:block_id), status_code=IF(status_code="answered","answered",status_code), updated_by=:uid, updated_at=NOW() WHERE id=:id')
                ->execute([':offer_id'=>$offerId, ':block_id'=>$blockInstanceId, ':uid'=>current_user_id(), ':id'=>$requestId]);
        } catch (Throwable $e) { error_log('spot request block link update failed: '.$e->getMessage()); }
        try { Audit::log('spot.price_request.applied_to_block', current_user_id(), 'offer', (string)$offerId, ['request_id'=>$requestId,'block_instance_id'=>$blockInstanceId]); } catch (Throwable) {}
        return ['ok'=>true, 'error'=>'', 'rows'=>count($takeoverRows)];
    }

    public static function applyRedirectUrl(int $offerId, int $blockInstanceId, array $result, int $requestId): string {
        $base = '/system/offers/block-edit?offer_id='.$offerId.'&id='.$blockInstanceId;
        if (!empty($result['ok'])) { return $base.'&spot_request_taken='.$requestId; }
        $err = preg_replace('/[^a-z0-9_\-]/i', '', (string)($result['error'] ?? 'failed')) ?: 'failed';
        return $base.'&spot_takeover_error='.$err;
    }

    public static function offerBlockOptions(PDO $pdo, ?int $offerId = null): array {
        \App\Services\SpotPriceRequestSchemaService::schemaEnsure($pdo);
        // v1282: Im Spot-Baustein sollen bestehende Schnell-Preisanfragen sichtbar sein.
        // Übernehmbar sind nur Datensätze mit Gesamtpreis oder Positionspreis; offene Datensätze werden als Hinweis angezeigt.
        $where = ['spr.status_code <> "cancelled"'.\App\Tenancy\TenantPriceRequestAccess::scope($pdo)];
        $params = [];
        $customerId = 0;
        if ($offerId !== null && $offerId > 0) {
            try {
                $ost = $pdo->prepare('SELECT customer_id FROM offers WHERE id=:id LIMIT 1');
                $ost->execute([':id'=>$offerId]);
                $customerId = (int)$ost->fetchColumn();
            } catch (Throwable) { $customerId = 0; }
            // Relevanz, aber nicht zu eng: freie Preisanfragen, dem Angebot zugeordnete und Kunden-Anfragen anzeigen.
            if ($customerId > 0) {
                $where[] = '(spr.offer_id IS NULL OR spr.offer_id=:offer_id OR spr.customer_id IS NULL OR spr.customer_id=:customer_id)';
                $params[':offer_id'] = $offerId;
                $params[':customer_id'] = $customerId;
            } else {
                $where[] = '(spr.offer_id IS NULL OR spr.offer_id=:offer_id)';
                $params[':offer_id'] = $offerId;
            }
        }
        $sql = 'SELECT spr.*, o.offer_number, o.title AS offer_title, COALESCE(c_direct.name,c_offer.name) AS customer_name FROM spot_price_requests spr LEFT JOIN offers o ON o.id=spr.offer_id LEFT JOIN customers c_offer ON c_offer.id=o.customer_id LEFT JOIN customers c_direct ON c_direct.id=spr.customer_id WHERE '.implode(' AND ', $where).' ORDER BY CASE WHEN TRIM(COALESCE(spr.dispatcher_price,"")) <> "" THEN 0 ELSE 1 END, spr.responded_at DESC, spr.updated_at DESC, spr.created_at DESC, spr.id DESC LIMIT 100';
        try { $st = $pdo->prepare($sql); $st->execute($params); return $st->fetchAll() ?: []; } catch (Throwable $e) { error_log('spot takeover options failed: '.$e->getMessage()); return []; }
    }

    public static function takeoverRowCount(array $request): int {
        try { return count(\App\Services\SpotPriceRequestService::takeoverRows($request)); } catch (Throwable) { return 0; }
    }

    public static function takeoverLabel(array $request): string {
        $payload = json_decode((string)($request['data_json'] ?? ''), true);
        if (!is_array($payload)) { $payload = []; }
        $route = trim(\App\Services\SpotPriceRequestService::routeLabel($payload));
        $price = \App\Services\SpotPriceRequestService::priceSummary($request);
        $customer = trim((string)($request['customer_name'] ?? ''));
        $parts = ['#'.(int)($request['id'] ?? 0), \App\Services\SpotPriceRequestService::typeLabel((string)($request['request_type'] ?? 'ltl'))];
        if ($route !== '') { $parts[] = $route; }
        if ($price !== '') { $parts[] = 'Preis: '.$price; }
        if ($customer !== '') { $parts[] = $customer; }
        return implode(' · ', array_filter($parts, static fn($v) => trim((string)$v) !== ''));
    }
}
