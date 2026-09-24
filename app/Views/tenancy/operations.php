<?php
use App\Admin\Ui;
use App\Tenancy\{TenantMailCatalog as Mail,TenantNumberService as Numbers};
page_start($area==='mail'?'Mailversand je Mandant':'Nummernkreise je Mandant','Getrennte Einstellungen und nachvollziehbare Änderungen.');
$hidden=static function()use($fields){echo csrf_field();foreach($fields as $key=>$value)echo '<input type="hidden" name="'.e($key).'" value="'.e($value).'">';};
$write=(bool)$panel['target']['can_write'];
$historyValues=static function(array $values)use($area):array{
    $out=[];foreach($values as $key=>$value){
        if($area==='numbering'){foreach($value as $field=>$entry)$out[(Numbers::KINDS[$key]??$key).' · '.(['prefix'=>'Präfix','format'=>'Format'][$field]??$field)]=(string)$entry;}
        else $out[Mail::FIELDS[$key][0]??$key]=is_bool($value)?($value?'Ja':'Nein'):($key==='transport'?(Mail::TRANSPORTS[$value]??$value):(string)$value);
    }return $out;
};
?>
<link rel="stylesheet" href="/assets/admin/tenant-design.css">
<script src="/assets/admin/tenant-design.js" defer></script>
<div class="wc-stack wc-stack--vertical">
<div class="w-tabs-shell"><nav class="w-tabs-nav wc-tenant-switcher" aria-label="Mandanten">
<?php foreach($panel['contexts'] as $context): ?><a class="w-tab-button" href="<?= e('/system/settings/tenant-operations?'.http_build_query(['tenant'=>$context['id'],'area'=>$area])) ?>" <?= (int)$context['id']===$tenant?'aria-current="page"':'' ?>><?= e($context['name']) ?></a><?php endforeach; ?>
</nav></div>
<div class="wc-stack"><?= Ui::badge($panel['target']['name'],'neutral','world') ?><?php if($panel['primary']): ?><?= Ui::badge('Primärer Mandant: '.$panel['primary']['name'],'neutral') ?><?php endif; ?></div>
<nav class="wc-stack" aria-label="Einstellungsbereiche"><?= Ui::button('Mailversand','/system/settings/tenant-operations?tenant='.$tenant.'&area=mail','secondary','mail') ?><?= Ui::button('Nummernkreise','/system/settings/tenant-operations?tenant='.$tenant.'&area=numbering','secondary','list') ?><?= Ui::button('Mandantenpflege','/system/settings/tenants','secondary','world') ?></nav>
<?= Ui::alert('Lokale Mandantenkonfiguration. Externer Versand bleibt gesperrt. Bestehende Fachabläufe werden noch an die neuen Mandantenprofile und Nummernkreise angeschlossen.','info','Lokale Testinstallation') ?>
<?php if(isset($_GET['saved'])): Ui::alertSaved(); endif; ?>
<?php if($draft):$proposed=$draft['proposal']; ?>
<section class="wc-section"><header class="wc-section__header"><h2 class="wc-section__title">Änderungen prüfen</h2></header><div class="wc-section__body">
<p><?= e($proposed['reason']) ?> · <?= e($panel['target']['name']) ?></p>
<?php if($area==='mail'&&$proposed['source']): ?><?= Ui::alert('Absender, Antwortadresse und Archiv-BCC werden mitkopiert. Bitte für den Zielmandanten prüfen. Zugangsdaten und OAuth-Verbindungen werden nicht übernommen; ein vorhandenes SMTP-Kennwort im Ziel wird entfernt.','warning','Übernahme vom primären Mandanten') ?><?php endif; ?>
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th>Einstellung</th><th>Bisher</th><th>Vorschau</th></tr></thead><tbody>
<?php if($area==='mail'):foreach(Mail::FIELDS as $key=>$field):if($panel['values'][$key]===$proposed['values'][$key])continue; ?>
<tr><td data-label="Einstellung"><?= e($field[0]) ?></td><td data-label="Bisher"><?= e($key==='transport'?Mail::TRANSPORTS[$panel['values'][$key]]:$panel['values'][$key]) ?></td><td data-label="Vorschau"><?= e($key==='transport'?Mail::TRANSPORTS[$proposed['values'][$key]]:$proposed['values'][$key]) ?></td></tr>
<?php endforeach;else:foreach(Numbers::KINDS as $kind=>$label):$old=$panel['values'][$kind];$new=$proposed['values'][$kind]; ?>
<tr><td data-label="Einstellung"><?= e($label) ?></td><td data-label="Bisher"><?= e($old['prefix'].' · '.$old['format']) ?></td><td data-label="Vorschau"><?= e($new['prefix'].' · '.$new['format']) ?><br><?= e(Numbers::preview($new['prefix'],$new['format'],$old['next_value'])) ?></td></tr>
<?php endforeach;endif; ?></tbody></table></div>
<?php if($area==='mail'): ?><p>SMTP-Kennwort: <?= $proposed['clear_secret']?'wird entfernt':($proposed['secret']!==null?'wird neu verschlüsselt hinterlegt':'bleibt unverändert') ?>.</p><?php else: ?><p>Laufende Zähler bleiben erhalten. Bestehende Nummern werden nicht umgeschrieben. Die Vorschau reserviert keine Nummer.</p><?php endif; ?>
<form method="post" action="/system/settings/tenant-operations"><?php $hidden(); ?><input type="hidden" name="operation" value="save"><input type="hidden" name="draft" value="<?= e($draftId) ?>"><div class="wc-stack"><?= Ui::button('Einstellungen speichern','','secondary','check',['type'=>'submit']) ?><?= Ui::button('Vorschau verwerfen','/system/settings/tenant-operations?tenant='.$tenant.'&area='.$area,'secondary','close') ?></div></form>
</div></section>
<?php else: ?>
<form method="post" action="/system/settings/tenant-operations" class="wc-stack wc-stack--vertical" data-design-dirty>
<?php $hidden(); ?><input type="hidden" name="operation" value="preview">
<?php if($area==='mail'): ?>
<section class="wc-section"><header class="wc-section__header"><h2 class="wc-section__title">Versandsystem und Absender</h2></header><div class="wc-section__body wc-form-grid">
<?php foreach(Mail::FIELDS as $key=>$field): ?><div>
<?php if(in_array($key,['transport','smtp_encryption'],true)): ?><label class="wc-field__label" for="mail-<?= e($key) ?>"><?= e($field[0]) ?></label><?= Ui::dropdown('values['.$key.']',$key==='transport'?Mail::TRANSPORTS:['tls'=>'STARTTLS','ssl'=>'SSL/TLS'],$panel['values'][$key],'mail-'.$key,['disabled'=>!$write]) ?>
<?php else: ?><?= Ui::textField('values['.$key.']',$field[0],$panel['values'][$key],['disabled'=>!$write,'maxlength'=>190,'autocomplete'=>'off']) ?><?php endif; ?>
</div><?php endforeach; ?>
</div></section>
<section class="wc-section"><header class="wc-section__header"><h2 class="wc-section__title">Zugang und Verbindungsstatus</h2></header><div class="wc-section__body wc-stack wc-stack--vertical">
<?= Ui::badge($panel['hasPassword']?'SMTP-Kennwort hinterlegt':'Kein SMTP-Kennwort hinterlegt','neutral') ?>
<?= Ui::textField('smtp_password','Neues SMTP-Kennwort','',['type'=>'password','autocomplete'=>'new-password','maxlength'=>4096,'disabled'=>!$write],'Leer lassen behält das Kennwort. Ein Wechsel von Server, Port, Verschlüsselung, Benutzername oder Versandsystem entfernt es, sofern kein neues eingegeben wird.') ?>
<?= Ui::checkbox('clear_password','SMTP-Kennwort entfernen',false,'1','',['disabled'=>!$write]) ?>
<p class="wc-field__help">Kennwörter werden mandantengebunden verschlüsselt und nie angezeigt oder kopiert. Für Microsoft 365 ist zusätzlich eine eigene OAuth-Verbindung erforderlich; dieser Verbindungsablauf ist noch nicht angeschlossen. Es erfolgt kein Versand über das Konto eines anderen Mandanten.</p>
</div></section>
<?php else: ?>
<section class="wc-section"><header class="wc-section__header"><h2 class="wc-section__title">Präfixe und Nummernformate</h2></header><div class="wc-section__body">
<p class="wc-field__help">Jeder Nummernkreis besitzt einen eigenen Zähler je Mandant. Präfixe sind pro Nummernkreis mandantenübergreifend eindeutig. Erlaubte Variablen: {prefix}, {yyyy}, {yy}, {yymm}, {mm}, {number} und {number:5} (1–10 Stellen). Kein automatischer Jahresreset.</p>
<?php foreach(Numbers::KINDS as $kind=>$label):$row=$panel['values'][$kind]; ?>
<h3><?= e($label) ?></h3><div class="wc-form-grid">
<?= Ui::textField('values['.$kind.'][prefix]','Präfix',$row['prefix'],['maxlength'=>24,'disabled'=>!$write]) ?>
<?= Ui::textField('values['.$kind.'][format]','Format',$row['format'],['maxlength'=>100,'disabled'=>!$write]) ?>
</div><p>Nächster Zähler: <strong><?= (int)$row['next_value'] ?></strong> · Beispiel: <strong><?= e(Numbers::preview($row['prefix'],$row['format'],$row['next_value'])) ?></strong></p>
<?php endforeach; ?></div></section>
<?php endif; ?>
<?php if($write): ?><?= Ui::button('Änderungen als Vorschau prüfen','','secondary','eye',['type'=>'submit']) ?><?php endif; ?>
</form>
<?php if($area==='mail'&&$panel['canCopy']): ?>
<section class="wc-section"><header class="wc-section__header"><h2 class="wc-section__title">Vom primären Mandanten übernehmen</h2></header><div class="wc-section__body"><p>Eigenständige Kopie der Versandeinstellungen von <?= e($panel['primary']['name']) ?>. Zugangsdaten und OAuth-Verbindungen werden nicht übernommen. Vor dem Speichern werden alle Änderungen angezeigt.</p><form method="post" action="/system/settings/tenant-operations"><?php $hidden(); ?><input type="hidden" name="operation" value="copy"><?= Ui::button('Übernahme als Vorschau','','secondary','copy',['type'=>'submit']) ?></form></div></section>
<?php endif; ?>
<section class="wc-section"><header class="wc-section__header"><h2 class="wc-section__title">Änderungshistorie</h2></header><div class="wc-section__body"><p class="wc-field__help">Letzte 20 Änderungen · Serverzeit. Kennwörter und Tokens werden nicht protokolliert.</p>
<?php foreach($panel['history'] as $event): ?><details><summary><?= e($event['occurred_at'].' · '.$event['reason']) ?> · Benutzer #<?= (int)$event['actor_id'] ?></summary><?php $before=$historyValues(json_decode($event['before_values'],true));$after=$historyValues(json_decode($event['after_values'],true)); ?><ul><?php foreach($after as $label=>$value):if(($before[$label]??'')===$value)continue; ?><li><?= e($label.': '.($before[$label]??'–').' → '.$value) ?></li><?php endforeach; ?></ul></details><?php endforeach; ?>
<?php if(!$panel['history']): ?><?= Ui::emptyState('Noch keine Änderungen','Gespeicherte Änderungen werden hier nachvollziehbar.','history') ?><?php endif; ?>
</div></section>
<?php endif; ?></div><?php page_end(); ?>
