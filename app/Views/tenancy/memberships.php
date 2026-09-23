<?php
use App\Admin\Ui;
$statusLabel=static fn($value)=>match($value){'active'=>'Aktiv','disabled'=>'Gesperrt','unassigned'=>'Nicht zugeordnet',default=>'Gesperrt'};
page_start('Mandantenmitglieder','Benutzer zuordnen und vorhandene Mandantenrollen vergeben.');
?>
<div class="wc-stack wc-stack--vertical">
<?= Ui::alert('Eine aktive Mitgliedschaft schaltet den Mandanten nicht operativ frei. Globale Benutzerrollen werden nicht übernommen. Persönliche Rechteausnahmen bleiben bestehen.','info','Benutzerzuordnung') ?>
<nav class="wc-stack" aria-label="Mandanten">
<?php foreach($registry['tenants'] as $t): ?><?= Ui::button($t['name'],'/system/settings/tenant-memberships?tenant='.(int)$t['id'].($user?'&user='.$user:''),$tenant===(int)$t['id']?'primary':'secondary') ?><?php endforeach; ?>
<?= Ui::button('Mandantenpflege','/system/settings/tenants','secondary','arrow-left') ?></nav>
<?php if(!$panel): ?><?= Ui::emptyState('Mandant auswählen','Wähle den Mandanten, dessen Mitgliedschaften du bearbeiten möchtest.','users') ?>
<?php else: ?>
<?= Ui::badge($panel['target']['name'].' · '.((int)$panel['target']['access_enabled']?'Lokal aktiviert':'Operativ deaktiviert'),'neutral') ?>
<?php if(isset($_GET['saved'])): Ui::alertSaved(); endif; ?>
<?php if($panel['user']): $target=$panel['user'];$self=$actor===$user&&empty($panel['is_sysadmin']); ?>
<section class="wc-section" id="membership-form"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title"><?= e($target['name']?:$target['username']) ?></h2></div></header><div class="wc-section__body">
<p>Benutzerkonto: <?= e($statusLabel($target['account_status'])) ?> · Persönliche Rechteausnahmen: <?= (int)$panel['override_count'] ?></p>
<?= Ui::alert('Mehrere Rollen kombinieren ihre Freigaben. Persönliche Ausnahmen können diese ändern und gelten bei erneuter Aktivierung wieder. Eine aktive Mitgliedschaft ohne Rolle kann durch persönliche Ausnahmen bereits Rechte erhalten.','info','Wirksame Rechte') ?>
<?php if($self): ?><?= Ui::alert('Eigene Mitgliedschaften und Rollen muss ein anderer Mandantenadministrator ändern.','info','Selbstschutz') ?><?php endif; ?>
<form method="post" action="/system/settings/tenant-memberships" class="wc-stack wc-stack--vertical">
<?= csrf_field() ?><?php foreach($fields as $k=>$v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?>
<div role="group" aria-label="Mitgliedschaft" class="wc-stack"><strong>Mitgliedschaft</strong>
<label class="wc-check"><input class="wc-check__control" type="radio" name="status" value="active" <?= $panel['state']['status']==='active'?'checked':'' ?> <?= $self||$target['account_status']!=='active'?'disabled':'' ?>><span class="wc-check__text">Aktiv</span></label>
<label class="wc-check"><input class="wc-check__control" type="radio" name="status" value="disabled" <?= $panel['state']['status']!=='active'?'checked':'' ?> <?= $self?'disabled':'' ?>><span class="wc-check__text">Gesperrt</span></label>
</div>
<div role="group" aria-label="Mandantenrollen" class="wc-stack wc-stack--vertical"><strong>Rollen in <?= e($panel['target']['name']) ?></strong>
<?php if(!$panel['roles']): ?><p>Noch keine Rollen für diesen Mandanten eingerichtet. Es werden keine Rollen anderer Mandanten übernommen.</p><?php endif; ?>
<?php foreach($panel['roles'] as $role): ?><?= Ui::checkbox('roles[]',$role['name'],in_array((int)$role['id'],$panel['state']['roles'],true),(string)$role['id'],'',['id'=>'membership-role-'.(int)$role['id'],'disabled'=>$self]) ?><?php endforeach; ?>
</div>
<?php if(!$self): ?><?= Ui::button('Zuordnung speichern','','secondary','check',['type'=>'submit']) ?><?php endif; ?>
<?= Ui::button('Aktionsrechte prüfen','/system/settings/tenant-rights?tenant='.$tenant.'&user='.$user,'secondary','users') ?>
</form></div></section>
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Änderungshistorie</h2></div></header><div class="wc-section__body">
<?php if(!$panel['membership_history']): ?><p>Noch keine Änderungen an dieser Zuordnung protokolliert.</p><?php endif; ?>
<ul><?php foreach($panel['membership_history'] as $event): $before=json_decode($event['before_values'],true);$after=json_decode($event['after_values'],true); ?><li><?= e($event['occurred_at']) ?> · Benutzer #<?= (int)$event['actor_id'] ?> · <?= e($statusLabel($before['status']).' → '.$statusLabel($after['status'])) ?> · Rollen-IDs: <?= e(implode(', ',$before['roles'])?:'keine') ?> → <?= e(implode(', ',$after['roles'])?:'keine') ?></li><?php endforeach; ?></ul>
</div></section>
<?php endif; ?>
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Benutzerzuordnungen</h2></div></header><div class="wc-section__body"><div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th>Benutzer</th><th>Konto</th><th>Mitgliedschaft</th><th>Aktion</th></tr></thead><tbody>
<?php foreach($panel['users'] as $u): ?><tr><td data-label="Benutzer"><?= e($u['name']?:$u['username']) ?></td><td data-label="Konto"><?= e($statusLabel($u['account_status'])) ?></td><td data-label="Mitgliedschaft"><?= e(match($u['membership_status']){'active'=>'Aktiv','disabled'=>'Gesperrt',default=>'Nicht zugeordnet'}) ?></td><td data-label="Aktion"><?= Ui::button('Zuordnung bearbeiten','/system/settings/tenant-memberships?tenant='.$tenant.'&user='.(int)$u['id'].'#membership-form','secondary','file-edit') ?></td></tr><?php endforeach; ?>
</tbody></table></div></div></section>
<?php endif; ?></div><?php page_end(); ?>
