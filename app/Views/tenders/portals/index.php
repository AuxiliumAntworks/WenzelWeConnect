<?php declare(strict_types=1);
page_start('Ausschreibungsportale','Kundenportale, Zugangsdaten und regelmäßige Login-Erinnerungen.');
$tenant=$tenant??0;
$portalFields=$portalFields??static fn(string $operation,array $row=[]):string=>'';
$portalUrl=static fn(string $path,array $params=[]):string=>$path.(($params+($tenant?['tenant'=>$tenant]:[]))?'?'.http_build_query($params+($tenant?['tenant'=>$tenant]:[])):'');
$value=static fn(string $key,string $default=''): string=>is_scalar($record[$key] ?? $default)?(string)($record[$key] ?? $default):$default;
$date=static fn(?string $v): string=>$v?date('d.m.Y',strtotime($v)):'—';
?>
<link rel="stylesheet" href="/assets/admin/offer-create-livesearch.css?v=2">
<link rel="stylesheet" href="/assets/admin/tender-portals.css?v=2">
<div class="w-actionbar"><h2 class="w-card-title">Portalliste</h2><div class="w-actions">
<a class="uk-button uk-button-default" href="<?= e($portalUrl('/system/tenders')) ?>"><span uk-icon="arrow-left"></span> Zurück zur Übersicht</a>
<?php if ($canEdit): ?><a class="uk-button w-primary" href="<?= e($portalUrl('/system/tenders/portals')) ?>#portal-editor"><span uk-icon="plus"></span> Portal anlegen</a><?php endif; ?>
</div></div>
<?php if (isset($_GET['saved'])): ?><div class="uk-alert-success" role="status">Portal gespeichert.</div><?php endif; ?>
<?php if (isset($_GET['login_saved'])): ?><div class="uk-alert-success" role="status">Login bestätigt. Der nächste Termin wurde anhand des Intervalls gesetzt.</div><?php endif; ?>
<?php if ($error!==''): ?><div class="uk-alert-danger" role="alert"><?= e($error) ?> Ein neu eingegebenes Passwort bitte erneut eingeben.</div><?php endif; ?>
<form method="get" class="wc-section uk-margin-bottom"><div class="wc-section__body wc-form-grid wc-form-grid--2">
<?php if($tenant): ?><input type="hidden" name="tenant" value="<?= (int)$tenant ?>"><?php endif; ?><label class="wc-field"><span>Suche</span><input class="wc-input" type="search" name="q" value="<?= e($query) ?>" placeholder="Portal, Kunde oder Benutzername"></label>
<label class="wc-field"><span>Anzeige</span><select class="wc-select" name="due"><option value="0">Alle Portale</option><option value="1"<?= $dueOnly?' selected':'' ?>>Nur fällige Logins</option></select></label>
<div class="wc-actions"><button class="wc-button wc-button--secondary" type="submit">Filtern</button><a class="wc-button wc-button--ghost" href="<?= e($portalUrl('/system/tenders/portals')) ?>">Zurücksetzen</a></div>
</div></form>
<p><?= (int)$listing['total'] ?> Portale · Seite <?= (int)$listing['page'] ?> von <?= (int)$listing['pages'] ?></p>
<div class="wc-stack wc-stack--vertical" data-portal-list>
<?php foreach ($listing['rows'] as $row): $due=$row['is_active'] && $row['next_login_due'] && $row['next_login_due']<=date('Y-m-d'); ?>
<details class="wc-section w-portal-entry" id="portal-<?= (int)$row['id'] ?>">
    <summary class="w-portal-entry__summary"><span class="w-portal-entry__name"><?= e($row['name']) ?></span><span class="w-portal-entry__customer"><?= e($row['customer_name']) ?></span><span class="w-portal-entry__toggle" aria-hidden="true">⌄</span></summary>
    <div class="wc-section__body">
    <p><span class="uk-label <?= !$row['is_active']?'w-badge-inactive':($due?'uk-label-warning':'w-badge-active') ?>"><?= !$row['is_active']?'Inaktiv':($due?'Login fällig':'Aktiv') ?></span></p>
    <div class="wc-form-grid wc-form-grid--2">
        <div><strong>Kunde</strong><p><a href="/system/customers/show?id=<?= (int)$row['customer_id'] ?>"><?= e($row['customer_name']) ?></a></p>
        <a class="wc-button wc-button--secondary" href="<?= e($row['url']) ?>" target="_blank" rel="noopener noreferrer">Portal öffnen <span uk-icon="push" aria-hidden="true"></span></a></div>
        <div><strong>Zugangsdaten</strong><p>Benutzername: <?= e($row['username'] ?: '—') ?></p>
        <?php if ($canReveal && $row['has_password']): ?><form method="post" action="<?= e($portalUrl('/system/tenders/portals/credentials')) ?>" data-portal-password-form><?= csrf_field() ?><?= $portalFields('credentials',$row) ?><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><button class="wc-button wc-button--secondary" type="submit">Passwort anzeigen</button><output class="wc-field__help" data-password-output aria-live="polite"></output></form>
        <?php else: ?><p><?= $row['has_password']?'Passwort hinterlegt · Anzeige nur mit Berechtigung':'Kein Passwort hinterlegt' ?></p><?php endif; ?></div>
        <div><strong>Zuständig</strong><p><?= e(\App\Services\PersonNameService::admin(['name'=>$row['responsible_name']])) ?></p></div>
        <div><strong>Login-Erinnerung</strong><p><?= $row['login_interval_days']?'Alle '.(int)$row['login_interval_days'].' Tage · nächster Login: '.e($date($row['next_login_due'])):'Keine regelmäßige Erinnerung' ?><br>Letzter bestätigter Login: <?= e($date($row['last_login_at'])) ?></p>
        <?php if ($row['mail_error']): ?><p class="wc-field__help"><?= e($row['mail_error']) ?></p><?php endif; ?></div>
    </div>
    <?php if ($canEdit): ?><div class="wc-actions"><a class="wc-button wc-button--secondary" href="<?= e($portalUrl('/system/tenders/portals',['id'=>(int)$row['id']])) ?>#portal-editor">Bearbeiten</a>
    <?php if ($row['is_active']): ?><form method="post" action="<?= e($portalUrl('/system/tenders/portals/login')) ?>"><?= csrf_field() ?><?= $portalFields('login',$row) ?><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><input type="hidden" name="revision" value="<?= (int)$row['revision'] ?>"><button class="wc-button wc-button--primary" type="submit">Login durchgeführt</button></form><?php endif; ?>
    </div><?php endif; ?>
    </div>
