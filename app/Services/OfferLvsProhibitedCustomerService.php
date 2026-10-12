<?php
declare(strict_types=1);

namespace App\Services;

final class OfferLvsProhibitedCustomerService
{
    public const TEXT = 'Kunde hat sich als LVS-Verbotskunde deklariert';

    public static function applies(array $block): bool
    {
        return (string)($block['block_code'] ?? $block['library_code'] ?? $block['code'] ?? '') === 'custom.text.lvs_versicherung';
    }

    /** @return array{0: array, 1: array} */
    public static function editorValues(array $block, array $data): array
    {
        if (!self::applies($block) || empty($data['lvs_prohibited_customer'])) {
            return [$block, $data];
        }
        $previous = $data['lvs_standard'] ?? [];
        if (!is_array($previous)) { $previous = []; }
        $block['content'] = (string)($previous['content'] ?? '');
        foreach (['post_content', 'scale_headers', 'scale_rows', 'scale_rows_touched'] as $key) {
            if (array_key_exists($key, $previous)) { $data[$key] = $previous[$key]; }
        }
        return [$block, $data];
    }

    /** @return array{0: string, 1: array} */
    public static function forSave(array $block, array $previous, array $data, array $post): array
    {
        $content = trim((string)($post['content'] ?? ''));
        if (!self::applies($block)) { return [$content, $data]; }
        $enabled = array_key_exists('lvs_prohibited_customer_present', $post)
            ? !empty($post['lvs_prohibited_customer'])
            : !empty($previous['lvs_prohibited_customer']);
        $data['lvs_prohibited_customer'] = $enabled;
        if (!$enabled) {
            unset($data['lvs_standard']);
            return [$content, $data];
        }
        $standard = $previous['lvs_standard'] ?? null;
        if (array_key_exists('lvs_prohibited_customer_present', $post) && empty($previous['lvs_prohibited_customer'])) {
            $standard = [
                'content' => $content,
                'post_content' => (string)($data['post_content'] ?? ''),
                'scale_headers' => $data['scale_headers'] ?? [],
                'scale_rows' => $data['scale_rows'] ?? [],
                'scale_rows_touched' => (bool)($data['scale_rows_touched'] ?? false),
            ];
        } elseif (!is_array($standard)) {
            $standard = [
                'content' => (string)($block['content'] ?? ''),
                'post_content' => (string)($previous['post_content'] ?? ''),
                'scale_headers' => $previous['scale_headers'] ?? [],
                'scale_rows' => $previous['scale_rows'] ?? [],
                'scale_rows_touched' => (bool)($previous['scale_rows_touched'] ?? false),
            ];
        }
        $data['lvs_standard'] = $standard;
        $data['scale_rows'] = [];
        $data['scale_rows_touched'] = true;
        $data['post_content'] = '';
        return [self::TEXT, $data];
    }
}
