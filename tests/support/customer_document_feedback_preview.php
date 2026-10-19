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
        foreach (['vendor/uikit/uikit.min.css', 'assets/admin/admin-pro.css', 'assets/design-system/wc-design-system.css','assets/admin/editor-variables.css'] as $asset) {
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
    function current_user_id(): int { return 1; }
    function page_end(): void { echo '</main><script src="/vendor/editorjs/editorjs.umd.js"></script><script src="/vendor/editorjs/header.umd.js"></script><script src="/vendor/editorjs/list.umd.js"></script><script src="/assets/admin/editor-variables.js"></script><script src="/assets/admin/editorjs-init.js"></script><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><script src="/assets/admin/global-toast.js"></script></body></html>'; }

    $_SESSION=['_csrf'=>'synthetic-document-csrf'];
    $long=isset($_GET['long']);$status=$_GET['status']??'internal_review';
    $document=['id'=>21,'document_number'=>'DOC-SYN-21','title'=>'Synthetisches Kundendokument','status'=>$status,'document_type'=>$_GET['type']??'letter','contact_first_name'=>'Erika','contact_last_name'=>$long?str_repeat('Beispieldoppelname ',6):'Muster','approval_mode'=>'all','customer_name'=>$long?str_repeat('Kunde Süd & Partner GmbH ',4):'Kunde Süd & Partner GmbH','customer_email'=>'kunde@example.invalid','contact_email'=>'erika@example.invalid','offer_id'=>1,'offer_number'=>'AN-SYN-1','offer_title'=>$long?str_repeat('Langer Angebotstitel ',5):'Synthetisches Angebot','subject'=>'Unterlagen zum Angebot','created_at'=>'2026-10-16 08:00:00','created_by_name'=>'Max Mustermann','document_date'=>'2026-10-16','body_html'=>'<p>Unveränderter Dokumentinhalt</p>','public_token'=>'synthetic-token','original_name'=>'Anlage.pdf','public_enabled'=>1];
    $approvals=[['approver_user_id'=>1,'approver_name'=>'Max Mustermann','status'=>'pending','comment'=>'','decided_at'=>null],['approver_user_id'=>2,'approver_name'=>'Historische Person','status'=>'approved','comment'=>'Historischer Text & Zeichen','decided_at'=>'2026-10-15 10:00:00']];
    $events=[['event_type'=>'saved','created_at'=>'2026-10-15 09:00:00','user_name'=>'Historische Person','recipient_email'=>'','comment'=>"Historischer Verlauf\nZweite Zeile"]];
    $attachments=[['original_name'=>'Anlage.pdf','title'=>'Anlage']];$downloads=[['created_at'=>'2026-10-15 11:00:00','client_ip'=>'192.0.2.1','filename'=>'Dokument.pdf']];
    $users=[['id'=>1,'name'=>'Max Mustermann','email'=>'max@example.invalid'],['id'=>3,'name'=>'Erika Muster','email'=>'erika@example.invalid']];$documentFeatureWarnings=[];
    if(isset($_GET['feedback'])) {
        $path=getenv('DOCUMENT_REVIEW_FEEDBACK_FIXTURES');
        if(!$path||!str_starts_with($path,'/private/tmp/'))throw new RuntimeException('Private fixture required');
        $fixtures=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
        $documentReviewReceipt=$fixtures[$_GET['feedback']];
    }
    if(isset($_GET['documentActionForms'])&&is_array($_GET['documentActionForms']))$documentActionForms=$_GET['documentActionForms'];
    require $argv[1];
}
