<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use App\Tenancy\TenantDesignParameters;
use DomainException;
use PDO;

/** Only the requested footer text and page margins are connected to operational PDFs. */
final class TenantPdfFooterTemplateReader
{
    public static function active(PDO $pdo): bool
    {
        return TenantDesignParameters::enabled() && DatabaseSchema::cachedTableExists($pdo,'tenant_design_parameter_profiles');
    }

    public static function read(PDO $pdo,int $tenant): ?string
    {
        $values=self::profile($pdo,$tenant);
        return $values===null ? null : self::footerTemplate($values);
    }

    /**
     * Wirksame Designparameter (Grundwert + eigene Werte) des Mandanten in einer Abfrage.
     * Nur die ausdrücklich angebundenen Werte (Fußtext, PDF-Ränder) werden daraus für Angebots-PDFs verwendet.
     */
    public static function profile(PDO $pdo,int $tenant): ?array
    {
        if(!self::active($pdo))return null;
        $query=$pdo->prepare('SELECT b.values_json base_values,p.values_json own_values FROM app_tenants t JOIN tenant_design_parameter_profiles b ON b.scope_id=0 LEFT JOIN tenant_design_parameter_profiles p ON p.scope_id=t.id WHERE t.id=?');
        $query->execute([$tenant]);$row=$query->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('PDF-Fußzeilenprofil fehlt.');
        $base=json_decode($row['base_values'],true,512,JSON_THROW_ON_ERROR);
        $own=json_decode($row['own_values']??'{}',true,512,JSON_THROW_ON_ERROR);
        if(!is_array($base)||!is_array($own))throw new DomainException('Ungültiges PDF-Designprofil.');
        return array_replace($base,$own);
    }

    public static function footerTemplate(array $values): string
    {
        $value=$values['pdf_footer_left_template']??PdfFooterTemplateService::DEFAULT;
        if(!is_string($value))throw new DomainException('Ungültiges PDF-Fußzeilenprofil.');
        return $value;
    }

    /**
     * Eingestellte PDF-Seitenränder des Mandanten (Nutzerentscheidung 10.11.2026: die in den Einstellungen
     * definierten Ränder gelten). Fehlende Werte erhalten den Katalogstandard 15/15/20/20 mm.
     * @return array{left:float,right:float,top:float,bottom:float}
     */
    public static function margins(array $values): array
    {
        $margins=[];
        foreach(['left'=>15.0,'right'=>15.0,'top'=>20.0,'bottom'=>20.0] as $side=>$default){
            $raw=$values['pdf_margin_'.$side.'_mm']??null;
            if($raw===null||$raw===''){$margins[$side]=$default;continue;}
            if(!is_string($raw)&&!is_int($raw)&&!is_float($raw))throw new DomainException('Ungültiger PDF-Seitenrand.');
            $margins[$side]=self::marginValue($raw);
        }
        return $margins;
    }

    /** Katalogbereich 0–100 mm je Seite (TenantDesignParameterCatalog). */
    public static function marginValue(mixed $value): float
    {
        if(!is_numeric($value)||!is_finite((float)$value)||(float)$value<0||(float)$value>100)throw new DomainException('Ungültiger PDF-Seitenrand.');
        return round((float)$value,2);
    }
}
