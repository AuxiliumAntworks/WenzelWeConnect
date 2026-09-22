<?php
use App\Admin\Ui;
page_start($state['current']?'Arbeitsbereich · '.$state['current']['name']:'Arbeitsmandant wählen','Dein aktueller Mandantenkontext.');
?>
<div class="wc-stack wc-stack--vertical">
<?php if($state['current']): ?>
<?php require __DIR__.'/../workspace/today.php'; ?>
<?= Ui::badge('Aktiver Mandant: '.$state['current']['name'],'neutral','world') ?>
<?= Ui::alert('Der lokale Arbeitsbereich ist für Wenzel freigegeben. Weitere Mandanten werden nach vollständiger Absicherung ihrer Datenwege freigeschaltet. Die Auswahl in der Administration ändert deinen Arbeitsmandanten nicht.','info','Arbeitsmandant') ?>
<section class="wc-section"><header class="wc-section__header"><h2 class="wc-section__title">Verfügbare Bereiche</h2></header><div class="wc-section__body">
<?php if($canReadOffers): ?><?= Ui::button('Angebote öffnen','/system/offers?tenant='.(int)$state['current']['id'],'secondary','file-text') ?><?php else: ?><?= Ui::emptyState('Keine Angebotsfreigabe','Die Arbeitsmandanten-Auswahl vergibt keine zusätzlichen Funktionsrechte.','lock') ?><?php endif; ?>
</div></section>
<?php elseif($state['available']): ?><?= Ui::alert('Wähle oben in der Kopfzeile deinen Arbeitsmandanten.','info','Mandant auswählen') ?>
<?php else: ?><?= Ui::emptyState('Kein Arbeitsmandant freigegeben','Für dein Konto ist derzeit keine aktive und operativ freigegebene Mitgliedschaft vorhanden.','world') ?><?php endif; ?>
</div><?php page_end(); ?>
