<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/** Read-only projection of public business contact data; no user or customer data. */
final class SignatureContactService
{
    public const TOOL_VERSION = '1.2.1';

    public function __construct(private readonly PDO $pdo) {}

    public static function companyWebsite(?PDO $pdo): string
    {
        $company = json_decode(SettingsReader::offer($pdo, 'wenzel_company_contact_central_json', '{}'), true);
        $website = is_array($company) ? ($company['website'] ?? '') : '';
        return is_string($website) ? self::website(trim($website)) : '';
    }

    public static function linkEmail(array $contact): string
    {
        return trim((string)($contact['email_secondary'] ?? '')) ?: trim((string)($contact['email'] ?? ''));
    }

    public static function publicUrl(string $email): string
    {
        return 'https://signatur.wenzel-logistics.eu/'.str_replace('%40', '@', rawurlencode($email));
    }

    public static function emailFromPath(string $uri): ?string
    {
        $path = parse_url($uri, PHP_URL_PATH);
        if (!is_string($path) || !str_starts_with($path, '/')) { return null; }
        $email = rawurldecode(substr($path, 1));
        if (strlen($email) > 254 || str_contains($email, '/') || str_contains($email, '\\')
            || preg_match('/[\x00-\x20\x7f]/', $email)
            || !filter_var($email, FILTER_VALIDATE_EMAIL)) { return null; }
        return $email;
    }

    public function find(string $email): ?array
    {
        $columns = DatabaseSchema::columns($this->pdo, 'wenzel_contacts');
        $allowed = ['id','name','first_name','last_name','salutation','role_title','function_title',
            'email','email_secondary','phone','mobile','photo_path'];
        $select = array_values(array_intersect($allowed, array_keys($columns)));
        $match = 'LOWER(email)=LOWER(:email)';
        $params = [':email'=>$email];
        if (isset($columns['email_secondary'])) {
            $match .= ' OR LOWER(email_secondary)=LOWER(:email_secondary)';
            $params[':email_secondary'] = $email;
        }
        $sql = 'SELECT '.implode(',', $select).' FROM wenzel_contacts wc WHERE ('.$match.') AND is_active=1'.\App\Tenancy\TenantContactScope::optionPredicate($this->pdo);
        if (isset($columns['deleted_at'])) { $sql .= ' AND deleted_at IS NULL'; }
        $stmt = $this->pdo->prepare($sql.' LIMIT 2');
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        // Ambiguous addresses must not silently export another person's data.
        if (count($rows) !== 1) { return null; }
        $contact = array_merge(array_fill_keys($allowed, ''), $rows[0]);
        $salutation = trim((string)$contact['salutation']);
        $contact['salutation'] = mb_strtoupper(mb_substr($salutation, 0, 1, 'UTF-8'), 'UTF-8')
            .mb_substr($salutation, 1, null, 'UTF-8');
        $raw = SettingsReader::offer($this->pdo, 'wenzel_company_contact_central_json', '{}');
        $company = json_decode($raw, true);
        $company = is_array($company) ? $company : [];
        foreach (['company_name','street','zip','city','country','website'] as $key) {
            $contact[$key] = is_scalar($company[$key] ?? null) ? trim((string)$company[$key]) : '';
        }
        $contact['company_name'] = $contact['company_name'] ?: 'Wenzel Logistics GmbH';
        $contact['website'] = self::website($contact['website']);
        $contact['name'] = trim((string)($contact['name'] ?? ''))
            ?: trim(($contact['first_name'] ?? '').' '.($contact['last_name'] ?? ''));
        $contact['name'] = $contact['name'] ?: (string)$contact['email'];
        return $contact;
    }

    public static function website(string $value): string
    {
        if ($value === '' || preg_match('/[\x00-\x20\x7f<>"\'\\\\]/', $value)
            || (preg_match('/^[a-z][a-z0-9+.-]*:/i', $value) && !preg_match('~^https?://~i', $value))) { return ''; }
        if (!str_contains($value, '://')) { $value = 'https://'.$value; }
        return filter_var($value, FILTER_VALIDATE_URL)
            && in_array(strtolower((string)parse_url($value, PHP_URL_SCHEME)), ['https','http'], true) ? $value : '';
    }

    /** Local portraits only; SVGs are sanitized again before public output. */
    public static function portrait(array $contact, ?string $projectRoot = null): ?array
    {
        $projectRoot ??= dirname(__DIR__, 2);
        $relative = (string)($contact['photo_path'] ?? '');
        if ($relative === '' || str_contains($relative, "\0")) { return null; }
        $root = realpath($projectRoot.'/storage/contacts');
        $file = realpath($projectRoot.'/'.$relative);
        if (!$root || !$file || !str_starts_with($file, $root.DIRECTORY_SEPARATOR)
            || !is_file($file) || !is_readable($file) || filesize($file) > 5 * 1024 * 1024) { return null; }
        if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'svg') {
            try { return ['mime'=>'image/svg+xml', 'bytes'=>SvgSanitizer::sanitizeFile($file)]; }
            catch (\Throwable) { return null; }
        }
        $info = @getimagesize($file);
        $mime = $info['mime'] ?? '';
        if (!in_array($mime, ['image/jpeg','image/png','image/gif','image/webp'], true)) { return null; }
        $bytes = file_get_contents($file);
        // PNG is more widely supported by contact importers than WebP.
        if ($mime === 'image/webp' && function_exists('imagecreatefromwebp') && function_exists('imagepng')
            && (int)$info[0] * (int)$info[1] <= 16000000) {
            $image = @imagecreatefromwebp($file);
            if ($image !== false) {
                imagesavealpha($image, true);
                ob_start();
                imagepng($image);
                $bytes = (string)ob_get_clean();
                $mime = 'image/png';
            }
        }
        return $bytes === false ? null : ['mime'=>$mime, 'bytes'=>$bytes];
    }
}
