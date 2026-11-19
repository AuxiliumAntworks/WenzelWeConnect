<?php
    page_start((string)$article['title'], (string)($article['summary'] ?? ''));
    echo '<div class="w-help-article-layout"><nav class="w-help-article-nav" aria-label="Hilfethemen in '.e($category).'"><strong>'.e($category).'</strong><ul class="uk-nav uk-nav-default uk-margin-small-top">';
    foreach ($categoryArticles as $item) echo '<li'.((string)$item['slug']===$slug?' class="uk-active"':'').'><a href="/system/help/article?slug='.rawurlencode((string)$item['slug']).'">'.e((string)$item['title']).'</a></li>';
    echo '</ul><hr><a href="/system/help"><span uk-icon="arrow-left"></span> Hilfe-Center</a></nav><article class="w-help-article"><div class="w-help-meta"><span>'.e($category).'</span>'.(!empty($article['verified_build'])?'<span>Geprüft: '.e((string)$article['verified_build']).'</span>':'').(!empty($article['verified_at'])?'<span>'.e((string)$article['verified_at']).'</span>':'').'</div>'.(!empty($article['edit_url'])?'<div class="w-actions uk-margin-bottom">'.\App\Admin\Ui::button('Hilfe bearbeiten',(string)$article['edit_url'],'secondary','pencil').'</div>':'').(string)$article['html'];
    if ($relatedArticles) {
        echo '<section class="w-help-related"><h2>Verwandte Themen</h2><div class="w-help-results">';
        foreach ($relatedArticles as $related) echo '<a class="w-help-result" href="/system/help/article?slug='.rawurlencode((string)$related['slug']).'"><strong>'.e((string)$related['title']).'</strong><span>'.e((string)($related['summary'] ?? '')).'</span></a>';
        echo '</div></section>';
    }
    echo '<hr><div class="w-actionbar"><strong>War diese Anleitung hilfreich?</strong><button class="uk-button uk-button-default uk-button-small w-improvement-open" type="button" data-improvement-open><span uk-icon="comment"></span> Fehler oder Ergänzung melden</button></div></article></div>';
    page_end();
