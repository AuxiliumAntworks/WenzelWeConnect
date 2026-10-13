<?php if($total>0): $pages=max(1,(int)ceil($total/$perPage));$pageUrl=static fn(int $n):string=>$base.'?page='.$n.'&per_page='.$perPage; ?>
<nav class="wc-pagination uk-margin-bottom" aria-label="News-Seiten">
 <div class="wc-pagination__meta"><?= ($page-1)*$perPage+1 ?>–<?= min($page*$perPage,$total) ?> von <?= (int)$total ?></div>
 <form class="wc-pagination__size" method="get" action="<?= e($base) ?>"><label for="news-page-size">Einträge pro Seite</label><select class="wc-pagination__select uk-select" onchange="this.form.requestSubmit()" name="per_page" id="news-page-size"><?php foreach([5,10,25] as $size): ?><option value="<?= $size ?>"<?= $perPage===$size?' selected':'' ?>><?= $size ?></option><?php endforeach; ?></select><noscript><button type="submit" class="wc-pagination__link">Anzeigen</button></noscript></form>
 <div class="wc-pagination__links">
  <?php if($page>1): ?><a class="wc-pagination__link wc-pagination__link--direction" href="<?= e($pageUrl($page-1)) ?>" aria-label="Vorige News-Seite"><span uk-icon="chevron-left" aria-hidden="true"></span><span>Zurück</span></a><?php else: ?><button class="wc-pagination__link wc-pagination__link--direction is-disabled" disabled aria-label="Vorige News-Seite"><span uk-icon="chevron-left" aria-hidden="true"></span><span>Zurück</span></button><?php endif; ?>
  <?php for($n=max(1,$page-2);$n<=min($pages,$page+2);$n++): ?><a class="wc-pagination__link<?= $n===$page?' is-active':'' ?>" href="<?= e($pageUrl($n)) ?>"<?= $n===$page?' aria-current="page"':'' ?>><?= $n ?></a><?php endfor; ?>
  <?php if($more): ?><a class="wc-pagination__link wc-pagination__link--direction" href="<?= e($pageUrl($page+1)) ?>" aria-label="Nächste News-Seite"><span>Weiter</span><span uk-icon="chevron-right" aria-hidden="true"></span></a><?php else: ?><button class="wc-pagination__link wc-pagination__link--direction is-disabled" disabled aria-label="Nächste News-Seite"><span>Weiter</span><span uk-icon="chevron-right" aria-hidden="true"></span></button><?php endif; ?>
 </div>
</nav>
<?php endif; ?>
