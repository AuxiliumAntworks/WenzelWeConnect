<?php

declare(strict_types=1);

namespace App\Admin;

use PDO;
use Throwable;

final class SuperadminDataDashboard
{
    private const CACHE_KEY = 'wenzel_superadmin_data_dashboard_v1';
    private const CACHE_TTL_SECONDS = 300;

    private const METRICS = [
        'addresses' => 'customers',
        'subaddresses' => 'customer_addresses',
        'contacts' => 'customer_contacts',
        'offers' => 'offers',
        'price_requests' => 'spot_price_requests',
        'users' => 'users',
        'wenzel_contacts' => 'wenzel_contacts',
        'revenue_records' => 'revenue_facts',
    ];

    private const CARDS = [
        ['addresses', 'Adressen', 'Unternehmen und Hauptadressen', '/system/customers', 'location'],
        ['subaddresses', 'Subadressen', 'Projekt-, Liefer- und weitere Kundenadressen', '/system/customer-addresses', 'copy'],
        ['contacts', 'Ansprechpartner', 'Ansprechpartner bei Kundenunternehmen', '/system/customer-contacts', 'user'],
        ['offers', 'Angebote', 'Alle im System gespeicherten Angebote', '/system/offers', 'file-text'],
        ['price_requests', 'Preisanfragen', 'Schnell-, Spot- und Tagespreis-Anfragen', '/system/offers/price-requests', 'comments'],
        ['users', 'User', 'Alle angelegten Benutzerkonten', '/system/users', 'users'],
        ['wenzel_contacts', 'Ansprechpartner<br>Wenzel', 'Interne Wenzel-Ansprechpartner', '/system/settings/contacts', 'receiver'],
        ['revenue_records', 'Umsatz-<br>datensätze', 'Importierte Shipment- und Umsatzzeilen', '/system/revenue/bookings', 'database'],
    ];