</details>
<?php endforeach; ?>
</div>
<?php if (!$listing['rows']): ?><div class="uk-alert-primary">Keine Portale zur aktuellen Auswahl vorhanden.</div><?php endif; ?>
<nav class="wc-actions uk-margin" aria-label="Seiten der Portalliste">
<?php foreach (['Vorherige Seite'=>$listing['page']-1,'Nächste Seite'=>$listing['page']+1] as $label=>$page): if ($page<1 || $page>$listing['pages']) { continue; } ?><a class="wc-button wc-button--secondary" href="?<?= e(http_build_query(['q'=>$query,'due'=>(int)$dueOnly,'page'=>$page]+($tenant?['tenant'=>$tenant]:[]))) ?>"><?= e($label) ?></a><?php endforeach; ?>
</nav>
<?php if ($canEdit): ?>
<form id="portal-editor" method="post" action="<?= e($portalUrl('/system/tenders/portals')) ?>" class="wc-section uk-margin-top" autocomplete="off">
<div class="wc-section__header"><h2 class="wc-section__heading"><?= !empty($record['id'])?'Portal bearbeiten':'Portal anlegen' ?></h2></div>
<div class="wc-section__body">
<?= csrf_field() ?><?= $portalFields('index',$record) ?><input type="hidden" name="id" value="<?= (int)($record['id'] ?? 0) ?>"><input type="hidden" name="revision" value="<?= (int)($record['revision'] ?? 0) ?>">
<div class="wc-form-grid wc-form-grid--2">
<label class="wc-field"><span>Portalname *</span><input class="wc-input" name="name" maxlength="180" value="<?= e($value('name')) ?>" required></label>
<div class="wc-field w-offer-live-field" data-portal-customer>
    <div class="w-offer-live-label"><label for="portal-customer-search">Kunde *</label><span><span uk-icon="search"></span> Livesuche</span></div>
    <div class="w-offer-search-control">
        <span class="w-offer-search-control__icon" uk-icon="search"></span>
        <input class="uk-input" type="search" id="portal-customer-search" value="<?= e($value('customer_name')) ?>" autocomplete="off" required placeholder="Firmenname, Kundennummer oder Ort …" role="combobox" aria-autocomplete="list" aria-controls="portal-customer-results" aria-expanded="false">
        <button class="w-offer-search-clear" type="button" data-customer-clear aria-label="Unternehmen entfernen"><span uk-icon="close"></span></button>
        <div id="portal-customer-results" data-customer-results class="w-offer-live-results" role="listbox" aria-label="Unternehmen"></div>
    </div>
    <?php // Label, control and supporting content occupy the three shared subgrid rows. ?>
    <div>
        <input type="hidden" name="customer_id" value="<?= (int)($record['customer_id'] ?? 0) ?>" data-customer-subline="<?= e($value('customer_subline')) ?>">
        <div data-customer-selected class="w-offer-selected-value" aria-live="polite"></div>
    </div>
