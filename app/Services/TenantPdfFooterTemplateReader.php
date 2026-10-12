<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use App\Tenancy\TenantDesignParameters;
use DomainException;
use PDO;

/** Only the requested footer text is connected to operational PDFs. */
final class TenantPdfFooterTemplateReader
{
    public static function active(PDO $pdo): bool
    {
        return TenantDesignParameters::enabled() && DatabaseSchema::cachedTableExists($pdo,'tenant_design_parameter_profiles');
    }

    public static function read(PDO $pdo,int $tenant): ?string
    {
        if(!self::active($pdo))return null;
        $query=$pdo->prepare('SELECT b.values_json base_values,p.values_json own_values FROM app_tenants t JOIN tenant_design_parameter_profiles b ON b.scope_id=0 LEFT JOIN tenant_design_parameter_profiles p ON p.scope_id=t.id WHERE t.id=?');
        $query->execute([$tenant]);$row=$query->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('PDF-Fußzeilenprofil fehlt.');
        $base=json_decode($row['base_values'],true,512,JSON_THROW_ON_ERROR);
        $own=json_decode($row['own_values']??'{}',true,512,JSON_THROW_ON_ERROR);
        $value=array_replace($base,$own)['pdf_footer_left_template']??PdfFooterTemplateService::DEFAULT;
        if(!is_string($value))throw new DomainException('Ungültiges PDF-Fußzeilenprofil.');
        return $value;
    }
}
