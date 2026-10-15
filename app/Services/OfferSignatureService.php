<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;
use Throwable;

final class OfferSignatureService
{
    public static function contactValue(?array $contact, string $field): string {
        if (!$contact) {
            return '';
        }
        if ($field === 'salutation') {
            $value = trim((string)($contact['salutation'] ?? ''));
            return mb_strtoupper(mb_substr($value, 0, 1, 'UTF-8'), 'UTF-8').mb_substr($value, 1, null, 'UTF-8');
        }
        if ($field === 'phone') {
            return (string)(($contact['phone'] ?? '') ?: ($contact['mobile'] ?? ''));
        }
        if ($field === 'role_title') {
            // Funktionsvariablen verwenden das gepflegte Funktionsfeld; Altstände
            // ohne dieses Feld behalten ihren bisherigen Wert. Bewusst leer bleibt leer.
            return (string)($contact['function_title'] ?? $contact['role_title'] ?? '');
        }
        if ($field === 'department') {
            // v142: Abteilung/Rolle wie Innendienst/Kundenbetreuer bewusst nicht mehr ausgeben.
            return '';
        }
        return (string)($contact[$field] ?? '');
    }

    public static function contactMobileOrPhone(?array $contact): string {
        $mobile = (string)($contact['mobile'] ?? '');
        if (trim($mobile) !== '') {
            return $mobile;
        }
        $phone = (string)($contact['phone'] ?? '');
        return trim($phone) !== '' ? $phone : '';
    }

    public static function contactForRole(?int $offerId, string $role, ?int $userId): ?array {
        if (!in_array($role, ['processor', 'sales'], true)) {
            return null;
        }

        // v1300: Signaturvariablen sind eine bewusste Ausgabe im Text-/Mail-/PDF-Kontext.
        // Sie duerfen daher nicht an show_on_pdf/show_on_offer des Kontaktbausteins haengen.
        // Andernfalls bleibt {wenzel.signatur.innendienst} leer, wenn der Ansprechpartner zwar
        // im Angebot gewaehlt, aber im separaten Kontaktbaustein nicht angedruckt werden soll.
        $contact = \App\Services\OfferContactAssignmentService::contactByRole($offerId, $role);
        if ($contact) {
            return $contact;
        }

        // Fallback fuer Altstaende ohne Assignment-Hilfsfunktion bzw. fuer unveraenderte Angebote.
        $contact = \App\Services\OfferContactAssignmentService::visibleContactByRole($offerId, $role);
        if ($contact) {
            return $contact;
        }

        // Die Kundenbetreuer-Signatur darf bei Angeboten ohne Kundenbetreuer nicht leer
        // bleiben. In diesem Fall wird dieselbe zentrale Innendienst-Auflösung samt
        // Verfasser-Fallback verwendet.
        if ($role === 'sales') {
            return self::contactForRole($offerId, 'processor', $userId);
        }

        // Ohne expliziten Innendienst wird der Verfasser nicht nur für die Ausgabe
        // verwendet, sondern zugleich verbindlich am Angebot hinterlegt.
        return $role === 'processor' ? \App\Services\OfferContactAssignmentService::ensureAuthorProcessor($offerId, $userId) : null;
    }

