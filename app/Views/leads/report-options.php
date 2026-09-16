<?php declare(strict_types=1);
if (!($reportOptions['ready'] ?? false)) return;
$prefix = $prefix ?? 'leadReport';
?>
<section class="wc-section uk-margin-top" aria-label="Leadbericht"><div class="wc-section__body">
    <h3 class="wc-section__title uk-margin-small-bottom">Leadbericht</h3>
    <input type="hidden" name="lead_report_options_present" value="1">
    <label for="<?= e($prefix) ?>PageBreak"><input class="uk-checkbox" type="checkbox" id="<?= e($prefix) ?>PageBreak" name="pdf_page_break_after_attendees" value="1"<?= !empty($reportOptions['page_break']) ? ' checked' : '' ?>> Seitenumbruch nach den Teilnehmern</label>
    <p class="w-small w-muted uk-margin-small-top">Teilnehmer werden im PDF nur bei mehr als einer Person angezeigt. Der Seitenumbruch gilt nur, wenn dieser Bereich ausgegeben wird.</p>
</div></section>
