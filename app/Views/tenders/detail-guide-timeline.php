<?php
use App\Services\TenderReminderService;
$timelineMode=$timelineMode??'all';
$graphical=$timelineMode!=='reminders';
?>
<p class="w-small w-muted uk-margin-remove-top"><?= count($rules) ?> Reminder · Von der Erstellung bis zur Abgabe und Folgejahr-Erinnerung.</p>
<?php if(!$deadline): ?><div class="uk-alert-warning uk-margin-small-top" uk-alert>Für berechnete Reminder muss eine Abgabefrist gesetzt sein.</div><?php endif; ?>
<div class="<?= $graphical?'w-tender-timeline':'wc-stack wc-stack--vertical' ?> uk-margin-top" role="list" aria-label="<?= $graphical?'Zeitachse der Ausschreibung':'Reminder der Ausschreibung' ?>">
<?php foreach($timeline as $event):
    $rule=$event['rule'];
    if(!$graphical&&!is_array($rule))continue;
    $statusClass=preg_replace('/[^a-z0-9_-]/i','',(string)$event['status']);
    $kindClass=preg_replace('/[^a-z0-9_-]/i','',(string)$event['kind']);
    $icon=match($event['kind']){'deadline'=>'future','current'=>'clock','reminder'=>'bell',default=>'check'};
?>
<div class="<?= $graphical?'w-tender-timeline-item is-'.e($statusClass).' kind-'.e($kindClass):'uk-margin-bottom' ?>" role="listitem">
<div class="<?= $graphical?'w-tender-timeline-summary':'uk-grid-small uk-child-width-1-2@m' ?>"<?= !$graphical?' uk-grid':'' ?>>
<?php if($graphical): ?><div class="w-tender-timeline-marker"><span uk-icon="<?= $icon ?>" aria-hidden="true"></span></div><?php endif; ?>
<div class="w-tender-timeline-date"><strong><?= e($event['date']) ?></strong><span><?= e($event['state']) ?></span></div>
<div class="w-tender-timeline-content"><div class="w-tender-timeline-title"><?= e($event['title']) ?></div><div class="w-tender-timeline-meta"><?= e($event['meta']) ?></div>
<?php if(is_array($rule)): ?><div class="w-tender-timeline-meta">Letzter Versand: <?= !empty($rule['last_sent_at'])?e(date('d.m.Y H:i',strtotime($rule['last_sent_at']))):'noch nicht gesendet' ?></div><?php endif; ?>
</div>
<div class="w-tender-timeline-tags"><span class="w-tender-pill"><?= e($event['distance']) ?></span>
<?php if(is_array($rule)): ?><span class="w-tender-pill"><?= (string)$rule['status_code']==='active'?'Aktiv':'Inaktiv' ?></span><span class="w-tender-pill"><?= (int)($rule['sent_count']??0) ?> Versand(e)</span><?php endif; ?>
</div>
</div>
<?php if(is_array($rule)&&!$readOnly&&!$graphical): $rid=(int)$rule['id']; ?>
<div class="uk-margin-top" id="tender-reminder-<?= $rid ?>"><?php require __DIR__.'/detail-guide-reminder-form.php'; ?></div>
<?php endif; ?>
</div>
<?php endforeach; ?>
</div>
<?php if(!$rules): ?><p class="w-small w-muted">Noch keine allgemeinen Reminder angelegt.</p><?php endif; ?>
<?php if(!$graphical): ?>
<?php if($readOnly): ?><p class="w-small w-muted">Für die Bearbeitung der Reminder fehlt das Schreibrecht.</p>
<?php else: $rule=[];$rid=0; ?>
<hr><div id="tender-reminder-new" class="uk-margin-top"><h3 class="w-card-title">Reminder hinzufügen</h3><?php require __DIR__.'/detail-guide-reminder-form.php'; ?></div>
<?php endif; endif; ?>
