<?php
declare(strict_types=1);
namespace App\Services;

use App\Pdf\SimplePdf;
use App\Tenancy\TenantCustomerDefaults;
use DomainException;
use PDO;

/** Named PDF strokes. Consumers explicitly opt in; captured documents never read live settings. */
final class PdfLineStyleService
{
    public const NAMES = ['01'=>'Trennlinie 01 – GRÜN', '02'=>'Trennlinie 02 – Baustein'];
    public const SELECTIONS = ['legacy'=>'Bisherige Linien', '01'=>'Trennlinie 01 – GRÜN', '02'=>'Trennlinie 02 – Baustein'];

    public static function fields(): array
    {
        $fields=[];
        foreach (self::NAMES as $id=>$name) {
            $fields['pdf_line_'.$id.'_color']=['table'=>'offer_settings','page'=>'design','type'=>'color','default'=>'#82BC21','label'=>$name.' · Farbe'];
            $fields['pdf_line_'.$id.'_width_mm']=['table'=>'offer_settings','page'=>'design','type'=>'number','min'=>0.05,'max'=>3,'default'=>'0.35','label'=>$name.' · Stärke (mm)'];
        }
        return $fields;
    }

    public static function values(array $raw=[]): array
    {
        $values=[];
        foreach (self::fields() as $key=>$field) {
            $value=$raw[$key]??$field['default'];
            if (!is_string($value) && !is_float($value) && !is_int($value)) throw new DomainException('Ungültige PDF-Linienart.');
            $value=trim((string)$value);
            if ($field['type']==='color') {
                if (!preg_match('/^#[0-9a-fA-F]{6}$/D',$value)) throw new DomainException('Ungültige Linienfarbe.');
                $value=strtoupper($value);
            } else {
                $value=str_replace(',','.',$value);
                if (!is_numeric($value)||!is_finite((float)$value)||(float)$value<$field['min']||(float)$value>$field['max']) throw new DomainException('Linienstärke: 0,05 bis 3 mm erforderlich.');
                $value=number_format((float)$value,2,'.','');
            }
            $values[$key]=$value;
        }
        return $values;
    }

    /** Legacy settings installations retain their existing design permission and superadmin role. */
    public static function saveLegacy(PDO $pdo,int $actor,array $input): void
    {
        $input=array_intersect_key($input,self::fields());
        if (!$input) return; // An older open form must not reset newly configured lines.
        $values=self::values($input);
        if ($pdo->inTransaction()) throw new \LogicException('Line settings require their own atomic write');
        $pdo->beginTransaction();
        try {
            $global=\App\Auth\SysadminAccess::allows($pdo,$actor,true);
            if (!$global) {
                $q=$pdo->prepare("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id LEFT JOIN role_permissions rp ON rp.role_id=r.id LEFT JOIN permissions p ON p.id=rp.permission_id WHERE u.id=? AND u.status='active' AND (p.code='settings.design' OR LOWER(r.code)='superadmin' OR LOWER(r.name)='superadmin') FOR UPDATE");
                $q->execute([$actor]);
                if (!$q->fetchColumn()) throw new DomainException('Keine Berechtigung für Linienarten.');
            }
            foreach ($input as $key=>$unused) {
                $field=self::fields()[$key];
                OfferSettingStore::save($pdo,$key,$values[$key],$field['type']==='number'?'number':'text',$field['label']);
            }
            $q=$pdo->prepare("INSERT INTO audit_logs(user_id,event_type,entity_type,entity_id,new_data,created_at) VALUES(?,'design.pdf_lines.updated','settings','pdf_lines',?,NOW())");
            $q->execute([$actor,json_encode(array_intersect_key($values,$input),JSON_THROW_ON_ERROR)]);
            $pdo->commit();
        } catch (\Throwable $e) {if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public static function read(PDO $pdo,int $tenant,bool $legacy=false): array
    {
        if (TenantPdfFooterTemplateReader::active($pdo)) {
            $q=$pdo->prepare('SELECT b.values_json base_values,p.values_json own_values FROM app_tenants t JOIN tenant_design_parameter_profiles b ON b.scope_id=0 LEFT JOIN tenant_design_parameter_profiles p ON p.scope_id=t.id WHERE t.id=?');
            $q->execute([$tenant]);$row=$q->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new DomainException('PDF-Linienprofil fehlt.');
            $base=json_decode($row['base_values'],true,512,JSON_THROW_ON_ERROR);
            $own=json_decode($row['own_values']??'{}',true,512,JSON_THROW_ON_ERROR);
            if (!is_array($base)||!is_array($own)) throw new DomainException('Ungültiges PDF-Linienprofil.');
            return self::values(array_replace($base,$own));
        }
        if (!$legacy) return self::values();
        $keys=array_keys(self::fields());
        $q=$pdo->prepare('SELECT setting_key,setting_value FROM offer_settings WHERE is_active=1 AND setting_key IN ('.implode(',',array_fill(0,count($keys),'?')).')');
        $q->execute($keys);
        return self::values($q->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    public static function forOffer(PDO $pdo,array $offer): array
    {
        $tenant=(int)($offer['tenant_id']??0);
        if ($tenant<1 && TenantPdfFooterTemplateReader::active($pdo)) $tenant=(new TenantCustomerDefaults($pdo))->currentTenant();
        return self::read($pdo,$tenant,true);
    }

    public static function captured(array $stand): array
    {
        $settings=$stand['pdf_settings']??[];
        if (isset($settings['line_styles']) && (int)($settings['tenant_id']??0)!==(int)($stand['tenant_id']??0)) throw new DomainException('Fremder PDF-Linienstand.');
        return self::values($settings['line_styles']??[]);
    }

    public static function border(array $values,string $id): string
    {
        if (!isset(self::NAMES[$id])) throw new DomainException('Unbekannte Linienart.');
        $values=self::values($values);
        return $values['pdf_line_'.$id.'_width_mm'].'mm solid '.$values['pdf_line_'.$id.'_color'];
    }

    public static function blockHeading(SimplePdf $pdf,string $title,float $size,array $values,string $id,float $left,float $right): void
    {
        $pdf->heading($title,$size);
        if ($id!=='legacy') self::native($pdf,$values,$id,$left,$right,$pdf->getYFromTop()-$size-3);
    }

    public static function native(SimplePdf $pdf,array $values,string $id,float $left,float $right,float $y): void
    {
        if (!isset(self::NAMES[$id])) throw new DomainException('Unbekannte Linienart.');
        $values=self::values($values);
        $pdf->styledLine($left*72/25.4,$y,595.28-$right*72/25.4,$y,(float)$values['pdf_line_'.$id.'_width_mm']*72/25.4,$values['pdf_line_'.$id.'_color']);
    }
}
