<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

final class LoadSecuringService
{
    private const MAX_IMAGE_BYTES = 8_388_608;
    private const ALLOWED_MIME = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public static function ensureSchema(PDO $pdo): void
    {
        if (!\App\Core\DatabaseSchema::hasColumn($pdo, 'customers', 'load_securing_requirements')) {
            $pdo->exec('ALTER TABLE customers ADD COLUMN load_securing_requirements MEDIUMTEXT NULL');
        }
        if (!\App\Core\DatabaseSchema::hasColumn($pdo, 'offers', 'load_securing_mode')) {
            $pdo->exec('ALTER TABLE offers ADD COLUMN load_securing_mode VARCHAR(20) NOT NULL DEFAULT "customer"');
        }
        if (!\App\Core\DatabaseSchema::hasColumn($pdo, 'offers', 'load_securing_requirements')) {
            $pdo->exec('ALTER TABLE offers ADD COLUMN load_securing_requirements MEDIUMTEXT NULL');
        }
        if (!\App\Core\DatabaseSchema::hasColumn($pdo, 'offers', 'show_load_securing')) {
            $pdo->exec('ALTER TABLE offers ADD COLUMN show_load_securing TINYINT(1) NOT NULL DEFAULT 0');
        }
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_load_securing_images')) {
            $pdo->exec('CREATE TABLE customer_load_securing_images (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                customer_id BIGINT UNSIGNED NOT NULL,
                original_name VARCHAR(255) NOT NULL,
                storage_path VARCHAR(500) NOT NULL,
                mime_type VARCHAR(120) NOT NULL,
                size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
                sort_order INT NOT NULL DEFAULT 0,
                uploaded_by INT UNSIGNED NULL,
                created_at DATETIME NOT NULL,
                INDEX idx_customer_load_securing_images_customer (customer_id, sort_order, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        }
    }

    public static function customerProfile(PDO $pdo, int $customerId): array
    {
        if ($customerId <= 0) {
            return ['text' => '', 'images' => []];
        }
        self::ensureSchema($pdo);
        $stmt = $pdo->prepare('SELECT load_securing_requirements FROM customers WHERE id=:id LIMIT 1');
        $stmt->execute([':id' => $customerId]);
        $text = (string)($stmt->fetchColumn() ?: '');
        $stmt = $pdo->prepare('SELECT id,customer_id,original_name,storage_path,mime_type,size_bytes,sort_order,created_at FROM customer_load_securing_images WHERE customer_id=:id ORDER BY sort_order,id');
        $stmt->execute([':id' => $customerId]);
        return ['text' => $text, 'images' => $stmt->fetchAll() ?: []];
    }

    public static function saveCustomerProfile(PDO $pdo, int $customerId, string $text, array $files, array $removeIds, int $userId): void
    {
        if ($customerId <= 0) {
            throw new RuntimeException('Unternehmen für Ladungssicherung fehlt.');
        }
        self::ensureSchema($pdo);
        $pdo->prepare('UPDATE customers SET load_securing_requirements=:requirements WHERE id=:id')
            ->execute([':requirements' => trim($text), ':id' => $customerId]);

        $removeIds = array_values(array_unique(array_filter(array_map('intval', $removeIds), static fn(int $id): bool => $id > 0)));
        foreach ($removeIds as $imageId) {
            $stmt = $pdo->prepare('SELECT storage_path FROM customer_load_securing_images WHERE id=:id AND customer_id=:customer_id LIMIT 1');
            $stmt->execute([':id' => $imageId, ':customer_id' => $customerId]);
            $path = (string)($stmt->fetchColumn() ?: '');
            if ($path === '') {
                continue;
            }
            $pdo->prepare('DELETE FROM customer_load_securing_images WHERE id=:id AND customer_id=:customer_id')
                ->execute([':id' => $imageId, ':customer_id' => $customerId]);
            $absolute = self::absoluteStoragePath($path);
            if ($absolute !== null && is_file($absolute)) {
                @unlink($absolute);
            }
        }

        foreach (self::normalizeFiles($files) as $file) {
            self::storeImage($pdo, $customerId, $file, $userId);
        }
    }

    public static function effective(PDO $pdo, int $customerId, ?array $offer = null): array
    {
        $profile = self::customerProfile($pdo, $customerId);
        $mode = strtolower(trim((string)($offer['load_securing_mode'] ?? 'customer')));
        if (!in_array($mode, ['customer', 'custom', 'none'], true)) {
            $mode = 'customer';
        }
        $text = $mode === 'custom'
            ? trim((string)($offer['load_securing_requirements'] ?? ''))
            : trim((string)$profile['text']);
        if ($mode === 'none') {
            $text = '';
        }
        return [
            'mode' => $mode,
            'text' => $text,
            'images' => $mode === 'none' ? [] : (array)$profile['images'],
            'show' => !empty($offer['show_load_securing']),
        ];
    }

    public static function snapshot(PDO $pdo, int $customerId, ?int $offerId = null): array
    {
        self::ensureSchema($pdo);
        $offer = null;
        if ($offerId !== null && $offerId > 0) {
            $stmt = $pdo->prepare('SELECT customer_id,load_securing_mode,load_securing_requirements,show_load_securing FROM offers WHERE id=:id LIMIT 1');
            $stmt->execute([':id' => $offerId]);
            $offer = $stmt->fetch() ?: null;
            if ($offer) {
                $customerId = (int)($offer['customer_id'] ?? $customerId);
            }
        }
        $effective = self::effective($pdo, $customerId, $offer);
        return [
            'mode' => $effective['mode'],
            'text' => $effective['text'],
            'images' => array_map(static fn(array $image): array => [
                'id' => (int)$image['id'],
                'name' => (string)$image['original_name'],
            ], (array)$effective['images']),
        ];
    }

    public static function image(PDO $pdo, int $imageId): ?array
    {
        self::ensureSchema($pdo);
        $stmt = $pdo->prepare('SELECT * FROM customer_load_securing_images WHERE id=:id LIMIT 1');
        $stmt->execute([':id' => $imageId]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $absolute = self::absoluteStoragePath((string)$row['storage_path']);
        if ($absolute === null || !is_file($absolute)) {
            return null;
        }
        $row['absolute_path'] = $absolute;
        return $row;
    }

    public static function snapshotHtml(array $snapshot, bool $email = false): string
    {
        $text = trim((string)($snapshot['text'] ?? ''));
        $images = (array)($snapshot['images'] ?? []);
        if ($text === '' && !$images) {
            return '';
        }
        $style = $email ? 'margin-top:14px;padding:12px 13px;background:#f5f7f9;border:1px solid #e4e8ef;border-radius:12px;color:#111429' : '';
        $html = '<div class="w-load-securing-requirements"'.($style !== '' ? ' style="'.$style.'"' : '').'><strong>Ladungssicherung</strong>';
        if ($text !== '') {
            $html .= '<div'.($email ? ' style="margin-top:6px"' : ' class="uk-margin-small-top"').'>'.nl2br(\e($text)).'</div>';
        }
        if ($images) {
            $html .= '<div'.($email ? ' style="margin-top:6px;color:#667085;font-size:12px"' : ' class="w-small w-muted uk-margin-small-top"').'>'.count($images).' Bild'.(count($images) === 1 ? '' : 'er').' in der Galerie hinterlegt.</div>';
            if (!$email) {
                $html .= '<div class="uk-grid-small uk-child-width-1-3@s uk-margin-small-top" uk-grid>';
                foreach ($images as $image) {
                    $id = (int)($image['id'] ?? 0);
                    if ($id > 0) {
                        $html .= '<div><a href="/system/load-securing/image?id='.$id.'" target="_blank" rel="noopener"><img src="/system/load-securing/image?id='.$id.'" alt="'.\e((string)($image['name'] ?? 'Ladungssicherung')).'" style="width:100%;height:130px;object-fit:cover;border-radius:10px"></a></div>';
                    }
                }
                $html .= '</div>';
            }
        }
        return $html.'</div>';
    }

    public static function offerPdfHtml(PDO $pdo, array $offer): string
    {
        if (empty($offer['show_load_securing'])) {
            return '';
        }
        $effective = self::effective($pdo, (int)($offer['customer_id'] ?? 0), $offer);
        if ($effective['text'] === '' && !$effective['images']) {
            return '';
        }
        $html = '<div class="offer-load-securing"><h2>Ladungssicherung</h2>';
        if ($effective['text'] !== '') {
            $html .= '<p>'.nl2br(htmlspecialchars((string)$effective['text'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')).'</p>';
        }
        if ($effective['images']) {
            $html .= '<table style="width:100%;border-collapse:separate;border-spacing:3mm"><tr>';
            $column = 0;
            foreach ($effective['images'] as $image) {
                $absolute = self::absoluteStoragePath((string)($image['storage_path'] ?? ''));
                if ($absolute === null || !is_file($absolute)) {
                    continue;
                }
                if ($column > 0 && $column % 3 === 0) {
                    $html .= '</tr><tr>';
                }
                $html .= '<td style="width:33%;vertical-align:top"><img src="'.htmlspecialchars($absolute, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" style="width:100%;max-height:55mm;object-fit:contain"><div style="font-size:8pt;color:#666">'.htmlspecialchars((string)$image['original_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div></td>';
                $column++;
            }
            $html .= '</tr></table>';
        }
        return $html.'</div>';
    }

    private static function normalizeFiles(array $files): array
    {
        if (!isset($files['name'])) {
            return [];
        }
        if (!is_array($files['name'])) {
            return [$files];
        }
        $result = [];
        foreach ($files['name'] as $index => $name) {
            $result[] = [
                'name' => $name,
                'type' => $files['type'][$index] ?? '',
                'tmp_name' => $files['tmp_name'][$index] ?? '',
                'error' => $files['error'][$index] ?? UPLOAD_ERR_NO_FILE,
                'size' => $files['size'][$index] ?? 0,
            ];
        }
        return $result;
    }

    private static function storeImage(PDO $pdo, int $customerId, array $file, int $userId): void
    {
        $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) {
            return;
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Ein Ladungssicherungsbild konnte nicht hochgeladen werden (Fehler '.$error.').');
        }
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > self::MAX_IMAGE_BYTES) {
            throw new RuntimeException('Ladungssicherungsbilder dürfen maximal 8 MB groß sein.');
        }
        $tmp = (string)($file['tmp_name'] ?? '');
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: '';
        if (!isset(self::ALLOWED_MIME[$mime])) {
            throw new RuntimeException('Erlaubte Bildformate für Ladungssicherung: JPG, PNG und WEBP.');
        }
        $relativeDir = 'storage/customer-load-securing/'.$customerId;
        $absoluteDir = dirname(__DIR__, 2).'/'.$relativeDir;
        if (!is_dir($absoluteDir) && !mkdir($absoluteDir, 0770, true) && !is_dir($absoluteDir)) {
            throw new RuntimeException('Galerieverzeichnis konnte nicht angelegt werden.');
        }
        $filename = bin2hex(random_bytes(16)).'.'.self::ALLOWED_MIME[$mime];
        $absolute = $absoluteDir.'/'.$filename;
        if (!move_uploaded_file($tmp, $absolute) && !rename($tmp, $absolute)) {
            throw new RuntimeException('Ladungssicherungsbild konnte nicht gespeichert werden.');
        }
        $sort = (int)$pdo->query('SELECT COALESCE(MAX(sort_order),0)+10 FROM customer_load_securing_images WHERE customer_id='.(int)$customerId)->fetchColumn();
        $stmt = $pdo->prepare('INSERT INTO customer_load_securing_images (customer_id,original_name,storage_path,mime_type,size_bytes,sort_order,uploaded_by,created_at) VALUES (:customer_id,:original_name,:storage_path,:mime_type,:size_bytes,:sort_order,:uploaded_by,NOW())');
        try {
            $stmt->execute([
                ':customer_id' => $customerId,
                ':original_name' => basename((string)($file['name'] ?? 'Bild')),
                ':storage_path' => $relativeDir.'/'.$filename,
                ':mime_type' => $mime,
                ':size_bytes' => $size,
                ':sort_order' => $sort,
                ':uploaded_by' => $userId > 0 ? $userId : null,
            ]);
        } catch (Throwable $e) {
            @unlink($absolute);
            throw $e;
        }
    }

    private static function absoluteStoragePath(string $relative): ?string
    {
        $relative = ltrim(str_replace('\\', '/', $relative), '/');
        if ($relative === '' || str_contains($relative, '..') || !str_starts_with($relative, 'storage/customer-load-securing/')) {
            return null;
        }
        return dirname(__DIR__, 2).'/'.$relative;
    }
}
