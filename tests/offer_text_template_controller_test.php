<?php
declare(strict_types=1);

namespace App\Http\Controller {
    // Replace only offer readiness, CSRF and redirect boundaries. The actual
    // controller, services and database writes execute without modification.
    require_once __DIR__.'/support/offer_module_access_stub.php';
function require_offers_ready(): void {}
    function current_user_id(): ?int { return $_SESSION['user_id'] ?? null; }
    function csrf_check(): void {
        $GLOBALS['templateControllerCsrfCalls']++;
        if (!$GLOBALS['templateControllerCsrfValid']) { throw new \RuntimeException('Rejected CSRF'); }
    }
    final class TextTemplateTestRedirect extends \RuntimeException {}
    function redirect(string $url): never { throw new TextTemplateTestRedirect($url); }
}

namespace {
    require __DIR__.'/support/offer_text_template_bootstrap.php';
    $pdo = $contactPdo;
    require __DIR__.'/support/offer_block_readiness_schema.php';
    readinessTestSchema($pdo, false, false);
    $controller = new App\Http\Controller\OfferSettingsController();
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SESSION['user_id'] = 104;
    $GLOBALS['templateControllerCsrfCalls'] = 0;
    $GLOBALS['templateControllerCsrfValid'] = false;
    $state = static fn()=>[
        $pdo->query('SELECT * FROM offer_text_templates ORDER BY id')->fetchAll(),
        $pdo->query('SELECT * FROM offer_blocks ORDER BY id')->fetchAll(),
        $pdo->query('SELECT * FROM offer_block_instances ORDER BY id')->fetchAll(),
        $pdo->query('SELECT * FROM audit_logs ORDER BY id')->fetchAll(),
    ];
    foreach (['save_template','delete_template','apply_justify_existing_texts'] as $action) {
        $_POST = ['action'=>$action,'id'=>1,'title'=>'Changed'];
        $before = $state();
        try { $controller->textTemplates(); throw new RuntimeException('Missing CSRF rejection.'); }
        catch (RuntimeException $e) { orderingAssertSame('Rejected CSRF',$e->getMessage(),'Controller bypassed CSRF.'); }
        orderingAssertSame($before,$state(),'Rejected request reached persistence or audit.');
    }
    orderingAssertSame(3,$GLOBALS['templateControllerCsrfCalls'],'Not every write action checked CSRF.');
    $GLOBALS['templateControllerCsrfValid'] = true;
    $post = static function(array $input) use ($controller): string {
        $_POST = $input;
        try { $controller->textTemplates(); }
        catch (App\Http\Controller\TextTemplateTestRedirect $redirect) { return $redirect->getMessage(); }
        throw new RuntimeException('Successful template action did not redirect.');
    };
    $url = $post(['title'=>'Created through controller','is_active'=>1,'content'=>'Stored content']);
    $id = (int)$pdo->query('SELECT MAX(id) FROM offer_text_templates')->fetchColumn();
    orderingAssertSame('/system/settings/text-templates?edit='.$id.'&saved=1',$url,'Save redirect changed.');
    $row = App\Services\OfferTextTemplateService::settingsData($pdo,$id)['edit'];
    contactRoleAssert($row['content']==='Stored content' && $row['updated_by']===104,'Controller did not pass request/actor to service.');
    orderingAssertSame('/system/settings/text-templates?saved=1',$post(['action'=>'delete_template','id'=>$id]),'Deactivate redirect changed.');
    orderingAssertSame(0,App\Services\OfferTextTemplateService::settingsData($pdo,$id)['edit']['is_active'],'Controller did not deactivate template.');
    orderingAssertSame('/system/settings/text-templates?saved=1&bulk_justify=1&blocks=4&instances=8',$post(['action'=>'apply_justify_existing_texts']),'Bulk justification response counts changed.');
    orderingAssertSame(6,$GLOBALS['templateControllerCsrfCalls'],'Successful actions skipped CSRF.');
    orderingAssertSame(104,$pdo->query('SELECT user_id FROM audit_logs ORDER BY id DESC LIMIT 1')->fetchColumn(),'Controller lost bulk audit identity.');
    echo "offer text template controller test passed\n";
}
