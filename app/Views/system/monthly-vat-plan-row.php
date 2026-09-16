<?php /** @var array $plan */ $isRest = !empty($plan['rest_eu']); $prefix = 'vat_plans['.$planIndex.']'; ?>
<article class="uk-card uk-card-default uk-card-body uk-margin-small-bottom" data-vat-plan data-rest-eu="<?= $isRest ? '1' : '0' ?>">
    <input type="hidden" name="<?= e($prefix) ?>[key]" value="<?= e($plan['key']) ?>">
    <input type="hidden" name="<?= e($prefix) ?>[rest_eu]" value="<?= $isRest ? '1' : '0' ?>">
    <div class="uk-grid-small" uk-grid>
        <div class="uk-width-expand@m"><label>Prüfplan-Name<input class="uk-input" name="<?= e($prefix) ?>[name]" value="<?= e($plan['name']) ?>" maxlength="160" required></label></div>
        <div class="uk-width-small@m"><label>Tag im Monat<input class="uk-input" name="<?= e($prefix) ?>[day]" type="number" min="1" max="28" value="<?= (int)$plan['day'] ?>" required></label></div>
        <div class="uk-width-auto@m uk-flex uk-flex-middle"><label><input class="uk-checkbox" name="<?= e($prefix) ?>[enabled]" type="checkbox" value="1" <?= !empty($plan['enabled']) ? 'checked' : '' ?>> Automatisch aktiv</label></div>
        <?php if (!$isRest): ?><div class="uk-width-auto@m uk-flex uk-flex-middle"><button type="button" class="uk-button uk-button-default uk-button-small" data-vat-remove-plan>Entfernen</button></div><?php endif; ?>
    </div>
    <div class="uk-margin-top">
        <?php if ($isRest): ?>
            <strong>Rest EU · automatisch zugeordnete Länder</strong>
            <p class="w-small w-muted">Alle EU-Länder ohne eigenen Prüfplan. Pausierte eigene Pläne behalten ihre Länderzuordnung.</p>
            <p data-vat-rest-countries aria-live="polite"><?= e(implode(', ', array_map(static fn($code) => $vatCountryPolicy['options'][$code] ?? $code, $plan['effective_countries'] ?? []))) ?></p>
        <?php else: ?>
            <details><summary>Länder auswählen · <span data-vat-selected-countries><?= e(implode(', ', $plan['countries'])) ?></span></summary>
                <div class="uk-grid-small uk-child-width-1-2@s uk-child-width-1-3@m uk-margin-small-top" uk-grid>
                    <?php foreach ($vatCountryPolicy['options'] as $code=>$label): if (!in_array($code, $vatCountryPolicy['eu'], true)) continue; ?>
                        <label><input class="uk-checkbox" type="checkbox" name="<?= e($prefix) ?>[countries][]" value="<?= e($code) ?>" data-vat-plan-country data-country-label="<?= e($label) ?>" <?= in_array($code, $plan['countries'], true) ? 'checked' : '' ?>> <?= e($label) ?></label>
                    <?php endforeach; ?>
                </div>
            </details>
        <?php endif; ?>
    </div>
    <div class="uk-grid-small uk-margin-top" uk-grid>
        <div class="uk-width-1-2@m"><label>Bericht an Benutzer<select class="uk-select" name="<?= e($prefix) ?>[report_user_ids][]" multiple size="4" aria-label="Berichtsempfänger <?= e($plan['name']) ?>">
            <?php foreach ($users as $user): if (!filter_var((string)($user['email'] ?? ''), FILTER_VALIDATE_EMAIL)) continue; ?>
                <option value="<?= (int)$user['id'] ?>" <?= in_array((int)$user['id'], $plan['report_user_ids'], true) ? 'selected' : '' ?>><?= e(($user['name'] ?: $user['email']).' · '.$user['email']) ?></option>
            <?php endforeach; ?>
        </select></label><div class="w-small w-muted">Mehrere Benutzer mit Strg/Cmd auswählen. Ohne Empfänger bleibt der Bericht im System abrufbar.</div></div>
        <div class="uk-width-1-2@m"><label>Zusätzliche Berichtsadressen<textarea class="uk-textarea" name="<?= e($prefix) ?>[extra_emails]" rows="4" data-editorjs="off" placeholder="Eine E-Mail-Adresse pro Zeile"><?= e($plan['extra_emails']) ?></textarea></label></div>
    </div>
</article>
