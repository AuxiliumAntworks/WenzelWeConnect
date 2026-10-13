<?php page_back_action('/system/news','Zurück zu den News');page_start($news['title'],'',kicker:'System-News'); ?>
<?php if($canManage): ?><div class="wc-actions uk-margin-bottom"><?= \App\Admin\Ui::button('Bearbeiten','/system/news/edit?id='.(int)$news['id'],'secondary','pencil') ?><span><?= e(['draft'=>'Entwurf','published'=>'Veröffentlicht','archived'=>'Archiviert'][$news['status']]) ?> · <?= e($news['tenant_name']??'Global') ?></span></div><?php endif; ?>
<article class="wc-card uk-text-break"><p class="wc-card__subtitle"><?= e((new DateTimeImmutable($news['news_at']))->format('d.m.Y · H:i')) ?> · <?= e($news['author_name']) ?></p><div class="uk-margin-top"><?= $news['rendered_html'] ?></div></article>
<?php page_end(); ?>
