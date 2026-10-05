<?php
use App\Services\UserTenderOriginalPolicy;
?>
<div class="uk-width-1-1">
<h3>Ausschreibungen</h3>
<?php if ($originalPolicyAvailable ?? false): ?>
<div class="wc-form-grid">
<label class="wc-field" for="user-tender-originals">
<span class="wc-field__label">Originaldokumente bei Ausschreibungen erforderlich</span>
<select class="wc-select" id="user-tender-originals" name="tender_original_documents_required" aria-describedby="user-tender-originals-help">
<option value="1"<?= selected((int)UserTenderOriginalPolicy::required($u), 1) ?>>Aktiviert</option>
<option value="0"<?= selected((int)UserTenderOriginalPolicy::required($u), 0) ?>>Deaktiviert</option>
</select>
<span class="wc-field__help" id="user-tender-originals-help">Deaktiviert: Dieser Benutzer darf die Schritte 3–7 auch ohne Originaldokumente nutzen. Ergebnisdokumente, Freigaben und Berechtigungen bleiben erforderlich.</span>
</label>
</div>
<input type="hidden" name="tender_original_documents_expected" value="<?= (int)$originalPolicyExpected ?>">
<?php else: ?>
<div class="uk-alert-warning" uk-alert>Die Einstellung ist nach der Datenbankmigration verfügbar. Originaldokumente bleiben erforderlich.</div>
<?php endif; ?>
</div>
