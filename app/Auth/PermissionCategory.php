<?php
namespace App\Auth;
use Throwable;

final class PermissionCategory
{
    public static function label(string $category): string
{
    $labels = [
        'backend' => 'Backend',
        'customers' => 'Kunden',
        'offers' => 'Angebote',
        'settings' => 'Einstellungen',
        'users' => 'Benutzer & Rollen',
        'security' => 'Sicherheit',
        'system' => 'System',
        'blocks' => 'Bausteine & Preise',
        'communication' => 'Kommunikation',
        'newsletters' => 'Newsletter',
        'revenue' => 'Umsätze & Deckungsbeiträge',
    ];
    return $labels[$category] ?? ucfirst($category);
}

}
