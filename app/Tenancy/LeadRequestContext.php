<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Auth\Auth;
use PDO;
use RuntimeException;

/** Request/form binding for the existing lead pages; never infer ownership from customers. */
final class LeadRequestContext
{
    public static function access(PDO $pdo): ?LeadRecordAccess
    {
        if (!LeadTenantMode::enabled()) return null;
        $actor = (int)(Auth::user()['id'] ?? 0);
        $workspace = (new TenantWorkspace($pdo))->state($actor, $_SESSION);
        $post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
        $request = null;
        if ($post && (isset($_POST['_lead_context']) || isset($_POST['_lead_signature']))) {
            $payload = $_POST['_lead_context'] ?? null;
            $signature = $_POST['_lead_signature'] ?? null;
            if (!is_string($payload) || !is_string($signature)) throw new RuntimeException('Ungültiger Lead-Formularbezug.',422);
            if (empty($_SESSION['tenant_permission_form_key'])) throw new RuntimeException('Ungültiger Lead-Formularbezug.',422);
            $context = PermissionFormContext::verify($payload,$signature,$_SESSION['tenant_permission_form_key'] ?? '',$actor);
            if (($context['type'] ?? null) !== 'lead_workspace' || !is_int($context['tenant'] ?? null)) throw new RuntimeException('Ungültiger Lead-Formularbezug.',422);
            // A still-open form retains its original tenant across another tab's selection.
            $tenant = $context['tenant'];
        } elseif ($post) {
            // Compatibility for forms opened before deployment: the former sole tenant.
            // This path still requires live Wenzel rights and Wenzel record ownership.
            // Nutzerauftrag 25.11.2026 (Fachbereich Leads): in the workspace of a further tenant an unsigned POST acts
            // in that workspace, never silently in the legacy owner.
            $request = TenantRequestContext::current();
            $tenant = $request !== null && !$request['legacy_owner'] ? (int)$request['tenant'] : (new LeadTenantOwnership($pdo))->legacyTenant();
        } else {
            $tenant = isset($_GET['tenant']) ? (filter_var($_GET['tenant'],FILTER_VALIDATE_INT) ?: 0) : (int)($workspace['current']['id'] ?? 0);
        }
        // Fachbereich Leads (25.11.2026): in a further tenant's workspace every lead request (link parameter, signed form
        // from another tab) stays in that workspace; the area release of exactly this tenant was checked by the router.
        $request ??= TenantRequestContext::current();
        if ($request !== null && !$request['legacy_owner'] && $tenant !== (int)$request['tenant']) {
            throw new RuntimeException('Dieser Lead-Aufruf gehört zu einem anderen Mandanten. Bitte zuerst den Mandanten wechseln.',403);
        }
        if (!in_array($tenant,array_map(static fn(array $t): int => (int)$t['id'],$workspace['available']),true)) {
            throw new RuntimeException('Der Arbeitsmandant ist nicht verfügbar.',403);
        }
        $access = new LeadRecordAccess($pdo,$actor,$tenant);
        if (!$access->allowed($post)) throw new RuntimeException('Kein Zugriff auf Leads in diesem Mandanten.',403);
        return $access;
    }

    public static function context(PDO $pdo): ?array
    {
        $access=self::access($pdo);
        return $access ? ['actor'=>$access->actor,'tenant'=>$access->tenant] : null;
    }

    public static function url(string $url,?PDO $pdo=null): string
    {
        if (!LeadTenantMode::enabled()) return $url;
        $access=self::access($pdo??\App\Core\Database::pdo());
        return self::urlFor($url,$access);
    }

    /** Reuse an already authorized page context for links without repeated workspace reads. */
    public static function urlFor(string $url,?LeadRecordAccess $access): string
    {
        if(!$access)return $url;
        $parts=explode('#',$url,2);
        $urlParts=explode('?',$parts[0],2);$query=[];
        if(isset($urlParts[1]))parse_str($urlParts[1],$query);
        $query['tenant']=$access->tenant;
        return $urlParts[0].'?'.http_build_query($query).(isset($parts[1])?'#'.$parts[1]:'');
    }

    public static function formFields(?PDO $pdo = null): string
    {
        if (!LeadTenantMode::enabled()) return '';
        $pdo ??= \App\Core\Database::pdo();
        $access = self::access($pdo);
        if (!$access) return '';
        return self::fieldsFor($access);
    }

    public static function fieldsFor(LeadRecordAccess $access): string
    {
        $_SESSION['tenant_permission_form_key'] ??= bin2hex(random_bytes(32));
        $fields = PermissionFormContext::sign(['actor'=>$access->actor,'tenant'=>$access->tenant,'type'=>'lead_workspace','expires'=>PHP_INT_MAX],$_SESSION['tenant_permission_form_key']);
        return '<input type="hidden" name="_lead_tenant" value="'.$access->tenant.'"><input type="hidden" name="_lead_context" value="'.htmlspecialchars($fields['context'],ENT_QUOTES,'UTF-8').'"><input type="hidden" name="_lead_signature" value="'.$fields['signature'].'">';
    }
}
