<?php use App\Admin\Ui; page_start('Freigabe','Ausschreibungen');
$labels=['pending'=>'Offen','approved'=>'Freigegeben','rejected'=>'Abgelehnt','not_required'=>'Nicht mehr erforderlich'];
$hidden=static function(array $fields):void { echo csrf_field(); foreach($fields as $name=>$value)echo '<input type="hidden" name="'.e($name).'" value="'.e($value).'">'; };
?>
<section class="wc-section"><header class="wc-section__header"><h2 class="wc-section__title">Interne Freigabe</h2><?= Ui::button('Zur Ausschreibung','/system/tenders/show?'.http_build_query(['tenant'=>$tenant,'id'=>$id]),'secondary') ?></header><div class="wc-section__body">
<p><strong><?= e($row['title']) ?></strong></p>
<p>Freigaberegel und Prüfer gelten für diese Ausschreibung und werden beim Start der Runde festgeschrieben. Es erfolgt kein Versand.</p>
<?php if($round): ?>
<p data-approval-status><strong><?= e($labels[$round['status']]) ?></strong> · <?= $round['mode']==='any'?'1 von X – eine Zustimmung genügt':'X von X – alle ausgewählten Prüfer' ?></p>
<?php if($round['status']==='approved'): ?><p>Intern freigegeben. Der geprüfte Stand bleibt gesperrt; die Ausschreibung wurde noch nicht eingereicht.</p><?php elseif($round['status']==='pending'): ?><p>Der geprüfte Stand bleibt bis zur Entscheidung gesperrt.</p><?php else: ?><p>Die Ausschreibung kann überarbeitet und erneut zur Freigabe vorgelegt werden.</p><?php endif; ?>
<div class="wc-table-wrap"><table class="wc-table"><thead><tr><th>Prüfer</th><th>Entscheidung</th><th>Begründung</th></tr></thead><tbody><?php foreach($round['decisions'] as $decision): ?><tr><td><?= e($decision['name']??'Benutzer') ?></td><td><?= e($labels[$decision['status']]) ?></td><td><?= e($decision['note']??'') ?></td></tr><?php endforeach; ?></tbody></table></div>
<?php endif; ?>
<?php if(isset($forms['request'])): ?>
<?= Ui::button('Freigabevorprüfung','/system/tenders/approval-check?'.http_build_query(['tenant'=>$tenant,'id'=>$id]),'secondary') ?>
<form method="post" class="wc-stack wc-stack--vertical"><?php $hidden($forms['request']); ?>
<div class="wc-field"><label class="wc-field__label" for="approval-mode">Freigaberegel</label><select id="approval-mode" name="approval_mode" class="wc-select" required><option value="">Bitte auswählen</option><option value="any">1 von X – eine Zustimmung genügt</option><option value="all">X von X – alle ausgewählten Prüfer</option></select></div>
<p>Bei „1 von X“ ist die Runde erst abgelehnt, wenn alle Prüfer ablehnen. Bei „X von X“ genügt eine Ablehnung. Eine Ablehnung benötigt eine Begründung.</p>
<div class="wc-field" data-approval-field="approver_user_ids[]" data-approval-people="<?= e(json_encode($people,JSON_THROW_ON_ERROR)) ?>"><label class="wc-field__label" for="approval-people">Prüfer auswählen</label><input id="approval-people" class="wc-input" type="search" placeholder="Name oder E-Mail suchen"><input type="hidden" data-approval-selected><div data-approval-selection class="wc-stack wc-stack--vertical"></div></div>
<?php if(!$people): ?><p>Keine berechtigten Prüfer vorhanden. In „Mandanten &amp; Rechte“ sind Ausschreibungsfreigaben (Stufe 3) sowie Lesezugriff auf Ausschreibungen und Dokumente erforderlich.</p><?php endif; ?>
<button class="wc-button wc-button--primary" type="submit" <?= !$people?'disabled':'' ?>>Freigabe starten</button></form>
<?php endif; ?>
<?php foreach(['approved'=>'Freigeben','rejected'=>'Ablehnen'] as $operation=>$label): if(!isset($forms[$operation]))continue; ?>
<form method="post" class="wc-stack wc-stack--vertical"><?php $hidden($forms[$operation]); ?><div class="wc-field"><label class="wc-field__label" for="note-<?= e($operation) ?>">Begründung <?= $operation==='rejected'?'(Pflichtfeld)':'(optional)' ?></label><textarea class="wc-textarea" id="note-<?= e($operation) ?>" name="note" maxlength="1000" <?= $operation==='rejected'?'required':'' ?>></textarea></div><button type="submit" class="wc-button wc-button--<?= $operation==='approved'?'primary':'secondary' ?>"><?= e($label) ?></button></form>
<?php endforeach; ?>
<?= Ui::button('Meine Freigaben','/system/tenders/approvals?'.http_build_query(['tenant'=>$tenant]),'secondary') ?>
<?= Ui::button('Dokumente ansehen','/system/tenders/documents?'.http_build_query(['tenant'=>$tenant,'id'=>$id]),'secondary') ?>
</div></section><?php require __DIR__.'/tender-approval-history.php'; ?><script src="/assets/admin/tenant-offer-approval.js" defer></script><?php page_end(); ?>
