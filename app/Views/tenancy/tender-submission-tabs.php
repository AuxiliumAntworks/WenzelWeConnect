<?php
use App\Admin\Ui;
$selectedPortal=$selectedPortal??null;
$submissionTabs=true;
$submissionPortalUrl=trim((string)($portalUrl?:($selectedPortal['url']??'')));
$safePortalUrl=filter_var($submissionPortalUrl,FILTER_VALIDATE_URL)&&in_array(strtolower(parse_url($submissionPortalUrl,PHP_URL_SCHEME)??''),['http','https'],true);
?>
<?php if($resolved): ?><p><?= $round['status']==='prepared'?'Sie haben bestätigt, dass Sie keine Freigabe einholen.':'Die interne Freigabe liegt vor.' ?> Die Ergebnisdokumente stehen für die Abgabe bereit.</p><?php endif; ?>
<div class="wc-stack wc-stack--vertical" data-tender-submission-tabs>
<nav class="wc-tabs" aria-label="Abgabe der Ausschreibung">
<?php foreach(['download'=>'Download','portal'=>'Portal','mail'=>'Mail'] as $key=>$label): ?>
<a class="wc-tabs__item" id="tender-submission-tab-<?= $key ?>" href="#tender-submission-<?= $key ?>" data-submission-tab="<?= $key ?>"><?= $label ?></a>
<?php endforeach; ?>
</nav>
<div id="tender-submission-download" data-submission-panel="download" class="wc-stack wc-stack--vertical">
<?php if($resolved): ?><div class="wc-actions"><?= Ui::button('Ergebnisdokumente als ZIP herunterladen',$url('/system/tenders/approval-package',['round'=>(int)$round['id']]),'secondary','download') ?></div>
<?php else: ?><p>Die Ergebnisdokumente stehen nach Klärung der Freigabe zum Download bereit.</p><?php endif; ?>
<?php if($resolved): ?><div data-submission-documentation><?php require __DIR__.'/tender-workflow-submission.php'; ?></div><?php endif; ?>
</div>
<div id="tender-submission-portal" data-submission-panel="portal" class="wc-stack wc-stack--vertical">
<div class="wc-form-grid"><div class="wc-field"><span class="wc-field__label">Gewähltes Portal</span><span class="wc-field__value"><?= e($selectedPortal['name']??($submissionPortalUrl!==''?'Ausschreibungsportal':'Kein Portal gewählt.')) ?></span></div>
<?php if($safePortalUrl): ?><div class="wc-field"><span class="wc-field__label">Ausschreibungslink</span><span class="wc-field__value"><a href="<?= e($submissionPortalUrl) ?>" target="_blank" rel="noopener noreferrer">Portal öffnen</a></span></div><?php endif; ?></div>
<?php if(isset($forms['save_portal'])): ?>
<form method="post" action="<?= e($url('/system/tenders/approval-workflow',['guide'=>7])) ?>" class="wc-stack wc-stack--vertical" data-tender-specific-portal>
<?php $hidden($forms['save_portal']); ?>
<h3>Ausschreibungsspezifisches Portal</h3>
<?php if(isset($_GET['portal_saved'])): ?><?= Ui::alert('Portal mit Kundenzuordnung gespeichert.','success') ?><?php endif; ?>
<div class="wc-form-grid">
<label class="wc-field wc-form-grid__full"><span class="wc-field__label">Link</span><input class="wc-input" type="url" name="tender_link" value="<?= e($portalData['tender_link']??'') ?>" maxlength="2048" required></label>
<label class="wc-field"><span class="wc-field__label">Benutzername</span><input class="wc-input" type="text" name="portal_username" value="<?= e($portalData['portal_username']??'') ?>" maxlength="255" autocomplete="off"></label>
<label class="wc-field"><span class="wc-field__label">Passwort</span><input class="wc-input" type="password" name="portal_password" maxlength="4096" autocomplete="new-password"><?php if(!empty($portalData['has_password'])): ?><span class="wc-field__help">Passwort hinterlegt. Ohne neue Eingabe bleibt es bei unverändertem Link und Benutzernamen erhalten.</span><?php endif; ?></label>
</div>
<div class="wc-actions"><button class="wc-button wc-button--primary" type="submit">Portal speichern</button></div>
</form>
<?php endif; ?>
<?php if($resolved): ?>
<p>Für die Portalabgabe laden Sie das Ergebnispaket herunter, laden die Dokumente im Kundenportal hoch und dokumentieren anschließend die Abgabe.</p>
<?php else: ?><p>Die Portalabgabe wird sichtbar, sobald die Freigabe geklärt ist.</p><?php endif; ?>
</div>
<div id="tender-submission-mail" data-submission-panel="mail" class="wc-stack wc-stack--vertical">
<div id="tender-guide-delivery"><?= $submissionContent['delivery']??'' ?></div>
<div id="tender-guide-links"><?= $submissionContent['links']??'' ?></div>
</div>
</div>
<script src="/assets/admin/tender-submission-tabs.js?v=<?= e($asset('tender-submission-tabs.js')) ?>" defer></script>
