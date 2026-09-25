<?php
declare(strict_types=1);

namespace App\Auth {
    final class Auth {
        public static function user(): ?array { return null; }
    }
}

namespace App\Admin {
    // Stop at the layout boundary: exercise the real view and page_start helper
    // without a session, database, or the rest of the page's dependencies.
    final class Layout {
        public static function pageStart(string $title, string $subtitle, ?array $user, ?string $active, bool $compact): void {
            $caller = debug_backtrace(0, 2)[1];
            if (count($caller['args']) > 3 || $compact || $title === '') {
                throw new \RuntimeException('Invalid page_start contract.');
            }
            throw new \HeaderReached($title);
        }
    }
}

namespace {
    final class HeaderReached extends \RuntimeException {}
    require dirname(__DIR__).'/vendor/autoload.php';
    require dirname(__DIR__).'/app/Helpers/helpers.php';
    require dirname(__DIR__).'/app/Helpers/admin.php';

    set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
        throw new \ErrorException($message, 0, $severity, $file, $line);
    });
    $cases = [
        ['settings/fuel-surcharges', ['types'=>[], 'fuelBlock'=>null], 'Zuschlagsarten'],
        ['newsletters/index', [], 'Newsletter'],
        ['newsletters/attachments', [], 'Globale Anhänge'],
        ['newsletters/settings', [], 'Newsletter-Einstellungen'],
        ['newsletters/templates', [], 'Newsletter-Vorlagen'],
        ['newsletters/template-edit', ['isNew'=>true], 'Neue Vorlage'],
        ['newsletters/template-edit', ['isNew'=>false], 'Vorlage bearbeiten'],
        ['newsletters/list-create', [], 'Empfängerliste erstellen'],
        ['newsletters/list-edit', [], 'Excel-Liste bearbeiten'],
        ['newsletters/list-show', ['list'=>['name'=>'Testliste','recipient_count'=>0]], 'Testliste'],
        ['newsletters/campaign-edit', ['campaign'=>null], 'Neue Newsletter-Kampagne'],
        ['newsletters/campaign-edit', ['campaign'=>null,'preset'=>'company_presentation','campaignPreset'=>['system_lead_id'=>745]], 'Neue Newsletter-Kampagne'],
        ['newsletters/campaign-edit', ['campaign'=>['title'=>'Entwurf','status'=>'draft']], 'Entwurf'],
        ['newsletters/campaign-edit', ['campaign'=>['title'=>'Versendet','status'=>'sent']], 'Versendet'],
        ['help/index', [], 'Hilfe & Handbuch'],
        ['help/article', ['article'=>['title'=>'Testartikel']], 'Testartikel'],
        ['system/help', [], 'Hilfesystem'],
    ];
    $renderer = new \App\Views\ViewRenderer();
    foreach ($cases as [$view, $data, $title]) {
        $bufferLevel = ob_get_level();
        try {
            $renderer->render($view, $data);
            throw new \RuntimeException('Header missing: '.$view);
        } catch (HeaderReached $result) {
            if ($result->getMessage() !== $title || ob_get_level() !== $bufferLevel) {
                throw new \RuntimeException('Unexpected header or output buffer: '.$view);
            }
        } finally {
            unset($GLOBALS['wenzel_page_header_aside_html']);
        }
    }
    restore_error_handler();
    echo 'page_start view contract: '.count($cases)." cases passed\n";
}
