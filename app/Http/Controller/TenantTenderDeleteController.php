<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Auth\TrashPermission;
use App\Core\Database;
use App\Tenancy\PermissionConflict;
use App\Tenancy\PermissionFormContext;
use App\Tenancy\TenantCustomerRelation;
use App\Tenancy\TenantTenderTrash;
use App\Tenancy\TenantTenderMode;
use App\Tenancy\TenantTenderWorkspace;

final class TenantTenderDeleteController extends AbstractController
{
    /** Löschen, Papierkorb und Wiederherstellen: Berechtigung „Ausschreibungen löschen“, keine Rollenansicht/Impersonation. */
    public static function allowed(): bool
    {
        return TrashPermission::can(TrashPermission::TENDERS) && !Auth::isViewAsActive() && !Auth::isImpersonating();
    }

    public static function fields(int $actor, int $tenant, string $workspace, array $row, bool $restore = false): array
    {
        if (!self::allowed()) {
            return [];
        }
        $_SESSION['tenant_permission_form_key'] ??= bin2hex(random_bytes(32));
        return PermissionFormContext::sign([
            'actor' => $actor, 'tenant' => $tenant, 'workspace' => $workspace,
            'type' => $restore ? 'tender_restore' : 'tender_delete', 'subject' => (int)$row['id'],
            'expected' => $restore ? $row['expected'] : TenantTenderWorkspace::version($row),
            'request' => bin2hex(random_bytes(16)),
        ], $_SESSION['tenant_permission_form_key']);
    }

    public function delete(): string { return $this->handle(false); }
    public function restore(): string { return $this->handle(true); }

    public function index(): string
    {
        Auth::requireLogin();
        if (!TenantTenderMode::enabled() || !self::allowed()) {
            http_response_code(403); return 'Kein Zugriff auf den Ausschreibungs-Papierkorb.';
        }
        header('Cache-Control: private, no-store');
        try {
            ['actor'=>$actor, 'tenant'=>$tenant, 'workspace'=>$revision] = TenantCustomerRelation::tenderContext(Database::pdo());
            $listing = (new TenantTenderTrash(Database::pdo()))->page($actor, $tenant, $_GET);
            foreach ($listing['rows'] as &$row) $row['fields'] = self::fields($actor, $tenant, $revision, $row, true);
            unset($row);
            return $this->render('tenancy/tender-trash', $listing + ['tenant'=>$tenant]);
        } catch (\Throwable $error) {
            $status = $error instanceof \DomainException || $error->getCode() === 403 ? 403 : ($error instanceof \InvalidArgumentException ? 422 : 0);
            if (!$status) throw $error;
            http_response_code($status); return \e($error->getMessage());
        }
    }

    private function handle(bool $restore): string
    {
        header('Cache-Control: private, no-store');
        try {
            Auth::requireLogin();
            if (!self::allowed()) {
                throw new \DomainException('Keine Berechtigung zum Löschen von Ausschreibungen.');
            }
            if (!TenantTenderMode::enabled()) {
                throw new \DomainException('Mandantenfähige Ausschreibungen sind nicht aktiviert.');
            }
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
                http_response_code(405);
                header('Allow: POST');
                return 'POST erforderlich.';
            }
            \csrf_check();
            if (array_diff(array_keys($_POST), ['_csrf', 'context', 'signature', 'tender_id'])) {
                throw new \InvalidArgumentException('Nicht unterstützte Formularfelder.');
            }
            foreach (['context', 'signature'] as $key) {
                if (!is_string($_POST[$key] ?? null)) {
                    throw new \InvalidArgumentException('Signierter Löschbezug fehlt.');
                }
            }
            $id = filter_var($_POST['tender_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$id || $id < 1) throw new \InvalidArgumentException('Ungültige Ausschreibung.');
            ['actor' => $actor, 'tenant' => $tenant, 'workspace' => $revision] =
                TenantCustomerRelation::tenderContext(Database::pdo());
            $signed = PermissionFormContext::verify($_POST['context'], $_POST['signature'],
                $_SESSION['tenant_permission_form_key'] ?? '', $actor);
            if (($signed['type'] ?? null) !== ($restore ? 'tender_restore' : 'tender_delete') || ($signed['tenant'] ?? null) !== $tenant
                || ($signed['subject'] ?? null) !== $id || !is_string($signed['expected'] ?? null)
                || !is_string($signed['request'] ?? null)) {
                throw new \DomainException('Falscher Löschbezug.');
            }
            if (($signed['workspace'] ?? null) !== $revision) {
                throw new PermissionConflict('Arbeitsmandant wurde gewechselt. Bitte neu laden.');
            }
            (new TenantTenderTrash(Database::pdo()))
                ->change($actor, $tenant, $id, $restore, $signed['expected'], $signed['request']);
            $this->redirect('/system/tenders?'.http_build_query([
                'tenant' => $tenant, $restore ? 'restored' : 'trashed' => 1,
            ]), 303);
        } catch (\Throwable $error) {
            $status = $error instanceof PermissionConflict ? 409
                : ($error instanceof \DomainException ? 403
                    : ($error instanceof \InvalidArgumentException ? 422 : ($error->getCode() === 403 ? 403 : 0)));
            if (!$status) throw $error;
            http_response_code($status);
            return \e($error->getMessage());
        }
    }
}
