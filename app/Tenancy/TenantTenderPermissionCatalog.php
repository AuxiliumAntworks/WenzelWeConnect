<?php
declare(strict_types=1);

namespace App\Tenancy;

/** Tenant permission scopes used by the tender workflow. */
final class TenantTenderPermissionCatalog
{
    /** @var array<string,string> */
    public const LABELS = [
        'tenders' => 'Ausschreibungen',
        'tenders.documents' => 'Ausschreibungsdokumente',
        'tenders.approval' => 'Ausschreibungsfreigaben',
        'tenders.submission' => 'Ausschreibungsabgabe',
        'tenders.result' => 'Ausschreibungsergebnis',
        'tenders.submission.correction' => 'Ausschreibungsabgabe korrigieren',
        'tenders.result.correction' => 'Ausschreibungsergebnis korrigieren',
        'tenders.archive' => 'Ausschreibungs-Abschlussarchiv',
        'tenders.delivery' => 'Ausschreibung per E-Mail einreichen',
        'tenders.delivery.reconcile' => 'Ausschreibungsversand klären',
        'tenders.public_link' => 'Ausschreibungs-Kundenlinks',
    ];

    public static function label(string $scope): string
    {
        return self::LABELS[$scope] ?? $scope;
    }
}