    /**
     * Liefert eine exakte, für kurze Zeit zwischengespeicherte Momentaufnahme.
     * Die Session-Zwischenspeicherung verhindert teure COUNT(*)-Scans bei jedem Dashboard-Aufruf.
     */
    public static function snapshot(PDO $pdo, bool $refresh = false): array
    {
        $now = time();
        $cached = $_SESSION[self::CACHE_KEY] ?? null;
        if (!$refresh && is_array($cached)) {
            $generatedTs = (int)($cached['generated_ts'] ?? 0);
            if ($generatedTs > 0 && ($now - $generatedTs) < self::CACHE_TTL_SECONDS) {
                $cached['cached'] = true;
                return $cached;
            }
        }

        $counts = array_fill_keys(array_keys(self::METRICS), 0);
        $available = array_fill_keys(array_keys(self::METRICS), false);
        $hadErrors = false;

        try {
            $tableNames = array_values(self::METRICS);
            $placeholders = implode(',', array_fill(0, count($tableNames), '?'));
            $stmt = $pdo->prepare(
                'SELECT TABLE_NAME FROM information_schema.TABLES '
                . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (' . $placeholders . ')'
            );
            $stmt->execute($tableNames);
            $existingTables = array_fill_keys(array_map('strtolower', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []), true);

            $parts = [];
            foreach (self::METRICS as $metric => $table) {
                if (!isset($existingTables[strtolower($table)])) {
                    continue;
                }
                $available[$metric] = true;
                $parts[] = 'SELECT ' . $pdo->quote($metric) . ' AS metric, COUNT(*) AS total FROM `' . $table . '`';
            }

            if ($parts) {
                try {
                    $rows = $pdo->query(implode(' UNION ALL ', $parts))->fetchAll(PDO::FETCH_ASSOC) ?: [];
                    foreach ($rows as $row) {
                        $metric = (string)($row['metric'] ?? '');
                        if (array_key_exists($metric, $counts)) {
                            $counts[$metric] = (int)($row['total'] ?? 0);
                        }
                    }
                } catch (Throwable $unionError) {
                    // Fallback: Ein defekter oder temporär gesperrter Bereich darf nicht alle Kennzahlen blockieren.
                    $hadErrors = true;
                    error_log('Superadmin data dashboard union count failed: ' . $unionError->getMessage());
                    foreach (self::METRICS as $metric => $table) {
                        if (!$available[$metric]) {
                            continue;
                        }
                        try {
                            $counts[$metric] = (int)$pdo->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn();
                        } catch (Throwable $metricError) {
                            $available[$metric] = false;
                            error_log('Superadmin data dashboard count failed for ' . $table . ': ' . $metricError->getMessage());
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            $hadErrors = true;
            error_log('Superadmin data dashboard snapshot failed: ' . $e->getMessage());
        }

        $snapshot = [
            'counts' => $counts,
            'available' => $available,
            'generated_at' => date('Y-m-d H:i:s', $now),
            'generated_ts' => $now,
            'ttl_seconds' => self::CACHE_TTL_SECONDS,
            'cached' => false,
            'had_errors' => $hadErrors,
        ];
        $_SESSION[self::CACHE_KEY] = $snapshot;

        return $snapshot;
    }

    public static function render(array $snapshot, string $refreshUrl): void
    {
        $counts = is_array($snapshot['counts'] ?? null) ? $snapshot['counts'] : [];
        $available = is_array($snapshot['available'] ?? null) ? $snapshot['available'] : [];
        $generatedAt = trim((string)($snapshot['generated_at'] ?? ''));
        $timestamp = $generatedAt !== '' ? strtotime($generatedAt) : false;
        $stand = $timestamp ? date('d.m.Y H:i', $timestamp) . ' Uhr' : 'nicht verfügbar';

        echo '<section class="uk-margin-large-top w-dashboard-section" id="datendashboard">';
        echo '<div class="w-section-head"><div><h2 class="uk-margin-remove">Datendashboard</h2>';
        echo '<div class="w-muted">Systemweite Datensätze · ausschließlich für Superadmins · Stand: ' . self::e($stand) . '</div></div>';
        echo '<div class="w-actions"><a class="uk-button uk-button-default uk-button-small" href="' . self::e($refreshUrl) . '"><span uk-icon="refresh"></span> Aktualisieren</a></div></div>';

        if (!empty($snapshot['had_errors'])) {
            echo '<div class="uk-alert-warning" uk-alert>Einzelne Kennzahlen konnten nicht geladen werden. Nicht verfügbare Bereiche werden mit „—“ angezeigt.</div>';
        }

        echo '<div class="uk-grid-medium uk-child-width-1-2@s uk-child-width-1-4@l w-dashboard-data-grid" uk-grid>';
        foreach (self::CARDS as [$key, $label, $meta, $url, $icon]) {
            $isAvailable = !empty($available[$key]);
            $value = $isAvailable ? number_format((int)($counts[$key] ?? 0), 0, ',', '.') : '—';
            $description = $isAvailable ? $meta : 'Datenbanktabelle nicht verfügbar';
            echo '<div><a class="uk-card uk-card-default uk-card-body uk-display-block w-card w-kpi" style="text-decoration:none" href="' . self::e($url) . '">';
            echo '<div class="uk-flex uk-flex-between uk-flex-middle"><div><div class="w-kpi-label">' . $label . '</div><div class="w-kpi-value">' . self::e($value) . '</div></div>';
            echo '<span uk-icon="icon:' . self::e($icon) . '; ratio:1.35" class="w-muted"></span></div>';
            echo '<div class="w-small w-muted uk-margin-small-top">' . self::e($description) . '</div></a></div>';
        }
        echo '</div>';
        echo '<div class="w-small w-muted uk-margin-small-top">Exakte Zählung, aus Performancegründen maximal fünf Minuten je Sitzung zwischengespeichert.</div>';
        echo '</section>';
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
