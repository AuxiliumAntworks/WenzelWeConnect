<?php declare(strict_types=1);
use App\Services\LeadPdfDesignService;
$leadReportDesign = $leadReportDesign ?? LeadPdfDesignService::normalize([]);
?>
<details class="wc-card wc-design-section" id="leadbericht" open>
    <summary><span><strong>Leadbericht</strong><small>Eigenes PDF-Layout für Leads und Leadberichte mit Dokumenten</small></span><span uk-icon="chevron-down"></span></summary>
    <div class="wc-design-section__body">
        <p class="wc-card__subtitle">Kopfzeile: „Leadbericht“, darunter die Leadbezeichnung, rechts der Leadstatus. Teilnehmer erscheinen erst ab zwei Personen. Den Seitenumbruch nach den Teilnehmern legen Sie im jeweiligen Lead fest.</p>
        <div class="wc-design-field"><label for="lead-report-font">Schriftart</label><select class="wc-select" id="lead-report-font" name="lead_pdf_font_family">
            <?php foreach (LeadPdfDesignService::FONTS as $value=>$label): ?><option value="<?= e($value) ?>"<?= $leadReportDesign['font_family']===$value?' selected':'' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select></div>
        <?php foreach (['Seitenränder','Schriftgrößen','Abstände'] as $group): ?>
            <h3 class="wc-card__title uk-margin-top"><?= e($group) ?></h3>
            <div class="wc-design-grid wc-design-grid--four">
                <?php foreach (LeadPdfDesignService::NUMBERS as $key=>[$label,$min,$max,$default,$fieldGroup]): if($fieldGroup!==$group)continue; ?>
                    <label class="wc-design-field"><span><?= e($label) ?></span><input class="wc-input" type="number" name="lead_pdf_<?= e($key) ?>" value="<?= e((string)$leadReportDesign[$key]) ?>" min="<?= e((string)$min) ?>" max="<?= e((string)$max) ?>" step="0.25"></label>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
        <p class="w-small w-muted uk-margin-top">Das Berichtsbriefpapier wird im Bereich „Dokumente“ gepflegt. Den oberen Rand darauf abstimmen. <?= \App\Tenancy\TenantDesignParameterContext::active() ? 'Hier werden die Werte des ausgewählten Designprofils vorbereitet; die laufende PDF-Erzeugung bleibt unverändert.' : 'Änderungen gelten für neu erzeugte Lead-PDFs; angehängte Dokumente behalten ihr eigenes Layout.' ?></p>
    </div>
</details>
