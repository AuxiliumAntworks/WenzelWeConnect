<?php
use App\Admin\Ui;
page_back_action('/system/users', 'Zurück zur Benutzerübersicht');
page_start('Geräteanträge', 'Offene Geräteanträge prüfen und als Sysadmin freigeben oder ablehnen.');
if ($error !== '') { echo '<div class="uk-alert-danger" role="alert">'.e($error).'</div>'; }
if (isset($_GET['decided'])) { echo '<div class="uk-alert-success" role="status">Die Entscheidung wurde gespeichert.</div>'; }
$hasNext=count($requests)>50;
$requests=array_slice($requests,0,50);
if (!$requests && $error === '') { echo Ui::emptyState('Keine offenen Geräteanträge', 'Es liegen keine gültigen offenen Anträge auf dieser Seite vor.', 'check'); }
foreach ($requests as $request): ?>
<section class="wc-section uk-margin-bottom">
    <div class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title uk-text-break">Antrag #<?= (int)$request['id'] ?> · <?= e($request['device_label']) ?></h2></div></div>
    <div class="wc-section__body">
        <div class="wc-form-grid">
            <div class="wc-field"><span class="wc-field__label">Benutzerkonto</span><div class="wc-field__value"><?= e((string)$request['name']) ?><br><?= e((string)$request['email']) ?></div></div>
            <div class="wc-field"><span class="wc-field__label">Kontostatus</span><div class="wc-field__value"><?= e($request['user_status']==='active'?'Aktiv':'Nicht aktiv') ?></div></div>
            <div class="wc-field"><span class="wc-field__label">Beantragt am</span><div class="wc-field__value"><?= e($request['created_at']) ?></div></div>
            <div class="wc-field"><span class="wc-field__label">Gültig bis</span><div class="wc-field__value"><?= e($request['expires_at']) ?></div></div>
            <div class="wc-field"><span class="wc-field__label">Netzwerkadresse beim Antrag</span><div class="wc-field__value"><?= e($request['requested_ip']) ?></div></div>
            <div class="wc-field"><span class="wc-field__label">Browserangabe</span><div class="wc-field__value"><?= e($request['user_agent']) ?></div></div>
        </div>
        <p class="w-muted">Die Freigabe gilt ausschließlich für den im Antrag bestätigten Geräteschlüssel. Gerätebezeichnung und Browserangabe stammen vom Antragsteller.</p>
        <form method="post" action="/system/users/device-requests" class="wc-actions">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$request['id'] ?>">
            <button class="wc-button wc-button--primary" name="decision" value="approved" type="submit">Gerät freigeben</button>
            <button class="wc-button wc-button--secondary" name="decision" value="rejected" type="submit">Antrag ablehnen</button>
        </form>
    </div>
</section>
<?php endforeach;
if ($page>1 || $hasNext): ?>
<nav class="wc-pagination" aria-label="Seiten der Geräteanträge"><div class="wc-pagination__links">
<?php if($page>1): ?><a class="wc-pagination__link" href="?page=<?= $page-1 ?>">Vorherige Seite</a><?php endif ?>
<span class="wc-pagination__link" aria-current="page">Seite <?= $page ?></span>
<?php if($hasNext): ?><a class="wc-pagination__link" href="?page=<?= $page+1 ?>">Nächste Seite</a><?php endif ?>
</div></nav>
<?php endif;
page_end();
