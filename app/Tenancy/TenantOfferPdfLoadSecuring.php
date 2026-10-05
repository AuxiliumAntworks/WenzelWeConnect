<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use PDO;

/** Shared customer requirements, captured through the authorized offer in its read transaction. */
final class TenantOfferPdfLoadSecuring
{
    public function capture(PDO $pdo, int $tenant, array $offer, string $projectRoot): array
    {
        if (!$pdo->inTransaction()) throw new \LogicException('Load securing capture requires snapshot transaction');
        if ($tenant <= 0 || (int)($offer['tenant_id'] ?? 0) !== $tenant) throw new DomainException('Fremder Ladungssicherungsbezug.');
        $customer = (int)($offer['customer_id'] ?? 0);
        $mode = self::mode($offer);
        $result = ['tenant_id'=>$tenant, 'offer_id'=>(int)$offer['id'], 'customer_id'=>$customer,
            'mode'=>$mode, 'show'=>!empty($offer['show_load_securing']), 'text'=>'', 'images'=>[]];
        if (!$result['show'] || $mode === 'none') return $result;
        $profileText = '';
        if ($customer > 0) {
            // No ensureSchema(): this path must remain read-only, with no implicit DDL.
            $query = $pdo->prepare('SELECT load_securing_requirements FROM customers WHERE id=?');
            $query->execute([$customer]);
            $profileText = (string)($query->fetchColumn() ?: '');
            $query = $pdo->prepare('SELECT id, original_name, storage_path FROM customer_load_securing_images WHERE customer_id=? ORDER BY sort_order,id');
            $query->execute([$customer]);
            foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $image) {
                $result['images'][] = ['id'=>(int)$image['id'], 'name'=>(string)$image['original_name'],
                    'asset'=>$this->image((string)$image['storage_path'], $customer, $projectRoot)];
            }
        }
        $result['text'] = trim($mode === 'custom' ? (string)($offer['load_securing_requirements'] ?? '') : $profileText);
        return $result;
    }

    public function render(array $stand): string
    {
        $offer = $stand['content']['offer'];
        if (empty($offer['show_load_securing']) || self::mode($offer) === 'none') return '';
        $captured = $stand['load_securing'] ?? null;
        if (!is_array($captured) || empty($captured['show'])
            || (int)($captured['tenant_id'] ?? 0) !== (int)($stand['tenant_id'] ?? 0)
            || (int)($captured['tenant_id'] ?? 0) !== (int)($offer['tenant_id'] ?? 0)
            || (int)($captured['offer_id'] ?? 0) !== (int)$offer['id']
            || (int)($captured['customer_id'] ?? 0) !== (int)($offer['customer_id'] ?? 0)
            || ($captured['mode'] ?? '') !== self::mode($offer)) {
            throw new DomainException('Ladungssicherungsstand fehlt oder gehört nicht zum Angebot.');
        }
        $text = (string)$captured['text'];
        $images = (array)$captured['images'];
        if ($text === '' && !$images) return '';
        $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '<div class="offer-load-securing"><h2>Ladungssicherung</h2>';
        if ($text !== '') $html .= '<p>'.nl2br($escape($text)).'</p>';
        if ($images) {
            $html .= '<table style="width:100%;border-collapse:separate;border-spacing:3mm"><tr>';
            $column = 0;
            foreach ($images as $image) {
                $asset = $image['asset'];
                // The existing PDF omits missing files, but retains the gallery wrapper.
                if ($asset === null) continue;
                $bytes = base64_decode((string)($asset['content_base64'] ?? ''), true);
                if ($bytes === false || strlen($bytes) !== (int)($asset['size'] ?? 0)
                    || !hash_equals((string)($asset['sha256'] ?? ''), hash('sha256', $bytes))
                    || !in_array($asset['mime_type'] ?? '', ['image/jpeg','image/png','image/webp'], true)) {
                    throw new DomainException('Ungültiger Ladungssicherungsbildstand.');
                }
                if ($column > 0 && $column % 3 === 0) $html .= '</tr><tr>';
                $source = 'data:'.$asset['mime_type'].';base64,'.base64_encode($bytes);
                $html .= '<td style="width:33%;vertical-align:top"><img src="'.$source.'" style="width:100%;max-height:55mm;object-fit:contain"><div style="font-size:8pt;color:#666">'.$escape((string)$image['name']).'</div></td>';
                $column++;
            }
            $html .= '</tr></table>';
        }
        return $html.'</div>';
    }

    private static function mode(array $offer): string
    {
        $mode = strtolower(trim((string)($offer['load_securing_mode'] ?? 'customer')));
        return in_array($mode, ['customer','custom','none'], true) ? $mode : 'customer';
    }

    private function image(string $relative, int $customer, string $root): ?array
    {
        $relative = ltrim(str_replace('\\', '/', $relative), '/');
        // Preserve legacy omission of invalid/missing paths; never resolve a different customer's file.
        if ($relative === '' || str_contains($relative, '..') || !str_starts_with($relative, 'storage/customer-load-securing/')) return null;
        if (!preg_match('~\Astorage/customer-load-securing/'.$customer.'/[a-f0-9]{32}\.(jpg|png|webp)\z~D', $relative, $match)) {
            throw new DomainException('Ladungssicherungsbild gehört nicht zum Angebotskunden.');
        }
        $path = rtrim($root, '/');
        foreach (explode('/', $relative) as $part) {
            $path .= '/'.$part;
            if (is_link($path)) throw new DomainException('Verknüpfte Ladungssicherungsbilder sind nicht zulässig.');
        }
        if (!is_file($path)) return null;
        $bytes = (new TenantOfferAssetFile($root))->read($relative, 8_388_608);
        $mime = match ($match[1]) {'jpg'=>'image/jpeg', 'png'=>'image/png', 'webp'=>'image/webp'};
        $size = @getimagesizefromstring($bytes);
        if (!$size || ($size['mime'] ?? '') !== $mime || (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== $mime) {
            throw new DomainException('Ungültiges Ladungssicherungsbild.');
        }
        return ['mime_type'=>$mime, 'size'=>strlen($bytes), 'sha256'=>hash('sha256', $bytes), 'content_base64'=>base64_encode($bytes)];
    }
}
