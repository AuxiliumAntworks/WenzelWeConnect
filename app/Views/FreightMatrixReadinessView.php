<?php
declare(strict_types=1);

namespace App\Views;

final class FreightMatrixReadinessView
{
    public static function render(array $missing): void
    {
        \page_start('Frachttarife noch nicht vollständig installiert', 'Die Fracht-/Tarifstruktur ist noch unvollständig.');
        echo '<div class="uk-alert-danger" uk-alert><h3>Frachttarif-Struktur unvollständig</h3><p>Die Auswahl nach Land, Palette und Gewicht kann erst geladen werden, wenn die benötigten Frachttarif-Tabellen und Spalten vorhanden sind.</p></div>';

        if (!empty($missing['tables']) || !empty($missing['columns']) || !empty($missing['error'])) {
            echo '<div class="w-form-panel uk-margin"><h3 class="w-section-title">Fehlende Datenbankstruktur</h3>';
            if (!empty($missing['tables'])) {
                echo '<p><strong>Fehlende Tabellen:</strong></p><ul class="uk-list uk-list-disc">';
                foreach ($missing['tables'] as $table) {
                    echo '<li><code>'.\e($table).'</code></li>';
                }
                echo '</ul>';
            }
            if (!empty($missing['columns'])) {
                echo '<p><strong>Fehlende Spalten:</strong></p><ul class="uk-list uk-list-disc">';
                foreach ($missing['columns'] as $column) {
                    echo '<li><code>'.\e($column).'</code></li>';
                }
                echo '</ul>';
            }
            if (!empty($missing['error'])) {
                echo '<p><strong>Prüffehler:</strong> <code>'.\e($missing['error']).'</code></p>';
            }
            echo '</div>';
        }

        echo '<div class="w-form-panel"><h3 class="w-section-title">Empfohlene Ausführung</h3><pre class="w-debug">mysql -u wenzel_u -p wenzel_db &lt; database/migrations/008_freight_tariff_matrix.sql
mysql -u wenzel_u -p wenzel_db &lt; database/migrations/010_tariff_matrix_dimensions.sql
mysql -u wenzel_u -p wenzel_db &lt; database/migrations/011_matrix_weight_range_fields.sql
mysql -u wenzel_u -p wenzel_db &lt; database/migrations/022_freight_matrix_dimension_safety.sql
mysql -u wenzel_u -p wenzel_db &lt; database/migrations/066_freight_zone_model_structure.sql</pre></div>';
        \page_end();
    }
}
