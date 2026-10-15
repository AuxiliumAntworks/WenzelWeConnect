<?php
declare(strict_types=1);

namespace App\Auth {
    final class Auth {
        public static function can(string $permission): bool { return true; }
    }
}

namespace {
    $_GET = json_decode($argv[2] ?? '{}', true, 512, JSON_THROW_ON_ERROR);
    $root = dirname(__DIR__, 2);
    spl_autoload_register(static function (string $class) use ($root): void {
        if (!str_starts_with($class, 'App\\')) return;
        $file = $root.'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) require $file;
    });
    require $root.'/app/Helpers/helpers.php';

    function page_back_action(string $href, string $label = 'Zurück'): void { $GLOBALS['documents_preview_back'] = [$href, $label]; }
    function page_start(string $title, string $subtitle = ''): void {
        echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Dokumente zum Angebot</title>';
        foreach (['vendor/uikit/uikit.min.css', 'assets/admin/admin-pro.css', 'assets/design-system/wc-design-system.css'] as $asset) {
            echo '<link rel="stylesheet" href="/'.$asset.'">';
        }
        echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top">';
        $compact = false; $kicker = 'Angebote'; $subtitleBadge = null; $subtitleAsBadge = false; $subtitleStatus = 'neutral'; $hasHeaderLogo = false;
        $headerAsideHtml = isset($GLOBALS['documents_preview_back'])
            ? \App\Admin\Ui::button($GLOBALS['documents_preview_back'][1], $GLOBALS['documents_preview_back'][0], 'secondary', 'arrow-left', ['class'=>'wc-page-header__back'])
            : '';
        $layout = file_get_contents(dirname(__DIR__, 2).'/app/Admin/Layout.php');
        $start = strpos($layout, "echo '<header class=\"w-page-hero");
        $end = strpos($layout, "echo '</header>';", $start) + strlen("echo '</header>';");
        eval(substr($layout, $start, $end - $start));
    }
    function page_end(): void { echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>'; }

    $offerId = 9;
    $tenantId = isset($_GET['tenant']) ? 1 : null;
    $long = isset($_GET['long']);
    $documentOffer = [
        'offer_number'=>'SYN-9',
        'customer_id'=>7,
        'customer_name'=>$long ? str_repeat('Kunde Süd & Partner ', 5) : 'Kunde Süd & Partner',
        'title'=>$long ? str_repeat('Langer Angebotstitel mit Umlauten ÄÖÜ ', 4) : 'Synthetisches Angebot',
    ];
    $offerDocuments = isset($_GET['empty']) ? [] : [[
        'id'=>11, 'file_name'=>$long ? str_repeat('Originalmail-mit-langem-Namen-', 5).'.eml' : 'Originalmail.eml',
        'document_type'=>'attachment', 'mime_type'=>'message/rfc822', 'file_size'=>2048, 'created_at'=>'2026-10-15 10:00:00',
    ]];
    $relatedDocuments = isset($_GET['related']) ? [
        ['id'=>21,'_document_source'=>'customer_document','document_type'=>'upload','title'=>'Lieferschein zum Angebot','original_name'=>$long ? str_repeat('Kundenanlage-', 6).'.pdf' : 'Kundenanlage.pdf','document_number'=>'','status'=>'draft','created_at'=>'2026-10-15 10:30:00','created_by_name'=>'Synthetische Person'],
        ['id'=>22,'_document_source'=>'customer_document','document_type'=>'letter','title'=>'Begleitschreiben','original_name'=>'','document_number'=>'BR-22','status'=>'released','created_at'=>'2026-10-15 10:45:00','created_by_name'=>'Synthetische Person'],
    ] : [];
    $relatedCustomerDocumentsReady = isset($_GET['related']);
    $relatedLeadDocumentsReady = false;
    $addressMapsReady = false;
    require $argv[1];
}
