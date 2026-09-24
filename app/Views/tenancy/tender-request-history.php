<?php use App\Admin\Ui; page_start('Historie der Preisabfrage','Ausschreibungen');
$labels=['withdraw'=>'Intern zurückgezogen','create'=>'Entwurf angelegt','edit'=>'Entwurf bearbeitet','cancel'=>'Entwurf storniert','activate'=>'Intern bereitgestellt','reply'=>'Antwort gespeichert','accept_result'=>'Ergebnis übernommen']; ?>
<section class="wc-section"><header class="wc-section__header"><h2 class="wc-section__title"><?= e($result['subject']['reference_text']) ?></h2><?= Ui::button('Zu den Preisabfragen','/system/tenders/requests?'.http_build_query(['tenant'=>$tenant,'id'=>$id]),'secondary') ?></header><div class="wc-section__body">
<p><?= e($result['subject']['tender_title']) ?></p><p><?= (int)$result['count'] ?> protokollierte Ereignisse · Neueste zuerst</p>
<div class="wc-table-wrap"><table class="wc-table" data-request-history><thead><tr><th>Zeitpunkt</th><th>Aktion</th><th>Benutzer</th></tr></thead><tbody>
<?php foreach($result['rows'] as $event): ?><tr><td><?= e(date('d.m.Y H:i:s',strtotime($event['occurred_at']))) ?></td><td><?= e($labels[$event['operation']]??'Weitere protokollierte Änderung') ?></td><td><?= e($event['actor_name']??'Nicht mehr verfügbar') ?></td></tr><?php endforeach; ?>
</tbody></table></div><p class="wc-field__help">Diese Übersicht zeigt Aktionen, Zeitpunkte und die heutigen Benutzernamen. Inhalte der Antworten und Dokumente öffnen Sie über die Preisabfrage.</p>
<div class="wc-stack">
<?php if($page>1): ?><?= Ui::button('Zurück','/system/tenders/request-history?'.http_build_query(['tenant'=>$tenant,'id'=>$id,'request'=>$request,'page'=>$page-1]),'secondary') ?><?php endif; ?>
<?php if($page*25<$result['count']): ?><?= Ui::button('Weiter','/system/tenders/request-history?'.http_build_query(['tenant'=>$tenant,'id'=>$id,'request'=>$request,'page'=>$page+1]),'secondary') ?><?php endif; ?>
</div></div></section><?php page_end(); ?>
