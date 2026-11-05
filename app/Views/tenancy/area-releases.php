<?php
use App\Admin\Ui;
$state=$panel['state'];$workspace=$state['workspace'];$legacy=$workspace['legacy_owner'];
$url=static fn(array $query):string=>'/system/settings/tenant-releases?'.http_build_query(['tenant'=>$tenant]+$query);
$status=static function(bool $released,bool $legacyPath):string {
    if($released)return Ui::badge('Freigeschaltet','success','check');
    return $legacyPath?Ui::badge('Bisheriger Weg','info','history'):Ui::badge('Gesperrt','neutral','lock');
};
$checks=static function(array $items):string {
    $html='<ul class="uk-list uk-margin-remove">';
    foreach($items as [$label,$ok])$html.='<li>'.Ui::badge($ok?'Erfüllt':'Fehlt',$ok?'success':'warning',$ok?'check':'warning').' '.e($label).'</li>';
    return $html.'</ul>';
};
$action=static function(string $target,bool $released,array $missing,array $blockers)use($url):string {
    if($released)return $blockers?'<span class="wc-field__help">'.e('Sperren erst möglich: '.implode('; ',$blockers)).'</span>':Ui::button('Sperren',$url(['confirm'=>$target,'action'=>'block']).'#tenant-release-confirm','danger','lock');
    return $missing?'<span class="wc-field__help">'.e('Nicht möglich: '.implode('; ',$missing)).'</span>':Ui::button('Freischalten',$url(['confirm'=>$target,'action'=>'release']).'#tenant-release-confirm','primary','unlock');
};
// The settings back action in the page header comes from SettingsNavigation::backButton().
page_start('Mandantenfreigaben','Arbeitsbereich und Fachbereiche je Mandant freischalten.');
?>
<div class="wc-stack wc-stack--vertical">
<nav class="wc-tabs wc-tenant-switcher" aria-label="Mandant auswählen">
<?php foreach($panel['tenants'] as $item): ?><a class="wc-tabs__item" href="/system/settings/tenant-releases?tenant=<?= (int)$item['id'] ?>"<?= (int)$item['id']===$tenant?' aria-current="page"':'' ?>><?= e($item['name']) ?></a><?php endforeach; ?>
</nav>
<?php if($error): ?><?= Ui::alert($error,'danger','Nicht gespeichert') ?><?php elseif(isset($_GET['saved'])): Ui::alertSaved(); endif; ?>
<?php if($legacy): ?><?= Ui::alert('Dieser Mandant ist Bestandsmandant. Nicht freigeschaltete Fachbereiche arbeiten weiter auf dem bisherigen Weg.','info','Bestandsmandant') ?><?php endif; ?>
<?php if($confirm!==null && $fields!==null):
    $target=$confirm['target'];$label=$target==='workspace'?'Arbeitsbereich':($target==='setup'?'Grundausstattung':($target==='adopt'?'Bestandswerte':($target==='startvalues'?'Startwerte':$state['areas'][$target]['label'])));
    $verb=$target==='setup'?'einrichten':(in_array($target,['adopt','startvalues'],true)?'übernehmen':($confirm['release']?'freischalten':'sperren'));
    $impact=$target==='startvalues'?'Gibt Jahres- und Tagespreisofferte zur gemeinsamen Nutzung frei und kopiert fehlende Mailvorlagen, PDF-Designwerte, Lagerlogistik (ohne Lagerstandorte) und die KV-Einleitung von '.$panel['start']['source_name'].' als eigene Werte dieses Mandanten. Eigene Angebots- und Textvorlagen folgen mit der Angebotsumstellung. Vorhandene eigene Werte bleiben unverändert. Logos, Briefpapier, Absender und Tarifsätze werden nicht kopiert. Texte mit dem Namen des Bestandsmandanten erscheinen danach in der Prüfliste.':($target==='setup'?'Legt fehlende Rollen, Bereiche (geschlossen) und Rollenstandards an. Bestehende Rollen und Rechte bleiben unverändert; Benutzer werden nicht zugeordnet.':($target==='adopt'?'Übernimmt Status, Betreuung, Notizen, Finanzdaten, Potential und Kundenart aller Kunden in die Mandantenwerte. Zahlungsdaten bleiben unverändert. Die Darstellung für '.$state['tenant']['name'].' ändert sich nicht.':($confirm['release']
        ?($target==='workspace'?'Der Mandant wird für zugeordnete Benutzer auswählbar; Anmeldung über seine Domains wird möglich.':'Zugeordnete Benutzer dieses Mandanten arbeiten im Bereich „'.$label.'“ im Mandantenweg.')
        :($target==='workspace'?'Benutzer können diesen Mandanten nicht mehr wählen. Daten bleiben erhalten.':'Der Zugriff auf „'.$label.'“ endet für diesen Mandanten'.($legacy?'; der Bestandsmandant arbeitet wieder auf dem bisherigen Weg':'').'. Daten bleiben erhalten.'))));
