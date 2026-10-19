<?php
use App\Admin\Ui;
// Reference: shared Layout::pageStart header, read from server 16.10.2026. Outer application navigation excluded.
$headerAsideHtml=trim((string)($GLOBALS['wenzel_page_header_aside_html']??''));unset($GLOBALS['wenzel_page_header_aside_html']);
        echo '<main class="uk-container w-container uk-margin-large-top uk-margin-large-bottom">';
        $hasHeaderLogo = trim((string)($headerLogo['src'] ?? '')) !== '';
        echo '<header class="w-page-hero wc-page-header'.($compact ? ' wc-page-header--compact' : '').($hasHeaderLogo ? ' wc-page-header--with-logo' : '').'"><div class="wc-page-header__content"><div class="w-page-kicker wc-page-header__kicker">' . e($kicker) . '</div><h1 class="w-page-title wc-page-header__title">' . e($title) . '</h1>';
        if ($subtitle !== '' || $subtitleBadge !== null) {
            echo '<p class="w-page-subtitle wc-page-header__subtitle">' . ($subtitleAsBadge ? Ui::badge($subtitle, $subtitleStatus) : e($subtitle));
            if ($subtitleBadge !== null) {
                echo ($subtitle !== '' ? ' · ' : '').Ui::badge((string)($subtitleBadge['label'] ?? ''), (string)($subtitleBadge['status'] ?? 'neutral'), (string)($subtitleBadge['icon'] ?? ''));
            }
            echo '</p>';
        }
        echo '</div>';
        if ($hasHeaderLogo) {
            echo '<div class="w-page-header-logo wc-page-header__logo"><img src="'.e((string)$headerLogo['src']).'" alt="'.e((string)($headerLogo['alt'] ?? '')).'"></div>';
        }
        if ($headerAsideHtml !== '') {
            echo '<div class="wc-page-header__actions w-page-header-aside">'.$headerAsideHtml.'</div>';
        }
        echo '</header>';
