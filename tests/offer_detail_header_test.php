<?php
declare(strict_types=1);

namespace App\Auth {
    final class Auth {
        public static function user(): array { return ['id' => 1]; }
    }
}

namespace App\Admin {
    final class Layout {
        public static array $header = [];
        public static function pageStart(string $title, string $subtitle = '', ?array $user = null, ?string $kicker = null): void {
            self::$header = [$title, $subtitle, $user, $kicker];
            throw new \RuntimeException('header captured');
        }
    }
}

namespace {
    function page_back_action(string $url, string $label): void {}

    foreach (['Muster & Partner GmbH', '  Firma <Test>  ', '', '   ', null] as $customer) {
        $o = ['offer_number' => 'WEL26-00543', 'title' => 'Anfrage Wasserspulentransporte',
            'customer_name' => $customer, 'offer_company_name' => 'Wenzel Logistics GmbH'];
        try {
            require __DIR__ . '/../app/Views/offers/show.php';
        } catch (\RuntimeException $exception) {
            if ($exception->getMessage() !== 'header captured') { throw $exception; }
        }
        $expected = ['Angebot WEL26-00543', $o['title'], ['id' => 1], trim((string)$customer) ?: 'Kunde nicht zugeordnet'];
        if (\App\Admin\Layout::$header !== $expected) {
            throw new \RuntimeException('Offer header must use the customer and preserve number and title.');
        }
    }
    echo "Offer detail header: customer, fallback and unchanged number/title passed.\n";
}
