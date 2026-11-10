<?php
declare(strict_types=1);

namespace App\Auth {
    final class Auth {
        /** Steht für die Berechtigung „Ausschreibungen löschen“ (tenders.delete); Superadmin/Sysadmin: tests/trash_permission_mariadb_test.php */
        public static bool $sysadmin = true;
        public static array $checked = [];
        public static bool $viewAs = false;
        public static bool $impersonating = false;
        public static function requireLogin(): void {}
        public static function isSysadmin(?int $id = null): bool { throw new \LogicException('Delete access must use TrashPermission'); }
        public static function can(string $permission): bool { self::$checked[] = $permission; return self::$sysadmin && $permission === 'tenders.delete'; }
        public static function isViewAsActive(): bool { return self::$viewAs; }
        public static function isImpersonating(): bool { return self::$impersonating; }
    }
}
namespace App\Core {
    final class Database {
        public static function pdo(): \PDO { return new \PDO('sqlite::memory:'); }
    }
}
namespace App\Tenancy {
    final class TenantTenderMode {
        public static bool $enabled = true;
        public static function enabled(): bool { return self::$enabled; }
    }
    final class TenantCustomerRelation {
        public static function tenderContext(\PDO $pdo): array {
            return ['actor' => 1, 'tenant' => 2, 'workspace' => 'revision-2'];
        }
    }
    final class TenantTenderTrash {
        public function __construct(mixed ...$args) {}
        public function change(mixed ...$args): void {
            $GLOBALS['deleted'] = $args;
            throw new \RuntimeException('synthetic-delete-reached');
        }
    }
}
namespace {
    require dirname(__DIR__).'/vendor/autoload.php';
    function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
    function csrf_check(): void {
        if (($_POST['_csrf'] ?? '') !== 'synthetic-csrf') throw new DomainException('CSRF');
    }
    function checkDelete(bool $condition, string $message): void {
        if (!$condition) throw new RuntimeException($message);
    }
    use App\Auth\Auth;
    use App\Http\Controller\TenantTenderDeleteController;
    use App\Tenancy\PermissionFormContext;
    use App\Tenancy\TenantTenderMode;
    use App\Tenancy\TenantTenderWorkspace;

    $row = ['id' => 137, 'title' => 'Synthetic tender'];
    $_SESSION = ['tenant_permission_form_key' => 'synthetic-session-secret'];
    $fields = TenantTenderDeleteController::fields(1, 2, 'revision-2', $row);
    $context = PermissionFormContext::verify($fields['context'], $fields['signature'], $_SESSION['tenant_permission_form_key'], 1);
    checkDelete($context['subject'] === 137 && $context['tenant'] === 2 && $context['workspace'] === 'revision-2', 'Form context mismatch');
    checkDelete($context['expected'] === TenantTenderWorkspace::version($row), 'Missing stale-record binding');
    foreach (['normal-user', 'blocked-user', 'revoked', 'view-as', 'impersonating'] as $mode) {
        Auth::$sysadmin = in_array($mode, ['view-as', 'impersonating'], true);
        Auth::$viewAs = $mode === 'view-as';
        Auth::$impersonating = $mode === 'impersonating';
        checkDelete(TenantTenderDeleteController::fields(1, 2, 'revision-2', $row) === [], 'Delete button exposed: '.$mode);
    }
    foreach ([false,true] as $restore) {
    Auth::$sysadmin=true;Auth::$viewAs=false;Auth::$impersonating=false;
    $fields=TenantTenderDeleteController::fields(1,2,'revision-2',$row+['expected'=>TenantTenderWorkspace::version($row)],$restore);
    $context=PermissionFormContext::verify($fields['context'],$fields['signature'],$_SESSION['tenant_permission_form_key'],1);
    foreach (['allowed', 'normal-user', 'blocked-user', 'revoked', 'view-as', 'impersonating', 'mode-off', 'get', 'csrf', 'bad-signature', 'array-context', 'id-swap', 'tenant-swap', 'actor-swap', 'workspace-swap', 'expired', 'wrong-type', 'extra-field'] as $mode) {
        Auth::$sysadmin = !in_array($mode, ['normal-user', 'blocked-user', 'revoked'], true);
        Auth::$viewAs = $mode === 'view-as';
        Auth::$impersonating = $mode === 'impersonating';
        TenantTenderMode::$enabled = $mode !== 'mode-off';
        $_SERVER['REQUEST_METHOD'] = $mode === 'get' ? 'GET' : 'POST';
        $_POST = $fields + ['_csrf' => 'synthetic-csrf', 'tender_id' => '137'];
        $altered = $context;
        switch ($mode) {
            case 'csrf': $_POST['_csrf'] = 'invalid'; break;
            case 'bad-signature': $_POST['signature'] = str_repeat('0', 64); break;
            case 'array-context': $_POST['context'] = []; break;
            case 'id-swap': $_POST['tender_id'] = '138'; break;
            case 'tenant-swap': $altered['tenant'] = 3; break;
            case 'actor-swap': $altered['actor'] = 2; break;
            case 'workspace-swap': $altered['workspace'] = 'revision-1'; break;
            case 'expired': $altered['expires'] = time() - 1; break;
            case 'wrong-type': $altered['type'] = 'tender_write'; break;
            case 'extra-field': $_POST['unexpected'] = 'x'; break;
        }
        if ($altered !== $context) $_POST = array_replace($_POST, PermissionFormContext::sign($altered, $_SESSION['tenant_permission_form_key']));
        unset($GLOBALS['deleted']);
        http_response_code(200);
        try { $controller=new TenantTenderDeleteController(); $restore ? $controller->restore() : $controller->delete(); }
        catch (RuntimeException $error) {
            if ($mode !== 'allowed' || $error->getMessage() !== 'synthetic-delete-reached') throw $error;
        }
        if ($mode === 'allowed') {
            checkDelete(($GLOBALS['deleted'] ?? null) === [1, 2, 137, $restore, $context['expected'], $context['request']], 'Delete context not forwarded');
        } else {
            checkDelete(!isset($GLOBALS['deleted']), 'Unauthorized deletion reached service: '.$mode);
            $expected = match ($mode) { 'get' => 405, 'array-context', 'extra-field' => 422, 'workspace-swap' => 409, default => 403 };
            checkDelete(http_response_code() === $expected, 'Wrong rejection status: '.$mode);
        }
    }
    }
    checkDelete(array_unique(Auth::$checked) === ['tenders.delete'], 'Wrong permission key checked');
    echo "Tender delete/restore controller: form visibility, POST/CSRF, signed actor/tenant/record/workspace, expiry and role/view restrictions passed.\n";
}
