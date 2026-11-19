<?php
declare(strict_types=1);
use App\Admin\Ui;
use App\Help\BudgetHelpService;

// Nutzerauftrag 18.11.2026: Hilfedokument Budgetplanung bearbeiten (Aufbau wie die News-Bearbeitung, Editor Jodit).
page_back_action((string)$back[0], (string)$back[1]);
page_start('Hilfe bearbeiten', 'Hilfedokument für die Budgetplanung. Sichtbar für alle mit Zugriff auf die Budgetplanung.', kicker:'Controlling');
if ($error !== '') echo Ui::alert($error, 'danger');
if ($flash !== '') Ui::toast($flash, 'success');
$asset = static fn(string $path): string => $path.'?v='.substr(hash_file('sha256', dirname(__DIR__, 3).'/public'.$path), 0, 16);
$updated = $document['updated_at'] ? date('d.m.Y H:i', strtotime((string)$document['updated_at'])).($document['updated_by_name'] !== '' ? ' · '.$document['updated_by_name'] : '') : 'noch nicht gespeichert';
?>
<link rel="stylesheet" href="<?= e($asset('/vendor/jodit-news/jodit.min.css')) ?>">
<form method="post" action="/system/controlling/budget/help/save<?= e($returnQuery) ?>" data-news-editor data-editor-upload-url="/system/controlling/budget/help/image-upload" data-editor-upload-fields="_csrf,draft" data-editor-image-url="/system/controlling/budget/help/image?id=" data-editor-image-attribute="data-budget-help-image-id" data-editor-label="Hilfetext" data-editor-placeholder="Hilfetext eingeben …">
<?= csrf_field() ?>
<input type="hidden" name="revision" value="<?= (int)$revision ?>">
<input type="hidden" name="draft" value="<?= e($draft) ?>">
<section class="wc-section">
 <div class="wc-section__header"><h2 class="wc-section__heading">Text und Bilder</h2></div>
 <div class="wc-section__body">
  <p class="wc-field__help uk-margin-remove-top">Zuletzt geändert: <?= e($updated) ?>. Bilder und Screenshots über das Bildsymbol, per Einfügen oder Ziehen ergänzen. Ein leerer Text blendet den Hinweis „<?= e(BudgetHelpService::EMPTY_TEXT) ?>“ ein.</p>
  <label class="uk-hidden-visually" for="budget-help-body">Hilfetext</label>
  <textarea id="budget-help-body" name="body_html" data-editorjs="off" data-news-body data-editor-variables="<?= e(json_encode($variables, JSON_THROW_ON_ERROR)) ?>"><?= e($html) ?></textarea>
  <div hidden><input type="file" accept="image/png,image/jpeg,image/webp" data-news-file multiple></div>
  <div data-news-upload-status role="status" aria-live="polite"></div>
 </div>
</section>
<div class="wc-actions uk-margin-top"><button class="wc-button wc-button--primary" type="submit">Speichern</button><?= Ui::button('Hilfe ansehen', '/system/help/article?slug='.rawurlencode(BudgetHelpService::SLUG), 'secondary', 'question') ?></div>
</form>
<script src="<?= e($asset('/vendor/jodit-news/jodit.min.js')) ?>"></script>
<script src="<?= e($asset('/assets/admin/news-editor.js')) ?>"></script>
<?php page_end(); ?>
