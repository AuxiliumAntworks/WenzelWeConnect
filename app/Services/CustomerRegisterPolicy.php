<?php
declare(strict_types=1);
namespace App\Services;

/** Register visibility follows stable customer type codes, never editable labels. */
final class CustomerRegisterPolicy
{
    public static function visibility(?string $type): array
    {
        // Virtuelle Holding: keine UID und keine Firmenbuchnummer (Nutzerentscheidung 26.11.2026).
        return ['company'=>!in_array($type, ['association','private_person','virtual_holding'], true), 'association'=>$type === 'association'];
    }

    /** Hidden data is retained even when a stale or crafted form submits it. */
    public static function preserveHidden(array $data, array $stored, ?string $type): array
    {
        $visible = self::visibility($type);
        if (!$visible['company']) {
            foreach (['uid_number','company_register_number'] as $field) $data[$field] = $stored[$field] ?? '';
            $data['uid_absence_reason'] = $stored['uid_absence_reason'] ?? null;
            if (trim((string)$data['uid_number']) === '' && empty($data['uid_absence_reason'])) {
                $data['uid_absence_reason'] = $type;
            }
        }
        if (!$visible['association']) $data['zvr_number'] = $stored['zvr_number'] ?? '';
        return $data;
    }
}
