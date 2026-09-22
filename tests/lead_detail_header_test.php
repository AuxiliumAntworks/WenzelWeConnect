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
        }
    }
}

namespace {
    use App\Auth\Auth;
    use App\Admin\Layout;

    $source = file_get_contents(__DIR__ . '/../app/Http/Controller/LeadController.php');
    if (!preg_match('/^\h*\\\\App\\\\Admin\\\\Layout::pageStart\([^\n]+\);/m', $source, $match)) {
        throw new RuntimeException('Lead-Detail muss den Firmennamen an den gemeinsamen Seitenkopf übergeben.');
    }
    foreach (['Muster & Partner GmbH', '  Firma <Test>  ', '', '   ', null] as $company) {
        $lead = ['subject' => 'Nachfassen * Angebot Nr. WEL26-00395 * Lagerlogistik', 'customer_name' => $company];
        eval('use App\\Auth\\Auth; ' . $match[0]);
        $expected = [$lead['subject'], 'Lead-Detail', Auth::user(), trim((string)$company) ?: 'Leads'];
        if (Layout::$header !== $expected) {
            throw new RuntimeException('Falscher Firmenname, Rückfall oder veränderter Lead-Betreff.');
        }
    }
    echo "Lead detail header: company, fallback and unchanged subject passed.\n";
}
