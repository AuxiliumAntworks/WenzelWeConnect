<label class="uk-margin-small-right">Prüfplan
    <select class="uk-select" name="plan_key" aria-label="Prüfplan starten">
        <?php if (!empty($vatPlansReady)): foreach ($vatPlans as $startPlan): ?>
            <option value="<?= e($startPlan['key']) ?>"><?= e($startPlan['name']) ?><?= !$startPlan['enabled'] ? ' (Automatik pausiert)' : '' ?></option>
        <?php endforeach; endif; ?>
        <option value="">Alle Länder · Gesamtprüfung einschließlich GB</option>
    </select>
</label>
