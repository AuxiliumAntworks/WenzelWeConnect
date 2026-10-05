<?php
declare(strict_types=1);

namespace App\Tenancy;

/** Existing destinations and notice flags after a committed tenant approval operation. */
final class TenantOfferApprovalResult
{
    public static function redirect(int $offer, int $tenant, string $outcome, string $notification, string $archive='archived'): string
    {
        $query = ['id'=>$offer, 'tenant'=>$tenant];
        $query += match ($outcome) {
            'requested'=>['approval_requested'=>1],
            'partial'=>['approval_decision_saved'=>1],
            'approved'=>['approval_approved'=>1, $archive==='archived'?'pdf_archived':'pdf_archive_error'=>1],
            'rejected'=>['approval_rejected'=>1],
            default=>throw new \InvalidArgumentException('Unbekanntes Freigabeergebnis.'),
        };
        if (in_array($outcome, ['requested','approved'], true)) {
            $prefix = $outcome === 'requested' ? 'approval_mail_' : 'approval_notice_';
            // Only a confirmed complete dispatch warrants the existing success claim.
            if ($notification === 'sent') { $query[$prefix.'sent'] = 1; }
            elseif (!in_array($notification, ['none','skipped'], true)) { $query[$prefix.'error'] = 1; }
        }
        $page = in_array($outcome, ['approved','rejected'], true) ? 'show' : 'approval';
        return '/system/offers/'.$page.'?'.http_build_query($query);
    }
}
