<?php $newsModalId='news-detail-'.(int)$news['id']; ?>
<a class="wc-card uk-display-block uk-margin-bottom uk-text-break" href="/system/news/show?id=<?= (int)$news['id'] ?>" uk-toggle="target: #<?= $newsModalId ?>" aria-haspopup="dialog" aria-controls="<?= $newsModalId ?>">
 <time class="wc-card__subtitle" datetime="<?= e(str_replace(' ','T',$news['news_at'])) ?>"><?= e((new DateTimeImmutable($news['news_at']))->format('d.m.Y · H:i')) ?></time>
 <h3 class="wc-card__title uk-margin-small-top uk-margin-remove-bottom"><?= e($news['title']) ?></h3>
</a>
<div id="<?= $newsModalId ?>" uk-modal aria-labelledby="<?= $newsModalId ?>-title">
 <div class="uk-modal-dialog uk-modal-body uk-text-break" role="dialog" aria-modal="true" aria-labelledby="<?= $newsModalId ?>-title">
  <button class="uk-modal-close-default" type="button" uk-close aria-label="News schließen"></button>
  <h2 class="uk-modal-title uk-margin-medium-right" id="<?= $newsModalId ?>-title"><?= e($news['title']) ?></h2>
  <p class="wc-card__subtitle"><time datetime="<?= e(str_replace(' ','T',$news['news_at'])) ?>"><?= e((new DateTimeImmutable($news['news_at']))->format('d.m.Y · H:i')) ?></time> · <?= e($news['author_name']) ?></p>
  <div class="uk-margin-top" data-news-modal-content><?= $news['rendered_html'] ?></div>
  <div class="wc-actions uk-margin-top"><button class="wc-button wc-button--secondary uk-modal-close" type="button">Schließen</button><?php require __DIR__.'/link.php'; ?></div>
 </div>
</div>
<?php if (empty($newsImageModalAssetsLoaded)): $newsImageModalAssetsLoaded=true; ?>
<link rel="stylesheet" href="/assets/admin/news-image-modal.css?v=<?= e(substr(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/news-image-modal.css'),0,12)) ?>">
<script src="/assets/admin/news-image-modal.js?v=<?= e(substr(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/news-image-modal.js'),0,12)) ?>" defer></script>
<?php endif; ?>