</div>
<label class="wc-field"><span>Portal-Link *</span><input class="wc-input" type="url" name="url" maxlength="2048" value="<?= e($value('url')) ?>" required placeholder="https://"></label>
<label class="wc-field"><span>Zuständiger Benutzer *</span><select class="wc-select" name="responsible_user_id" required><option value="">Bitte auswählen</option><?php foreach ($users as $user): ?><option value="<?= (int)$user['id'] ?>"<?= (int)$value('responsible_user_id',(string)$currentUserId)===(int)$user['id']?' selected':'' ?>><?= e($user['name']) ?></option><?php endforeach; ?></select></label>
<label class="wc-field"><span>Benutzername</span><input class="wc-input" name="username" maxlength="255" value="<?= e($value('username')) ?>" autocomplete="off"></label>
<label class="wc-field"><span><?= !empty($record['id'])?'Neues Passwort':'Passwort' ?></span><input class="wc-input" type="password" name="password" maxlength="4096" autocomplete="new-password"><small class="wc-field__help">Leer lassen behält das vorhandene Passwort bei.</small></label>
<?php if (!empty($record['id'])): ?><label><input class="uk-checkbox" type="checkbox" name="clear_password" value="1"> Hinterlegtes Passwort entfernen</label><?php endif; ?>
</div>
<hr>
<label><input class="uk-checkbox" type="checkbox" name="reminder_enabled" value="1" data-reminder-enabled<?= (isset($record['reminder_enabled'])?!empty($record['reminder_enabled']):!empty($record['login_interval_days']))?' checked':'' ?>> Regelmäßige Login-Erinnerung per E-Mail und in WeConnect</label>
<div class="wc-form-grid wc-form-grid--2 uk-margin" data-reminder-fields>
<label class="wc-field"><span>Intervall in Tagen *</span><input class="wc-input" type="number" name="login_interval_days" min="1" max="3650" value="<?= e($value('login_interval_days','30')) ?>"></label>
<label class="wc-field"><span>Nächster Login am *</span><input class="wc-input" type="date" name="next_login_due" value="<?= e($value('next_login_due',date('Y-m-d',strtotime('+30 days')))) ?>"></label>
</div>
<p class="wc-field__help">Das Intervall vor Ablauf der vom Portal erlaubten Inaktivität wählen. Eine E-Mail je fälligem Termin; die Erinnerung im Dashboard bleibt bis zur Bestätigung bestehen. „Login durchgeführt“ setzt den nächsten Termin ab heute.</p>
<label><input class="uk-checkbox" type="checkbox" name="is_active" value="1"<?= !isset($record['is_active']) || !empty($record['is_active'])?' checked':'' ?>> Portal aktiv</label>
<div class="wc-actions uk-margin-top"><button class="wc-button wc-button--primary" type="submit">Portal speichern</button><a class="wc-button wc-button--secondary" href="<?= e($portalUrl('/system/tenders/portals')) ?>">Abbrechen</a></div>
</div></form>
<?php endif; ?>
<script src="/assets/admin/tender-portals.js?v=<?= e(substr((string)hash_file('sha256', dirname(__DIR__, 4).'/public/assets/admin/tender-portals.js'), 0, 16)) ?>" defer></script>
<?php page_end(); ?>
