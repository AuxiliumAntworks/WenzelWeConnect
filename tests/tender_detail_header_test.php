<?php
declare(strict_types=1);
namespace App\Services {
    final class TenderCatalogService {
        public static function statusLabel(string $status): string { return 'Entwurf'; }
    }
}
namespace App\Views {
    function page_start(string $title, string $subtitle = ''): void {
        $html = (string)($GLOBALS['wenzel_page_header_aside_html'] ?? '');
        if (!str_contains($html, 'href="/system/tenders"') || !str_contains($html, 'Zur Übersicht') || !str_contains($html, 'wc-page-header__back')) {
            throw new \RuntimeException('Overview button missing when detail header renders');
        }
        throw new \HeaderVerified();
    }
}
namespace {
    final class HeaderVerified extends RuntimeException {}
    require __DIR__.'/../app/bootstrap.php';
    require_once __DIR__.'/../app/Helpers/admin.php';
    try {
        \App\Views\TenderRenderer::renderDetail(['t'=>['title'=>'Testausschreibung','customer_name'=>'Testkunde','status_code'=>'draft']]);
        throw new RuntimeException('Detail header did not render');
    } catch (HeaderVerified) {
        echo "Tender detail header: overview button available before header rendering.\n";
    }
}
