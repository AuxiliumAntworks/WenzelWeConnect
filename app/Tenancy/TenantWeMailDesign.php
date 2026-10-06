<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use PDO;

/** Presentation only: never changes mailbox access, workspace releases or message content. */
final class TenantWeMailDesign
{
    public function __construct(private readonly PDO $pdo) {}

    public function load(int $actor, array &$session): ?array
    {
        if (!TenantDesignParameters::enabled() || !TenantWorkspace::enabled()) return null;
        $state = (new TenantWorkspace($this->pdo))->state($actor, $session);
        $tenant = $state['current'];
        // A visual enhancement must not introduce a new module-access requirement.
        if (!$tenant) return null;
        // Displaying one's workspace does not require permission to administer its design.
        $s = $this->pdo->prepare('SELECT b.values_json base_values,p.values_json own_values FROM tenant_design_parameter_profiles b LEFT JOIN tenant_design_parameter_profiles p ON p.scope_id=? WHERE b.scope_id=0');
        $s->execute([(int)$tenant['id']]);
        $row = $s->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new DomainException('Die Designgrundwerte des Arbeitsmandanten sind noch nicht eingerichtet.');
        $values = array_replace(json_decode($row['base_values'], true, 512, JSON_THROW_ON_ERROR), json_decode($row['own_values'] ?? '{}', true, 512, JSON_THROW_ON_ERROR));
        return ['tenant'=>$tenant, 'values'=>$values];
    }

    public function render(int $actor, array &$session, callable $render): mixed
    {
        $design = $this->load($actor, $session);
        if ($design === null) return $render();
        header('Cache-Control: private, no-store');
        return TenantDesignParameterContext::within((int)$design['tenant']['id'], $design['values'], $render, ['wemail_design'=>true]);
    }

    public function media(int $actor, array &$session, int $tenant, string $key): array
    {
        if (!in_array($key, ['main_logo','main_logo_dark','site_favicon'], true)) throw new DomainException('Unbekanntes Markenmedium.');
        $design = $this->load($actor, $session);
        if ($design === null || (int)$design['tenant']['id'] !== $tenant) throw new DomainException('Fremder Designbezug.');
        $sha = $design['values']['asset:'.$key] ?? '';
        if (!$sha && $key === 'main_logo_dark') $sha = $design['values']['asset:main_logo'] ?? '';
        if (!$sha) throw new DomainException('Kein Markenmedium hinterlegt.');
        $asset = (new TenantDesignParameterAssets($this->pdo,$tenant))->read($sha);
        if (!str_starts_with($asset['mime_type'], 'image/')) throw new DomainException('Ungültiges Markenmedium.');
        return $asset;
    }
}
