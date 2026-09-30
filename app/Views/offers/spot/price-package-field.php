<?php if (!empty($row['price_package'])): ?>
<input type="hidden" name="<?= e($fieldPrefix) ?>[price_package]" value="<?= e($row['price_package']) ?>">
<div class="w-small w-muted">Gesamtpreisantwort: Positionspreise sind nur intern. Alle zugehörigen Relationen werden im Angebot als gemeinsame Gesamtleistung bepreist.</div>
<?php endif; ?>