?>
<section class="wc-section" id="tenant-release-confirm"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title"><?= e($label.' '.$verb) ?> – <?= e($state['tenant']['name']) ?></h2></div></header><div class="wc-section__body">
<form method="post" action="/system/settings/tenant-releases" class="wc-stack wc-stack--vertical">
<?= csrf_field() ?><input type="hidden" name="context" value="<?= e($fields['context']) ?>"><input type="hidden" name="signature" value="<?= e($fields['signature']) ?>">
<?= Ui::alert($impact,$confirm['release']?'info':'warning','Auswirkung') ?>
<div class="wc-form-grid"><div class="wc-form-grid__full"><?= Ui::textField('reason','Begründung',$reason,['required'=>true,'minlength'=>5,'maxlength'=>255,'autofocus'=>$reasonError!==''?true:null],'Wird mit Ihrem Namen und Zeitpunkt protokolliert.',$reasonError) ?></div></div>
<div class="wc-stack"><?= Ui::button(mb_strtoupper(mb_substr($verb,0,1)).mb_substr($verb,1).' bestätigen','',$confirm['release']?'primary':'danger',in_array($target,['setup','adopt','startvalues'],true)?'check':($confirm['release']?'unlock':'lock'),['type'=>'submit']) ?><?= Ui::button('Abbrechen',$url([]),'secondary','close') ?></div>
</form></div></section>
<?php endif; ?>
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Arbeitsbereich</h2></div></header><div class="wc-section__body">
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th scope="col">Status</th><th scope="col">Einstiegsdomain</th><th scope="col">Voraussetzungen</th><th scope="col">Aktion</th></tr></thead><tbody>
<tr><td data-label="Status"><?= $workspace['released']?Ui::badge('Freigeschaltet','success','check'):Ui::badge('Gesperrt','neutral','lock') ?></td>
<td data-label="Einstiegsdomain"><?= e($state['tenant']['entry_domain']??'Nicht hinterlegt') ?></td>
<td data-label="Voraussetzungen"><?= $checks($workspace['checks']) ?></td>
<td data-label="Aktion"><?= $action('workspace',$workspace['released'],$workspace['missing'],$workspace['block_blockers']) ?></td></tr>
</tbody></table></div></div></section>
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Grundausstattung</h2></div></header><div class="wc-section__body">
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th scope="col">Bestandteil</th><th scope="col">Stand</th></tr></thead><tbody>
<?php foreach($panel['setup']['items'] as $item): $ok=$item['done']===$item['total']; ?>
<tr><td data-label="Bestandteil"><strong><?= e($item['label']) ?></strong></td><td data-label="Stand"><?= Ui::badge($ok?'Vollständig':'Fehlt',$ok?'success':'warning',$ok?'check':'warning') ?> <?= e($item['done'].' von '.$item['total']) ?></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<?php if(!$panel['setup']['complete']): ?><div class="wc-stack"><?= Ui::button('Grundausstattung einrichten',$url(['confirm'=>'setup','action'=>'apply']).'#tenant-release-confirm','secondary','check') ?></div><?php endif; ?>
<p class="wc-field__help">Legt nur Fehlendes an. Bestehende Rollen und Rechte bleiben unverändert; Benutzer werden nicht zugeordnet.</p>
</div></section>
<?php if($panel['start']['available']): $start=$panel['start']; ?>
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Startwerte von <?= e($start['source_name']) ?></h2></div></header><div class="wc-section__body">
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th scope="col">Bestandteil</th><th scope="col">Stand</th></tr></thead><tbody>
<?php foreach($start['items'] as $item): $ok=$item['done']>=$item['total']; ?>
<tr><td data-label="Bestandteil"><strong><?= e($item['label']) ?></strong></td><td data-label="Stand"><?php if(!empty($item['deferred'])): ?><?= Ui::badge('Folgt mit Angeboten','neutral','clock') ?><?php else: ?><?= Ui::badge($ok?'Übernommen':'Offen',$ok?'success':'warning',$ok?'check':'warning') ?> <?= e($item['done'].' von '.$item['total']) ?><?php endif; ?></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<?php if(!$start['complete']): ?><div class="wc-stack"><?= Ui::button('Startwerte übernehmen',$url(['confirm'=>'startvalues','action'=>'apply']).'#tenant-release-confirm','secondary','check') ?></div><?php endif; ?>
<p class="wc-field__help">Kopiert nur Fehlendes; eigene Werte bleiben. Ohne Logos, Briefpapier, Absender, Lagerstandorte und Tarifsätze.</p>
<?php if($start['review']): ?>
<h3 class="wc-section__title">Bitte prüfen: Texte mit „<?= e($start['review_term']) ?>“</h3>
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th scope="col">Bereich</th><th scope="col">Eintrag</th><th scope="col">Aktion</th></tr></thead><tbody>
<?php foreach($start['review'] as $hit): ?>
<tr><td data-label="Bereich"><?= e($hit['area']) ?></td><td data-label="Eintrag"><?= e($hit['item']) ?></td><td data-label="Aktion"><?= Ui::button('Bearbeiten',$hit['url'],'secondary','pencil') ?></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
</div></section>
<?php endif; ?>
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Fachbereiche</h2></div></header><div class="wc-section__body">
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th scope="col">Bereich</th><th scope="col">Voraussetzungen</th><th scope="col">Status</th><th scope="col">Aktion</th></tr></thead><tbody>
<?php foreach($state['areas'] as $area=>$entry): ?>
<tr><td data-label="Bereich"><strong><?= e($entry['label']) ?></strong></td>
<td data-label="Voraussetzungen"><?= $checks($entry['checks']) ?><?php if($area==='customers' && $legacy && $state['adoption']['pending']>0): ?><?= $state['adoption']['possible']?'<div class="wc-stack">'.Ui::button('Bestandswerte übernehmen',$url(['confirm'=>'adopt','action'=>'apply']).'#tenant-release-confirm','secondary','check').'</div>':'<span class="wc-field__help">'.e('Übernahme nicht möglich: Zahlungs-Rollout nicht aktiviert').'</span>' ?><?php endif; ?></td>
<td data-label="Status"><?= $status($entry['released'],$legacy) ?></td>
<td data-label="Aktion"><?= $action($area,$entry['released'],$entry['missing'],$entry['block_blockers']) ?></td></tr>
<?php endforeach; ?>
</tbody></table></div></div></section>
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Änderungshistorie</h2></div></header><div class="wc-section__body">
<p class="wc-field__help">Letzte 20 Änderungen · Serverzeit</p>
<?php if(!$panel['history']): ?><?= Ui::emptyState('Noch keine Änderungen','Freischaltungen und Sperren werden hier protokolliert.','history') ?><?php else: ?>
<ul><?php foreach($panel['history'] as $event):
    $area=['workspace'=>'Arbeitsbereich','setup'=>'Grundausstattung','startvalues'=>'Startwerte'][$event['area']]??(\App\Tenancy\TenantAreaReleases::AREAS[$event['area']]??$event['area']);
    $verb=['release'=>'freigeschaltet','block'=>'gesperrt','migration'=>'aus Bestand übernommen','setup'=>'eingerichtet','adopt'=>'Bestandswerte übernommen','start'=>'Startwerte übernommen'][$event['action']]??$event['action'];
    $who=$event['actor_id']===null?'System (Migration)':($event['actor_name']??('Benutzer #'.(int)$event['actor_id'])); ?>
<li><?= e($event['occurred_at'].' · '.$who.' · '.$area.' '.$verb.' · '.$event['reason']) ?></li>
<?php endforeach; ?></ul>
<?php endif; ?></div></section>
</div><?php page_end(); ?>
