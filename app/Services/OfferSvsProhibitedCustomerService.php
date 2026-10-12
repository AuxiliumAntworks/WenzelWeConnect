<?php
declare(strict_types=1);

namespace App\Services;

final class OfferSvsProhibitedCustomerService
{
    public const TEXT = 'Kunde hat sich als SVS-Verbotskunde deklariert';

    public static function applies(array $block): bool
    {
        return (string)($block['block_code'] ?? $block['library_code'] ?? '') === 'surcharge.svs';
    }

    /** @return array{0: array, 1: array} */
    public static function editorValues(array $block, array $data): array
    {
        if (!self::applies($block) || empty($data['svs_prohibited_customer'])) {
            return [$block, $data];
        }
        $previous = $data['svs_standard'] ?? [];
        if (!is_array($previous)) {
            $previous = [];
        }
        $block['content'] = (string)($previous['content'] ?? '');
        foreach (['post_content', 'scale_headers', 'scale_rows', 'scale_rows_touched'] as $key) {
            if (array_key_exists($key, $previous)) {
                $data[$key] = $previous[$key];
            }
        }
        return [$block, $data];
    }

    /** @return array{0: string, 1: array} */
    public static function forSave(array $block, array $previous, array $data, array $post): array
    {
        $content = trim((string)($post['content'] ?? ''));
        if (!self::applies($block)) {
            return [$content, $data];
        }
        // Older open forms do not contain the switch. Preserve an already saved choice.
        $enabled = array_key_exists('svs_prohibited_customer_present', $post)
            ? !empty($post['svs_prohibited_customer'])
            : !empty($previous['svs_prohibited_customer']);
        $data['svs_prohibited_customer'] = $enabled;
        if (!$enabled) {
            unset($data['svs_standard']);
            return [$content, $data];
        }
        $standard = $previous['svs_standard'] ?? null;
        if (array_key_exists('svs_prohibited_customer_present', $post) && empty($previous['svs_prohibited_customer'])) {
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
        $data['svs_standard'] = $standard;
        $data['scale_rows'] = [];
        $data['scale_rows_touched'] = true;
        $data['post_content'] = '';
        return [self::TEXT, $data];
    }
}
