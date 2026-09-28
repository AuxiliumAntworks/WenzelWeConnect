<div class="uk-overflow-auto">
    <table class="uk-table uk-table-divider uk-table-small">
        <thead><tr><th>Sort.</th><th>Grund</th><th>Aktiv</th></tr></thead>
        <tbody>
        <?php
        $reasonRows = array_values($rejectionReasons);
        for ($n = 0; $n < 3; $n++) {
            $reasonRows[] = ['id'=>0, 'label'=>'', 'sort_order'=>100+$n*10, 'is_active'=>1];
        }
        foreach ($reasonRows as $index => $reason):
            $fieldLabel = trim((string)$reason['label']) ?: 'Neuer Grund '.($index + 1);
        ?>
            <tr>
                <td>
                    <input class="uk-input" type="number" name="rejection_reason_sort[]" value="<?= (int)$reason['sort_order'] ?>" aria-label="Reihenfolge: <?= e($fieldLabel) ?>">
                    <input type="hidden" name="rejection_reason_id[]" value="<?= (int)$reason['id'] ?>">
                </td>
                <td><input class="uk-input" name="rejection_reason_label[]" maxlength="190" value="<?= e((string)$reason['label']) ?>" aria-label="Bezeichnung: <?= e($fieldLabel) ?>"></td>
                <td><input class="uk-checkbox" type="checkbox" name="rejection_reason_active[<?= $index ?>]"<?= checked((int)$reason['is_active'] === 1) ?> aria-label="Aktiv: <?= e($fieldLabel) ?>"></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
