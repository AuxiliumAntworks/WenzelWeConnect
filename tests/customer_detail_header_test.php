<?php
declare(strict_types=1);

namespace App\Admin {
    final class Layout {
        public static function pageStart(string $title, string $subtitle = '', ?array $user = null, ?string $kicker = null): void {
            \verify_customer_header($title, $subtitle);
        }
    }
}
namespace {

final class CustomerHeaderVerified extends RuntimeException {}

function verify_customer_header(string $title, string $subtitle = ''): void
{
    $html = (string)($GLOBALS['wenzel_page_header_aside_html'] ?? '');
    if (!str_contains($html, 'href="/system/customers"')
        || !str_contains($html, 'Zur Übersicht')
        || !str_contains($html, 'wc-page-header__back')) {
        throw new RuntimeException('Kundendetail: Übersichtsbutton fehlt beim Rendern des Headers.');
    }
    throw new CustomerHeaderVerified();
}

require __DIR__.'/../app/bootstrap.php';
require_once __DIR__.'/../app/Helpers/admin.php';

$c = ['name' => 'Testkunde'];
try {
    require __DIR__.'/../app/Views/customers/show.php';
    throw new RuntimeException('Kundendetail-Header wurde nicht gerendert.');
} catch (CustomerHeaderVerified) {
    echo "Customer detail header: overview button available before header rendering.\n";
}

}
