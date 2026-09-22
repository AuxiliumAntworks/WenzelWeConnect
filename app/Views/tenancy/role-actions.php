<?php
use App\Admin\Ui;
use App\Tenancy\OfferRoleDraftCatalog;
$labels=['open'=>'Noch offen','allow'=>'Erlauben','deny'=>'Verweigern'];
page_start('Rollenrechte · Angebote','Funktionsrechte je Rolle festlegen.');
?>
<div class="wc-stack wc-stack--vertical">
<?= Ui::alert('Gespeicherte Entwürfe ändern noch keine Zugriffe auf Angebote.','info','Lokaler Rollenentwurf') ?>
<nav class="wc-stack" aria-label="Rechteverwaltung">
<?php if($tenant): ?><?= Ui::button('Außendienst-Einstellung','/system/tenant-offer-settings?tenant='.(int)$tenant,'secondary','settings') ?><?= Ui::button('Angebote prüfen',(\App\Tenancy\OfferReadMode::enabled() ? '/system/offers?tenant=' : '/system/tenant-offers?tenant=').(int)$tenant,'secondary','file-text') ?><?php endif; ?><?= Ui::button('Datenstufen und Benutzer','/system/tenant-permissions','secondary','arrow-left') ?></nav>
<?php if($error!==''): ?><?= Ui::alert($error,'danger','Entwurf nicht gespeichert') ?><?php elseif(isset($_GET['saved'])): Ui::alertSaved(); endif; ?>
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Mandant und Rolle</h2></div></header><div class="wc-section__body wc-stack wc-stack--vertical">
<?php foreach($contexts as $context): ?>
<a href="/system/tenant-role-actions?tenant=<?= (int)$context['tenant_id'] ?>"><?= e($context['name']) ?> · Angebote</a>
<?php endforeach; ?>
<?php if($panel): ?>
<?= Ui::badge($panel['context']['name'],'neutral','world') ?>
<ul><?php foreach($panel['roles'] as $role): ?><li><a href="/system/tenant-role-actions?<?= e(http_build_query(['tenant'=>$tenant,'role'=>$role['id']])) ?>"><?= e($role['name']) ?></a></li><?php endforeach; ?></ul>
<?php if(!$panel['roles']): ?><?= Ui::emptyState('Keine Rollen','Für diesen Mandanten sind keine Rollen angelegt.','users') ?><?php endif; ?>
<?php endif; ?></div></section>
<?php if($panel && $panel['role']): $role=$panel['role']; ?>
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title"><?= e($role['name']) ?> · Angebotsfunktionen</h2><p class="wc-section__subtitle"><?= $panel['revision']?'Gespeicherter Entwurf · Version '.(int)$panel['revision']:'Noch nicht gespeicherte Ausgangswerte' ?> · 39 Funktionen</p></div></header><div class="wc-section__body wc-stack wc-stack--vertical">
<p><?= isset(OfferRoleDraftCatalog::ROLES[$role['code']])?'Ausgangswerte: fachlich festgelegter Rollenstandard. Änderungen hier werden als Entwurf gespeichert.':'Für diese Rolle ist kein Ausgangsstandard festgelegt.' ?></p>
<p>Eine Erlaubnis ersetzt keine Mandanten-, Objekt-, Status- oder Prüferprüfung. „Noch offen“ bedeutet keine Freigabe.</p>
<?php if($role['own_role']): ?><?= Ui::badge('Eigene Rolle: nicht bearbeitbar','neutral','lock') ?><?php endif; ?>
<form method="post" action="/system/tenant-role-actions" class="wc-stack wc-stack--vertical">
<?= csrf_field() ?><input type="hidden" name="context" value="<?= e($fields['context']) ?>"><input type="hidden" name="signature" value="<?= e($fields['signature']) ?>">
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th>Funktion</th><th>Rollenstandard</th></tr></thead><tbody>
<?php foreach(OfferRoleDraftCatalog::ACTIONS as $key=>$label): $id='action-'.str_replace('.','-',$key); ?>
<tr><td data-label="Funktion"><label for="<?= e($id) ?>"><?= e($label) ?></label><?php if(in_array($key,['approval.approve','approval.reject'],true)): ?><br><small>Zusätzlich nur als zugewiesener Prüfer.</small><?php endif; ?></td><td data-label="Rollenstandard">
<?php if($role['own_role']): ?><?= e($labels[$panel['decisions'][$key]]) ?><?php else: ?><?= Ui::dropdown('decisions['.$key.']',$labels,$panel['decisions'][$key],$id,['aria-label'=>$label]) ?><?php endif; ?>
</td></tr><?php endforeach; ?></tbody></table></div>
<?php if(!$role['own_role']): ?><?= Ui::button('Rollenentwurf speichern','','secondary','check',['type'=>'submit']) ?><?php endif; ?>
</form></div></section>
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Änderungshistorie</h2><p class="wc-section__subtitle">Letzte 20 gespeicherte Versionen · UTC</p></div></header><div class="wc-section__body">
<?php if(!$panel['history']): ?><?= Ui::emptyState('Noch keine Änderungen','Nach dem Speichern erscheinen die Änderungen hier.','history') ?><?php else: ?>
<ul><?php foreach($panel['history'] as $event): $before=json_decode($event['before_decisions'],true);$after=json_decode($event['after_decisions'],true); ?>
<li>Version <?= (int)$event['revision'] ?> · <?= e($event['occurred_at']) ?> · Benutzer #<?= (int)$event['actor_id'] ?>
<ul><?php $changed=false; foreach(OfferRoleDraftCatalog::ACTIONS as $key=>$label): if($before[$key]===$after[$key])continue;$changed=true; ?><li><?= e($label.': '.$labels[$before[$key]].' → '.$labels[$after[$key]]) ?></li><?php endforeach; ?><?php if(!$changed): ?><li>Ausgangswerte unverändert gespeichert.</li><?php endif; ?></ul></li>
<?php endforeach; ?></ul><?php endif; ?></div></section>
<?php endif; ?></div><?php page_end(); ?>
