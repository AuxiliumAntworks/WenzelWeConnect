<?php
declare(strict_types=1);
use App\Admin\Ui;
$group=$group??'final';
$documentLabel=$group==='original'?'Originaldokument':'Ergebnisdokument';
$mailDate=trim((string)(!empty($message['isDraft'])?($message['lastModifiedDateTime']??''):($message['sentDateTime']??$message['receivedDateTime']??'')));
page_back_action($backUrl,'Zurück zu WeMail');
page_start('Mail als '.$documentLabel,'Mail einer Ausschreibung zuordnen.');
$asset=static fn(string $path):string=>$path.'?v='.substr(hash_file('sha256',dirname(__DIR__,3).'/public'.$path),0,16);
?>
<link rel="stylesheet" href="<?= e($asset('/assets/admin/company-picker.css')) ?>">
<script src="<?= e($asset('/assets/admin/company-picker.js')) ?>" defer></script>
<script src="<?= e($asset('/assets/admin/wemail-tender-result.js')) ?>" defer></script>
<div class="wc-stack wc-stack--vertical">
<section class="wc-section"><div class="wc-section__header"><h2 class="wc-section__title">Ausgewählte Mail<?= !empty($message['isDraft'])?' · Entwurf':'' ?></h2></div><div class="wc-section__body">
<div class="wc-form-grid">
<div class="wc-field"><span class="wc-field__label">Betreff</span><div class="wc-field__value"><?= e(($message['subject']??'')?:'(ohne Betreff)') ?></div></div>
<div class="wc-field"><span class="wc-field__label">Maildatum</span><div class="wc-field__value"><?= e($mailDate!==''?date('d.m.Y H:i',strtotime($mailDate)):'—') ?></div></div>
<div class="wc-field"><span class="wc-field__label">Von</span><div class="wc-field__value"><?= e(\App\Services\GraphMailMessageService::addressText($message['from']??null)) ?></div></div>
<div class="wc-field"><span class="wc-field__label">An</span><div class="wc-field__value"><?= e(implode(', ',array_map(static fn($r)=>\App\Services\GraphMailMessageService::addressText($r),$message['toRecipients']??[]))) ?></div></div>
</div><p class="uk-text-meta">Die vollständige Mail einschließlich Anhängen wird als EML-Datei bei den <?= $group==='original'?'Originaldokumenten':'Ergebnisdokumenten' ?> gespeichert. Es wird keine Mail versendet. Bei einem geschützten Dokumentstand wird die Mail als Ergänzung abgelegt; bestehende Freigaben und Versandpakete bleiben unverändert.</p>
</div></section>
<section class="wc-section"><div class="wc-section__header"><h2 class="wc-section__title">Ausschreibung auswählen</h2></div><div class="wc-section__body">
<form method="get" action="/mail/tender-result" class="wc-stack wc-stack--vertical" data-result-filters data-tenant="<?= (int)$tenant ?>">
<?php foreach($source+['group'=>$group,'tenant'=>$tenant] as $key=>$value): ?><input type="hidden" name="<?= e($key) ?>" value="<?= e((string)$value) ?>"><?php endforeach; ?>
<div class="wc-form-grid wc-form-grid--pickers">
<div data-result-company data-initial="<?= e(json_encode($customer,JSON_THROW_ON_ERROR)) ?>">
<?= Ui::textField('company_search','Unternehmen',(string)($customer['name']??''),['id'=>'result-company-search','type'=>'search','autocomplete'=>'off']) ?>
<input type="hidden" name="customer_id" value="<?= (int)$customerId ?>" data-company-picker-hint="">
</div>
<div><?= Ui::textField('tender_number','Ausschreibungsnummer (intern)',$number,['maxlength'=>22,'type'=>'search','placeholder'=>'z. B. 135 oder #135']) ?></div>
<div><?= Ui::textField('q','Titel oder Suchbegriff',$q,['maxlength'=>120,'type'=>'search']) ?></div>
</div>
<div class="wc-actions">
<?= Ui::button('Suchen','','secondary','search',['type'=>'submit']) ?>
<?= Ui::button('Filter zurücksetzen','/mail/tender-result?'.http_build_query($source+['group'=>$group,'tenant'=>$tenant]),'secondary') ?>
</div>
</form>
<p class="uk-text-meta"><?= (int)$choices['count'] ?> Ausschreibung(en) im aktuellen Arbeitsmandanten.</p>
<div class="wc-stack wc-stack--vertical">
<?php foreach($choices['rows'] as $row): ?>
<div class="wc-stack wc-stack--vertical"><div class="wc-form-grid">
<div class="wc-field"><span class="wc-field__label">Ausschreibung #<?= (int)$row['id'] ?></span><div class="wc-field__value"><?= e($row['title']) ?></div></div>
<div class="wc-field"><span class="wc-field__label">Unternehmen</span><div class="wc-field__value"><?= e($row['customer_name']) ?></div></div>
</div>
<?php if(isset($row['blocked'])): ?><p class="uk-text-meta"><?= e($row['blocked']) ?></p>
<?php else: ?><form method="post" action="/mail/tender-result?tenant=<?= (int)$tenant ?>" class="wc-actions">
<?= csrf_field() ?><?php foreach($row['fields'] as $key=>$value): ?><input type="hidden" name="<?= e($key) ?>" value="<?= e($value) ?>"><?php endforeach; ?>
<?= Ui::button('Hier als '.$documentLabel.' zuordnen','','primary','link',['type'=>'submit','aria-label'=>'Mail der Ausschreibung #'.$row['id'].' zuordnen']) ?>
</form><?php endif; ?></div>
<?php endforeach; ?>
<?php if(!$choices['rows']): ?><p role="status">Keine Ausschreibung gefunden. Bitte einen anderen Suchbegriff verwenden.</p><?php endif; ?>
</div>
<div class="wc-actions">
<?php if($page>1): ?><?= Ui::button('Zurück','/mail/tender-result?'.http_build_query($source+['group'=>$group,'tenant'=>$tenant,'q'=>$q,'customer_id'=>$customerId,'tender_number'=>$number,'page'=>$page-1]),'secondary') ?><?php endif; ?>
<?php if($page*25<$choices['count']): ?><?= Ui::button('Weitere Ausschreibungen','/mail/tender-result?'.http_build_query($source+['group'=>$group,'tenant'=>$tenant,'q'=>$q,'customer_id'=>$customerId,'tender_number'=>$number,'page'=>$page+1]),'secondary') ?><?php endif; ?>
</div></div></section></div>
<?php page_end(); ?>
