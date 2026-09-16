<section class="w-form-section" data-vat-plans>
    <h3 class="w-section-title">Prüfpläne</h3>
    <p>Jeder Prüfplan hat eigene Länder, einen monatlichen Prüftag und eigene Berichtsempfänger. Ein Land kann auch in mehreren eigenen Plänen vorkommen. Die Länder-Blacklist gilt zusätzlich für alle Pläne.</p>
    <?php if (!$vatPlansReady): ?><div class="uk-alert-warning">Für getrennte Prüfpläne zuerst Migration 330 ausführen. Bis dahin bleibt die bisherige Monatsprüfung aktiv.</div><?php endif; ?>
    <fieldset class="uk-fieldset" <?= !$vatPlansReady ? 'disabled' : '' ?>>
        <input type="hidden" name="vat_plans_present" value="1">
        <div data-vat-plan-list>
            <?php foreach ($vatPlans as $planIndex=>$plan) require __DIR__.'/monthly-vat-plan-row.php'; ?>
        </div>
        <button class="uk-button uk-button-default" type="button" data-vat-add-plan>Prüfplan hinzufügen</button>
        <p class="w-small w-muted">Neue Pläne und Änderungen werden mit „Speichern“ übernommen. Bereits gestartete Läufe behalten ihre Länder und Berichtsempfänger. Entfernte Pläne geben ihre Länder für künftige Rest-EU-Läufe frei.</p>
        <template data-vat-plan-template>
            <?php $planIndex = '__INDEX__'; $plan = ['key'=>'','name'=>'','countries'=>[],'rest_eu'=>false,'enabled'=>true,'day'=>1,'report_user_ids'=>[],'extra_emails'=>'']; require __DIR__.'/monthly-vat-plan-row.php'; ?>
        </template>
    </fieldset>
</section>
<script src="/assets/admin/monthly-vat-plans.js?v=1" defer></script>
