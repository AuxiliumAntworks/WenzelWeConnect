<?php page_back_action('/system','Zurück zum Dashboard');page_start('System-News','',kicker:'News'); ?>
<?php if($canManage): ?><div class="wc-actions uk-margin-bottom"><?= \App\Admin\Ui::button('News verwalten','/system/news/manage','secondary','pencil') ?></div><?php endif; ?>
<?php $base='/system/news';require __DIR__.'/pagination.php'; ?>
<?php foreach($rows as $news): require __DIR__.'/card.php'; endforeach; ?>
<?php if(!$rows): ?><div class="wc-card">Keine aktuellen News.</div><?php endif; ?>
<?php page_end(); ?>
