<?php
    page_start('Hilfe & Handbuch', 'Antworten nach Arbeitsablauf, Rolle oder aktueller Systemseite finden.', null, 'Wenzel-Hilfesystem');
    echo '<form method="get" class="w-help-center-search"><input class="uk-input" type="search" name="q" value="'.e($query).'" placeholder="Hilfethemen durchsuchen, z. B. Disponent Tagespreis" autofocus><button class="uk-button w-primary" type="submit"><span uk-icon="search"></span> Suchen</button></form>';
    if ($query !== '') {
        echo '<div class="w-actionbar uk-margin-large-top"><div><h2 class="w-card-title">Suchergebnisse</h2><p class="w-card-subtitle">'.count($articles).' passende Themen für „'.e($query).'“</p></div><a href="/system/help" class="uk-button uk-button-default">Suche zurücksetzen</a></div><div class="w-help-results">';
        foreach ($articles as $article) echo '<a class="w-help-result" href="/system/help/article?slug='.rawurlencode((string)$article['slug']).'"><strong>'.e((string)$article['title']).'</strong><span>'.e((string)($article['summary'] ?? '')).'</span></a>';
        if (!$articles) echo '<div class="w-empty">Kein passendes Hilfethema gefunden. Verwenden Sie „Verbesserung vorschlagen“, um das fehlende Thema zu melden.</div>';
        echo '</div>';
    } else {
        echo '<h2 class="w-card-title uk-margin-large-top">Themenbereiche</h2><div class="w-help-category-grid">';
        foreach ($categories as $category=>$items) {
            $first=$items[0] ?? null;
            if (!$first) continue;
            echo '<a class="w-help-category-card" href="/system/help/article?slug='.rawurlencode((string)$first['slug']).'"><strong>'.e($category).'</strong><span>'.count($items).' '.(count($items)===1?'Thema':'Themen').'</span></a>';
        }
        echo '</div><h2 class="w-card-title uk-margin-large-top">Alle Hilfethemen</h2><div class="w-help-results">';
        foreach ($articles as $article) echo '<a class="w-help-result" href="/system/help/article?slug='.rawurlencode((string)$article['slug']).'"><strong>'.e((string)$article['title']).'</strong><span>'.e((string)($article['summary'] ?? '')).'</span></a>';
        echo '</div>';
    }
    page_end();
