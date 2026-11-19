<?php
use App\Admin\Ui;
$labels=[0=>'Kein Zugriff',1=>'Nur Info',2=>'Leserecht',3=>'Schreibrecht'];
$scopeLabel=static fn(string $code): string=>['leads'=>'Leads','offers'=>'Angebote','offers.delivery.reconcile'=>'Angebotsversand klären','revenue'=>'Umsätze'][$code]??\App\Tenancy\TenantTenderPermissionCatalog::label($code);
$statusLabels=['active'=>'Aktiv','locked'=>'Gesperrt','disabled'=>'Deaktiviert','invited'=>'Eingeladen'];
$editor=static function(string $type,int $subject,?int $current,bool $disabled,string $name) use($form,$labels,$panel): void {
    if ($disabled) { echo Ui::badge('Nicht bearbeitbar', 'neutral', 'lock');return; }
    $fields=$form($type,$subject,$current);
    ?>
<?= Ui::button('Mandanten & Rechte','/system/settings/tenant-rights','secondary','arrow-left') ?>
    <form method="post" action="/system/tenant-permissions" class="wc-stack wc-stack--vertical">
    <?= csrf_field() ?>
    <input type="hidden" name="context" value="<?= e($fields['context']) ?>">
    <input type="hidden" name="signature" value="<?= e($fields['signature']) ?>">
    <?php
    $options=['inherit'=>$type==='user_override'?'Rollenstandard wiederherstellen':'Keinen Standard hinterlegen'];
    foreach($labels as $level=>$text) { if($level<=(int)$panel['context']['max_access_level'])$options[$level]=$text; }
    $fieldId='permission-'.$type.'-'.$subject;
    ?>
    <div class="wc-field">
        <label class="wc-field__label" for="<?= e($fieldId) ?>">Zugriffsstufe</label>
        <?= Ui::dropdown('level',$options,$current===null?'inherit':(string)$current,$fieldId,['aria-label'=>'Berechtigung für '.$name]) ?>
    </div>
    <?= Ui::button('Speichern','','secondary','check',['type'=>'submit','aria-label'=>'Berechtigung für '.$name.' speichern']) ?>
    </form>
    <?php
};
page_start('Mandantenrechte','Rollenstandards und persönliche Ausnahmen verwalten.');
?>
<div class="wc-stack wc-stack--vertical">
<?= Ui::alert('Änderungen wirken in den angeschlossenen Bereichen. Persönliche Ausnahmen haben Vorrang vor Rollenstandards.','info','Rollen und Ausnahmen') ?>
<nav class="wc-stack" aria-label="Rechteverwaltung">
<?= Ui::button('Rollenrechte · Angebote','/system/tenant-role-actions','secondary','settings') ?>
<?= Ui::button('Verwaltungsbereiche','/system/tenant-permissions','secondary','arrow-left') ?>
</nav>
<?php if(!$panel): ?>
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Verwaltungsbereiche</h2><p class="wc-section__subtitle">Wählen Sie den Mandanten und Datenbereich. Vorbereitete Bereiche können konfiguriert werden, bleiben aber operativ gesperrt.</p></div></header><div class="wc-section__body"><ul><?php foreach($contexts as $context): ?>
<li><a href="/system/tenant-permissions?<?= e(http_build_query(['tenant'=>$context['tenant_id'],'scope'=>$context['scope_code']])) ?>"><?= e($context['name'].' · '.$scopeLabel($context['scope_code'])) ?></a> · bis <?= e($labels[(int)$context['max_access_level']]) ?> · <?= Ui::badge(!empty($context['is_enabled'])?'Operativ freigegeben':'Vorbereitet, operativ gesperrt',!empty($context['is_enabled'])?'success':'neutral',!empty($context['is_enabled'])?'check':'lock') ?></li>
<?php endforeach; ?></ul></div></section>
<?php else: ?>
<div class="wc-stack">
<?= Ui::badge($panel['context']['name'],'neutral','world') ?>
<?= Ui::badge($scopeLabel($scope),'neutral','folder') ?>
<?= Ui::badge('Verwaltung bis '.$labels[(int)$panel['context']['max_access_level']],'neutral','lock') ?>
<?= Ui::badge(!empty($panel['context']['is_enabled'])?'Operativ freigegeben':'Vorbereitet, operativ gesperrt',!empty($panel['context']['is_enabled'])?'success':'neutral',!empty($panel['context']['is_enabled'])?'check':'lock') ?>
</div>
<?php if($error!==''): ?><?= Ui::alert($error,'danger','Änderung nicht gespeichert') ?><?php elseif(isset($_GET['saved'])): Ui::alertSaved(); endif; ?>
<section class="wc-section" aria-labelledby="permission-users">
<header class="wc-section__header"><span class="wc-section__icon" uk-icon="users" aria-hidden="true"></span><div class="wc-section__heading">
<h2 class="wc-section__title" id="permission-users">Benutzerrechte</h2>
<p class="wc-section__subtitle">Persönliche Ausnahmen ersetzen den Rollenstandard.<?php if(empty($panel['context']['is_sysadmin'])): ?> Eigene Rechte sind nicht bearbeitbar.<?php endif; ?></p>
</div></header><div class="wc-section__body wc-stack wc-stack--vertical">
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive">
<thead><tr><th>Benutzer</th><th>Rollenstandard und Herkunft</th><th>Persönliche Ausnahme</th><th>Wirksam</th><th>Ändern</th></tr></thead><tbody>
<?php foreach($panel['users'] as $user): $d=$user['decision']; ?>
<tr><td data-label="Benutzer"><?= e($user['name']?:$user['username']) ?><br><small><?= e($statusLabels[$user['status']]??$user['status']) ?></small></td>
<td data-label="Rollenstandard und Herkunft"><?= e($labels[$d->roleDefault->value]) ?><?php foreach($d->roleSources as $source): ?><br><small><?= e($source['name'].': '.$labels[$source['level']->value]) ?></small><?php endforeach; ?></td>
<td data-label="Persönliche Ausnahme"><?= $d->override!==null?'<strong>Ausnahme: '.e($labels[$d->override->value]).'</strong>':'Rollenstandard verwenden' ?></td>
<td data-label="Wirksam"><strong><?= e($labels[$d->effective->value]) ?></strong></td>
<td data-label="Ändern"><?php $editor('user_override',(int)$user['id'],$d->override?->value,((int)$user['id']===$actor && empty($panel['context']['is_sysadmin'])) || $user['status']!=='active' || ($d->override?->value??0)>(int)$panel['context']['max_access_level'], $user['name']?:$user['username']); ?></td></tr>
<?php endforeach; ?></tbody></table></div>
<p class="wc-field__help">Bis zu 200 aktive Mitgliedschaften. „Kein Zugriff“ sperrt ausdrücklich; „Rollenstandard wiederherstellen“ entfernt die Ausnahme.</p>
<?php if(!$panel['users']): ?><?= Ui::emptyState('Keine aktiven Mitgliedschaften','In diesem Mandanten sind keine Benutzer zugeordnet.','users') ?><?php endif; ?>
</div></section>
<section class="wc-section" aria-labelledby="permission-roles"><header class="wc-section__header"><span class="wc-section__icon" uk-icon="settings" aria-hidden="true"></span><div class="wc-section__heading"><h2 class="wc-section__title" id="permission-roles">Rollenstandards</h2><p class="wc-section__subtitle">Änderungen wirken auf Benutzer, die den Standard erben. Persönliche Ausnahmen bleiben bestehen.</p></div></header><div class="wc-section__body wc-stack wc-stack--vertical">
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th>Rolle</th><th>Standard</th><th>Ändern</th></tr></thead><tbody>
<?php foreach($panel['roles'] as $role): $level=$role['access_level']===null?null:(int)$role['access_level']; ?>
<tr><td data-label="Rolle"><?= e($role['name']) ?></td><td data-label="Standard"><?= $level===null?'Kein Standard hinterlegt':e($labels[$level]) ?></td><td data-label="Ändern"><?php $editor('role_default',(int)$role['id'],$level,(bool)$role['own_role'] || ($level??0)>(int)$panel['context']['max_access_level'],$role['name']); ?>
<?php if(!empty($panel['approvalPolicyAvailable'])&&!$role['own_role']&&(int)$panel['context']['max_access_level']===3):
$policyValue=isset($role['approval_required'])?(int)$role['approval_required']:null;$policyFields=$form('approval_requirement',(int)$role['id'],$policyValue); ?>
<form method="post" class="wc-stack wc-stack--vertical" data-role-approval-policy>
<?= csrf_field() ?><input type="hidden" name="context" value="<?= e($policyFields['context']) ?>"><input type="hidden" name="signature" value="<?= e($policyFields['signature']) ?>">
<label class="wc-field"><span class="wc-field__label">Freigabepflicht</span><select class="wc-select" name="level">
<?php foreach(['inherit'=>'Allgemeinen Rollenstandard verwenden','1'=>'Freigabe erforderlich','0'=>'Keine Freigabe erforderlich'] as $key=>$text): ?><option value="<?= e($key) ?>"<?= ($policyValue===null?'inherit':(string)$policyValue)===(string)$key?' selected':'' ?>><?= e($text) ?></option><?php endforeach; ?>
</select></label><button class="wc-button wc-button--secondary" type="submit">Freigaberegel speichern</button></form>
<?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div>
<p class="wc-field__help">Bis zu 200 Rollen.<?php if(empty($panel['context']['is_sysadmin'])): ?> Eigene Rollenstandards sind nicht bearbeitbar.<?php endif; ?></p>
<?php if(!$panel['roles']): ?><?= Ui::emptyState('Keine Rollen','Für diesen Mandanten wurden noch keine Rollen angelegt.','settings') ?><?php endif; ?>
</div></section>
<section class="wc-section" aria-labelledby="permission-history"><header class="wc-section__header"><span class="wc-section__icon" uk-icon="history" aria-hidden="true"></span><div class="wc-section__heading"><h2 class="wc-section__title" id="permission-history">Änderungshistorie</h2><p class="wc-section__subtitle">Letzte 50 Änderungen in diesem Bereich · Zeitangaben in UTC</p></div></header><div class="wc-section__body">
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th>Zeit (UTC)</th><th>Bearbeiter</th><th>Ziel</th><th>Vorher</th><th>Nachher</th></tr></thead><tbody>
<?php foreach($panel['history'] as $event): $unset=$event['change_type']==='user_override'?'Rollenstandard verwenden':'Kein Standard hinterlegt'; ?>
<tr><td data-label="Zeit (UTC)"><?= e($event['occurred_at']) ?></td><td data-label="Bearbeiter">Benutzer #<?= (int)$event['actor_id'] ?></td><td data-label="Ziel"><?= $event['change_type']==='user_override'?'Benutzer':'Rolle' ?> #<?= (int)$event['subject_id'] ?></td><td data-label="Vorher"><?= e($event['before_level']===null?$unset:$labels[(int)$event['before_level']]) ?></td><td data-label="Nachher"><?= e($event['after_level']===null?$unset:$labels[(int)$event['after_level']]) ?></td></tr>
<?php endforeach; ?></tbody></table></div>
<?php if(!$panel['history']): ?><?= Ui::emptyState('Noch keine Änderungen','Gespeicherte Rechteänderungen werden hier protokolliert.','history') ?><?php endif; ?>
</div></section>
<?php endif; ?></div><?php page_end(); ?>
