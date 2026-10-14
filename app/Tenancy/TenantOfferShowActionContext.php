<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Views\TenantOfferShowBindings;
use DomainException;
use PDO;

/** Prepared detail entry: maintenance, then one fresh authorized snapshot and its action bindings. */
final class TenantOfferShowActionContext
{
    public function __construct(private readonly PDO $pdo) {}

    public function data(int $actor, int $tenant, int $offer, array $workspace, array &$session, string $draftToken = ''): array
    {
        if ($actor < 1 || $tenant < 1 || $offer < 1
            || ($workspace['actor'] ?? null) !== $actor
            || ($workspace['tenant'] ?? null) !== $tenant
            || !is_string($workspace['workspace'] ?? null) || $workspace['workspace'] === '') {
            throw new DomainException('Angebotsansicht gehört nicht zum gewählten Arbeitsbereich.');
        }
        // Keep the existing structure/intro order, then read everything after possible writes.
        $maintenance = (new TenantOfferShowMaintenance($this->pdo))->run($actor, $tenant, $offer);
        $overview = (new TenantOfferShowOverview($this->pdo))->data($actor, $tenant, $offer);
        $bindings = TenantOfferShowBindings::fromOverview($overview, $workspace, $session, $draftToken);
        return $overview + $bindings + [
            'automaticIntroTemplateApplied'=>(int)($maintenance['automaticIntroTemplateApplied'] ?? 0),
            'automaticIntroTemplateTitle'=>(string)($maintenance['automaticIntroTemplateTitle'] ?? ''),
            'sectionErrors'=>array_merge(
                (array)($maintenance['errors'] ?? []),
                ...array_map(static fn(string $key): array => (array)($overview[$key] ?? []),
                    ['positionErrors','blockErrors','catalogErrors','validationErrors','relationErrors','commentErrors'])
            ),
        ];
    }
}
