<div class="wc-actionbar uk-margin-bottom"><h2 class="uk-margin-remove">System-News</h2></div>
<?php if($newsData['canManage']): ?><div class="wc-actions uk-margin-bottom"><?= \App\Admin\Ui::button('News verwalten','/system/news/manage','secondary','pencil') ?></div><?php endif; ?>
<?php foreach($newsData['rows'] as $news): require __DIR__.'/card.php'; endforeach; ?>
<?php if(!$newsData['rows']): ?><div class="wc-card"><p class="uk-margin-remove">Keine aktuellen News.</p></div><?php endif; ?>
<?php if($newsData['more']): ?><div class="wc-actions uk-margin-top"><?= \App\Admin\Ui::button('Alle News','/system/news','secondary','list') ?></div><?php endif; ?>
