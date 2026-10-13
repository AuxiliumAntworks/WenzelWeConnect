<?php page_back_action('/system','Zurück zum Dashboard');page_start('News verwalten','',kicker:'System-News'); ?>
<div class="wc-actions uk-margin-bottom"><?= \App\Admin\Ui::button('News erstellen','/system/news/edit','primary','plus') ?></div>
<?php $base='/system/news/manage';require __DIR__.'/pagination.php'; ?>
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive uk-table uk-table-divider uk-table-small"><thead><tr><th scope="col">Titel</th><th scope="col">Geltungsbereich</th><th scope="col">Datum / Uhrzeit</th><th scope="col">Autor</th><th scope="col">Status</th><th scope="col">Aktion</th></tr></thead><tbody>
<?php foreach($rows as $news): ?><tr><td data-label="Titel" class="uk-text-break"><a href="/system/news/edit?id=<?= (int)$news['id'] ?>"><?= e($news['title']) ?></a></td><td data-label="Geltungsbereich"><?= e($news['tenant_name']??'Global') ?></td><td data-label="Datum / Uhrzeit"><?= e((new DateTimeImmutable($news['news_at']))->format('d.m.Y H:i')) ?></td><td data-label="Autor"><?= e($news['author_name']) ?></td><td data-label="Status"><?= e(['draft'=>'Entwurf','published'=>'Veröffentlicht','archived'=>'Archiviert'][$news['status']]??$news['status']) ?></td><td data-label="Aktion"><?= \App\Admin\Ui::button('Bearbeiten','/system/news/edit?id='.(int)$news['id'],'secondary','pencil') ?></td></tr><?php endforeach; ?>
<?php if(!$rows): ?><tr><td colspan="6">Noch keine News vorhanden.</td></tr><?php endif; ?>
</tbody></table></div>
<?php page_end(); ?>
