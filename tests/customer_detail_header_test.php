<?php
declare(strict_types=1);

namespace App\Admin {
    final class Layout {
        public static function pageStart(string $title, string $subtitle = '', ?array $user = null, ?string $kicker = null, ...$options): void {
            \verify_customer_header($title, $subtitle, $options['headerLogo'] ?? null);
        }
    }
}
namespace {

final class CustomerHeaderVerified extends RuntimeException {}

function verify_customer_header(string $title, string $subtitle = '', ?array $logo = null): void
{
    $html = (string)($GLOBALS['wenzel_page_header_aside_html'] ?? '');
    if (!str_contains($html, 'href="/system/customers"')
        || !str_contains($html, 'Zur Übersicht')
        || !str_contains($html, 'wc-page-header__back')) {
        throw new RuntimeException('Kundendetail: Übersichtsbutton fehlt beim Rendern des Headers.');
    }
    if (str_contains($html, '<img') || ($GLOBALS['expect_logo'] && ($logo['src'] ?? '') === '') || (!$GLOBALS['expect_logo'] && $logo !== null)) {
        throw new RuntimeException('Firmenlogo muss getrennt von den Aktionen übergeben werden.');
    }
    throw new CustomerHeaderVerified();
}

require __DIR__.'/../app/bootstrap.php';
require_once __DIR__.'/../app/Helpers/admin.php';

foreach ([false, true] as $withLogo) {
$GLOBALS['expect_logo'] = $withLogo;
unset($GLOBALS['wenzel_page_header_aside_html']);
$c = ['id'=>1, 'name' => 'Testkunde', 'customer_logo_path'=>$withLogo ? 'synthetic.svg' : ''];
try {
    require __DIR__.'/../app/Views/customers/show.php';
    throw new RuntimeException('Kundendetail-Header wurde nicht gerendert.');
} catch (CustomerHeaderVerified) {
    echo "Customer detail header: overview button available before header rendering.\n";
}
}

}
