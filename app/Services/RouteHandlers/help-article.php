<?php

declare(strict_types=1);

use App\Core\Env;
use App\Core\Database;
use App\Core\Audit;
use App\Auth\Auth;
use App\Auth\Totp;
use App\Auth\WebAuthn;
use App\Admin\Layout;
use App\Admin\Ui;
use App\Admin\SuperadminDataDashboard;
use App\External\MssqlContacts;
use App\Services\Address0ImportAnalysisService;
use App\Services\MonthlyVatCheckService;
use App\Services\MssqlAddressJobService;
use App\Services\UserPreferenceService;
use App\Support\CountryNormalizer;
use App\Help\HelpService;

return static function (): void {
    Auth::requireLogin();
    if (!HelpService::canView()) { http_response_code(404); exit('Hilfe nicht verfügbar.'); }
    $slug = trim((string)($_GET['slug'] ?? ''));
    $article = HelpService::article($slug);
    if (!$article || !HelpService::articleAllowed($article)) { http_response_code(404); exit('Hilfethema nicht gefunden.'); }
    $category = trim((string)($article['category'] ?? 'Hilfe')) ?: 'Hilfe';
    $categoryArticles = array_values(array_filter(HelpService::articles(), static fn(array $item): bool => (string)($item['category'] ?? '')===$category && HelpService::articleAllowed($item)));
    page_start((string)$article['title'], (string)($article['summary'] ?? ''), null, 'Hilfe & Handbuch');
    echo '<div class="w-help-article-layout"><nav class="w-help-article-nav" aria-label="Hilfethemen in '.e($category).'"><strong>'.e($category).'</strong><ul class="uk-nav uk-nav-default uk-margin-small-top">';
    foreach ($categoryArticles as $item) echo '<li'.((string)$item['slug']===$slug?' class="uk-active"':'').'><a href="/admin/help/article?slug='.rawurlencode((string)$item['slug']).'">'.e((string)$item['title']).'</a></li>';
    echo '</ul><hr><a href="/admin/help"><span uk-icon="arrow-left"></span> Hilfe-Center</a></nav><article class="w-help-article"><div class="w-help-meta"><span>'.e($category).'</span>'.(!empty($article['verified_build'])?'<span>Geprüft: '.e((string)$article['verified_build']).'</span>':'').(!empty($article['verified_at'])?'<span>'.e((string)$article['verified_at']).'</span>':'').'</div>'.(string)$article['html'];
    $relatedArticles=[];
    foreach ((array)($article['related'] ?? []) as $relatedSlug) {
        $related=HelpService::article((string)$relatedSlug);
        if ($related && HelpService::articleAllowed($related)) $relatedArticles[]=$related;
    }
    if ($relatedArticles) {
        echo '<section class="w-help-related"><h2>Verwandte Themen</h2><div class="w-help-results">';
        foreach ($relatedArticles as $related) echo '<a class="w-help-result" href="/admin/help/article?slug='.rawurlencode((string)$related['slug']).'"><strong>'.e((string)$related['title']).'</strong><span>'.e((string)($related['summary'] ?? '')).'</span></a>';
        echo '</div></section>';
    }
    echo '<hr><div class="w-actionbar"><strong>War diese Anleitung hilfreich?</strong><button class="uk-button uk-button-default uk-button-small w-improvement-open" type="button" data-improvement-open><span uk-icon="comment"></span> Fehler oder Ergänzung melden</button></div></article></div>';
    page_end(); exit;

};
