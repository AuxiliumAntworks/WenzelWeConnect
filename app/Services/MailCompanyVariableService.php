<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use App\Tenancy\TenantCompanyContacts;
use PDO;

/** Company metadata comes from the message owner, never the browser workspace. */
final class MailCompanyVariableService
{
    public const LABELS = [
        'company.name'=>'Firmenname', 'company.address'=>'Firmenadresse',
        'company.street'=>'Straße', 'company.zip'=>'Postleitzahl', 'company.city'=>'Ort',
        'company.country'=>'Land', 'company.phone'=>'Telefon', 'company.email'=>'E-Mail-Adresse',
        'company.website'=>'Website (Anzeigetext)', 'company.url'=>'Website (URL)',
        'company.uid'=>'UID-Nummer', 'company.register'=>'Firmenbuchnummer',
        'company.court'=>'Firmenbuchgericht', 'company.legal_notes'=>'Rechtliche Hinweise',
        'company.certifications'=>'Zertifizierungen',
    ];

    public static function catalog(): array
    {
        $items=[];
        foreach(self::LABELS as $key=>$label) $items[]=[
            'token'=>'{'.$key.'}', 'label'=>$label, 'group'=>'Mandant – Unternehmen',
            'description'=>$label.' aus den Firmendaten des Mandanten der Nachricht.',
        ];
        return $items;
    }

    public static function values(?PDO $pdo, array $record = [], ?int $tenant = null): array
    {
        $central=[];
        if ($pdo) {
            $tenant ??= $record ? TenantMailTemplateStore::relatedTenant($pdo,$record) : TenantMailTemplateStore::tenant($pdo);
            $legacy=TenantMailTemplateStore::legacyTenantId($pdo);
            $tenant = $tenant ?: $legacy;
            $contacts=new TenantCompanyContacts($pdo);
            if ($contacts->ready()) {
                if ($tenant<=0) throw new \DomainException('Mandantenbezug der Unternehmensvariablen fehlt.');
                $central=$contacts->load($tenant)['central'];
            } elseif ($tenant>0 && $tenant!==$legacy) {
                // Never fill another tenant's missing profile with legacy Wenzel data.
                if (DatabaseSchema::tableExists($pdo,'app_tenants')) {
                    $s=$pdo->prepare('SELECT name FROM app_tenants WHERE id=?');$s->execute([$tenant]);
                    $name=$s->fetchColumn();
                    if ($name===false) throw new \DomainException('Mandant der Unternehmensvariablen nicht gefunden.');
                    $central=['company_name'=>(string)$name];
                }
            } else {
                $central=OfferContactDataService::companyData()['central'];
            }
        }
        return self::fromCentral($central);
    }

    public static function fromCentral(array $central): array
    {
        $value=static fn(string $key): string => (string)($central[$key]??'');
        $country=CountryDisplayService::name($value('country'));
        $map=[
            '{company}'=>$value('company_name'), '{company.name}'=>$value('company_name'),
            // Mandantenname = Firmenname der Mandantenzentrale des Nachrichtenmandanten (25.11.2026).
            '{mandant.name}'=>$value('company_name'), '{mandant_name}'=>$value('company_name'),
            '{company.address}'=>implode(' | ',array_filter([$value('street'),trim($value('zip').' '.$value('city')),$country])),
            '{company.street}'=>$value('street'), '{company.zip}'=>$value('zip'),
            '{company.city}'=>$value('city'), '{company.country}'=>$country,
            '{company.phone}'=>$value('phone'), '{company.email}'=>$value('email'),
            '{company.website}'=>(string)preg_replace('~^https?://~i','',$value('website')),
            '{company.url}'=>$value('website'), '{company.uid}'=>$value('uid'),
            '{company.register}'=>$value('company_register'), '{company.court}'=>$value('court'),
            '{company.legal_notes}'=>$value('legal_notes'), '{company.certifications}'=>$value('certifications'),
        ];
        return OfferTextVariableService::withBraceAliases($map);
    }
}