    public static function preserveLines(string $signature): string {
        $signature = trim($signature);
        if ($signature === '') { return ''; }

        if (function_exists('editorjs_is_json') && editorjs_is_json($signature)) {
            $data = json_decode($signature, true);
            if (is_array($data) && isset($data['blocks']) && is_array($data['blocks'])) {
                $parts = [];
                foreach ($data['blocks'] as $block) {
                    if (!is_array($block)) { continue; }
                    $type = (string)($block['type'] ?? 'paragraph');
                    $d = is_array($block['data'] ?? null) ? $block['data'] : [];
                    if ($type === 'list' && isset($d['items']) && is_array($d['items'])) {
                        foreach ($d['items'] as $item) {
                            $txt = is_array($item) ? (string)($item['content'] ?? $item['text'] ?? '') : (string)$item;
                            $txt = self::preserveLines($txt);
                            if ($txt !== '') { $parts[] = '• ' . $txt; }
                        }
                        continue;
                    }
                    $txt = (string)($d['text'] ?? '');
                    $txt = self::preserveLines($txt);
                    if ($txt !== '') { $parts[] = $txt; }
                }
                $text = trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $parts)) ?? implode("\n", $parts));
                return method_exists(self::class, 'normalizeText') ? self::normalizeText($text) : $text;
            }
        }

        $text = html_entity_decode($signature, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(["\xC2\xA0", '&nbsp;'], ' ', $text);
        $text = preg_replace('~<\s*br\s*/?\s*>~i', "\n", $text) ?? $text;
        $text = preg_replace('~</\s*(p|div|li|tr|h[1-6])\s*>~i', "\n", $text) ?? $text;
        $text = strip_tags($text);
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $lines = array_map(static function (string $line): string {
            $line = preg_replace('/[ \t]+/u', ' ', $line) ?? $line;
            return trim($line);
        }, explode("\n", $text));
        $text = implode("\n", $lines);
        $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;
        if (method_exists(self::class, 'normalizeText')) {
            $text = self::normalizeText($text);
        }
        return trim($text);
    }

    public static function normalizeText(string $text): string {
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace_callback('/\[([^\]]+)\]\(([^)]+)\)/', static function(array $match): string {
            $label = trim((string)$match[1]);
            $url = trim((string)$match[2], " \t\n\r\0\x0B\"");
            if (preg_match('~^https?://[^/]+/"(mailto:[^"]+)/"?$~i', $url, $mailMatch)) {
                $url = $mailMatch[1];
            } elseif (preg_match('~^https?://[^/]+/"(https?://[^"]+)/"?$~i', $url, $urlMatch)) {
                $url = $urlMatch[1];
            }
            if (stripos($url, 'mailto:') === 0) {
                return substr($url, 7) ?: $label;
            }
            return $label !== '' ? $label : $url;
        }, $text) ?? $text;
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $lines = array_map(static fn(string $line): string => rtrim($line), explode("\n", $text));
        return trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)) ?? implode("\n", $lines));
    }

    public static function userPlain(array $user): string {
        return self::preserveLines((string)($user['signature_text'] ?? ''));
    }

    public static function effectiveUserPlain(array $user, ?int $userId): string {
        $direct = self::userPlain($user);
        if ($direct !== '') { return $direct; }

        $userId = (int)($user['id'] ?? $userId ?? 0);
        $userEmail = trim((string)($user['email'] ?? ''));

        try {
            $pdo = Database::pdo();
            if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'users')) { return ''; }
            if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'users') && !\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'users', 'signature_text')) {
                try { $pdo->exec("ALTER TABLE users ADD COLUMN signature_text TEXT NULL AFTER name"); } catch (Throwable) {}
            }

            static $cache = [];
            $cacheKey = $userId > 0 ? 'id:'.$userId : 'mail:'.mb_strtolower($userEmail);
            if (array_key_exists($cacheKey, $cache)) { return $cache[$cacheKey]; }

            $row = [];
            if ($userId > 0) {
                $cols = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'users', 'wenzel_contact_id') ? 'id, name, email, signature_text, wenzel_contact_id' : 'id, name, email, signature_text, NULL AS wenzel_contact_id';
                $stmt = $pdo->prepare('SELECT '.$cols.' FROM users WHERE id=:id LIMIT 1');
                $stmt->execute([':id' => $userId]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            }
            if (!$row && $userEmail !== '') {
                $cols = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'users', 'wenzel_contact_id') ? 'id, name, email, signature_text, wenzel_contact_id' : 'id, name, email, signature_text, NULL AS wenzel_contact_id';
                $stmt = $pdo->prepare('SELECT '.$cols.' FROM users WHERE LOWER(TRIM(email))=LOWER(TRIM(:email)) LIMIT 1');
                $stmt->execute([':email' => $userEmail]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            }

            if ($row) {
                $fromUser = self::userPlain($row);
                if ($fromUser !== '') { return $cache[$cacheKey] = $fromUser; }
                $userEmail = trim((string)($row['email'] ?? $userEmail));

                $contactId = (int)($row['wenzel_contact_id'] ?? 0);
                if ($contactId > 0 && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contacts') && \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'wenzel_contacts', 'signature_text')) {
                    $stmt = $pdo->prepare("SELECT signature_text FROM wenzel_contacts WHERE id=:id AND signature_text IS NOT NULL AND TRIM(signature_text)<>'' LIMIT 1");
                    $stmt->execute([':id' => $contactId]);
                    $sig = self::userPlain(['signature_text' => (string)($stmt->fetchColumn() ?: '')]);
                    if ($sig !== '') { return $cache[$cacheKey] = $sig; }
                }
            }

            if ($userEmail !== '' && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contacts') && \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'wenzel_contacts', 'signature_text')) {
                $stmt = $pdo->prepare("SELECT signature_text FROM wenzel_contacts WHERE LOWER(TRIM(email))=LOWER(TRIM(:email)) AND signature_text IS NOT NULL AND TRIM(signature_text)<>'' ORDER BY name LIMIT 1");
                $stmt->execute([':email' => $userEmail]);
                $sig = self::userPlain(['signature_text' => (string)($stmt->fetchColumn() ?: '')]);
                if ($sig !== '') { return $cache[$cacheKey] = $sig; }
            }

            return $cache[$cacheKey] = '';
        } catch (Throwable) {
            return '';
        }
    }

    public static function linkedUserPlain(?array $contact): string {
        if (!$contact) { return ''; }
        $contactId = (int)($contact['id'] ?? 0);
        if ($contactId <= 0) { return ''; }
        try {
            $pdo = Database::pdo();
            if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'users') || !\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'users', 'wenzel_contact_id') || !\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'users', 'signature_text')) { return ''; }
            static $cache = [];
            if (array_key_exists($contactId, $cache)) { return $cache[$contactId]; }
            $stmt = $pdo->prepare("SELECT id, name, email, signature_text, status FROM users WHERE wenzel_contact_id=:contact_id AND signature_text IS NOT NULL AND TRIM(signature_text)<>'' ORDER BY FIELD(status,'active','invited','locked','disabled'), name LIMIT 1");
            $stmt->execute([':contact_id'=>$contactId]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $cache[$contactId] = $user ? self::userPlain($user) : '';
            return $cache[$contactId];
        } catch (Throwable) {
            return '';
        }
    }

    public static function effectiveContactPlain(?array $contact): string {
        if ($contact && (int)($contact['id']??0)>0 && \App\Tenancy\TenantContactScope::enabled(Database::pdo())) return \App\Tenancy\TenantContactSignature::text(Database::pdo(),(int)$contact['id']);
        $userSignature = self::linkedUserPlain($contact);
        if ($userSignature !== '') { return $userSignature; }
        return self::userPlain(['signature_text' => (string)($contact['signature_text'] ?? '')]);
    }

    public static function visibleContacts(?int $offerId = null): array {
        $processor = \App\Services\OfferContactAssignmentService::visibleContactByRole($offerId, 'processor');
        $sales = \App\Services\OfferContactAssignmentService::visibleContactByRole($offerId, 'sales');

        $contacts = [];
        if ($processor) { $contacts[] = ['label' => 'Innendienst', 'contact' => $processor]; }
        if ($sales && (!$processor || (int)($sales['id'] ?? 0) !== (int)($processor['id'] ?? 0))) {
            $contacts[] = ['label' => 'Kundenbetreuer', 'contact' => $sales];
        }
        if (!$contacts) {
            $default = \App\Services\OfferContactDefaultService::defaultContact($offerId);
            if ($default) { $contacts[] = ['label' => 'Ansprechpartner', 'contact' => $default]; }
        }

        return $contacts;
    }
}
