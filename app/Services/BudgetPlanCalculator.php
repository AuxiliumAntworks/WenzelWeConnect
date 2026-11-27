<?php
declare(strict_types=1);
namespace App\Services;

use DomainException;

/**
 * Pure calculation and input handling for one budget plan (no database access).
 * Revenues and expenses are entered positive (user decision 18.11.2026); DB 1 = revenues − expenses (results show
 * expenses negative and red, user decision 25.11.2026),
 * Marge = DB 1 / revenues (weighted for the year, not an average of monthly percentages).
 */
final class BudgetPlanCalculator
{
    public const MAX_ABS = 9999999999999.99;

    /** Empty line set: every line key with twelve empty months. */
    public static function emptyLines(): array
    {
        $lines=[];
        foreach (BudgetPositionCatalog::lineKeys() as $key) $lines[$key]=['label'=>'','months'=>array_fill(1,12,null)];
        return $lines;
    }

    /**
     * Parses a German or plain number. Returns null for an empty value.
     * Accepted: "1.234,56", "-1234,5", "1234.56", "12.000", "€ 1 200". Throws for anything else.
     */
    public static function parseAmount(mixed $raw): ?float
    {
        if ($raw===null) return null;
        if (!is_string($raw) && !is_int($raw) && !is_float($raw)) throw new DomainException('Ungültiger Betrag.');
        $value=trim(str_replace(["\u{00A0}","\u{202F}",' ',"'",'€'],'',(string)$raw));
        if ($value==='') return null;
        $value=str_replace(['−','–'],'-',$value);
        if (str_contains($value,',')) {
            if (!preg_match('/^-?(\d{1,3}(\.\d{3})+|\d+)(,\d{1,2})?$/D',$value)) throw new DomainException('Bitte einen Betrag wie 1.234,56 eingeben.');
            $value=str_replace(['.',','],['','.'],$value);
        } elseif (preg_match('/^-?\d{1,3}(\.\d{3})+$/D',$value)) {
            $value=str_replace('.','',$value);
        } elseif (!preg_match('/^-?\d+(\.\d{1,2})?$/D',$value)) {
            throw new DomainException('Bitte einen Betrag wie 1.234,56 eingeben.');
        }
        $number=round((float)$value,2);
        if (abs($number)>self::MAX_ABS) throw new DomainException('Der Betrag ist zu groß.');
        return $number==0.0?0.0:$number;
    }

    /**
     * Reads posted lines ("lines[code:slot][m][1..12]", "[label]") into the line structure.
     * @return array{0:array,1:array<string,string>} lines and field errors keyed "code:slot:m" / "code:slot:label"
     */
    public static function fromPost(mixed $posted): array
    {
        $posted=is_array($posted)?$posted:[];
        $lines=self::emptyLines();$errors=[];
        foreach ($lines as $key=>$line) {
            $input=is_array($posted[$key]??null)?$posted[$key]:[];
            $months=is_array($input['m']??null)?$input['m']:[];
            [$code,$slot]=explode(':',$key);
            if (BudgetPositionCatalog::isRevenue($code) && (int)$slot>0) {
                $label=self::text($input['label']??'',190);
                if ($label===null) { $errors[$key.':label']='Bitte höchstens 190 Zeichen eingeben.'; $label=''; }
                $lines[$key]['label']=$label;
            }
            for ($m=1;$m<=12;$m++) {
                try { $lines[$key]['months'][$m]=self::parseAmount($months[$m]??($months[(string)$m]??null)); }
                catch (DomainException $e) { $errors[$key.':'.$m]=$e->getMessage(); $lines[$key]['raw'][$m]=is_scalar($months[$m]??null)?(string)$months[$m]:''; }
            }
        }
        return [$lines,$errors];
    }

    /** Missing monthly values that block the final closing (user decision: all four expense rows × 12 months, 0 allowed). */
    public static function missingForClose(array $lines): array
    {
        $missing=[];
        foreach (array_keys(BudgetPositionCatalog::COSTS) as $code) {
            for ($m=1;$m<=12;$m++) if (($lines[$code.':0']['months'][$m]??null)===null) $missing[$code.':0:'.$m]='Bitte einen Wert eingeben (0 ist erlaubt).';
        }
        return $missing;
    }

    /**
     * @return array{regions:array<string,array>,revenue:array,costs:array<string,array>,cost_total:array,db1:array,margin:array}
     * Each series: [1..12 => float, 'year' => float]; margin: [1..12 => ?float, 'year' => ?float] in percent.
     */
    public static function totals(array $lines): array
    {
        $zero=static fn(): array=>array_fill(1,12,0.0)+['year'=>0.0];
        $add=static function(array &$target,array $months): void { for($m=1;$m<=12;$m++){ $v=(float)($months[$m]??0); $target[$m]+=$v; $target['year']+=$v; } };
        $regions=[];$revenue=$zero();
        foreach (array_keys(BudgetPositionCatalog::REVENUES) as $code) {
            $regions[$code]=$zero();
            for ($slot=0;$slot<=BudgetPositionCatalog::CUSTOMER_SLOTS;$slot++) $add($regions[$code],$lines[$code.':'.$slot]['months']??[]);
            $add($revenue,$regions[$code]);
        }
        $costs=[];$costTotal=$zero();
        foreach (array_keys(BudgetPositionCatalog::COSTS) as $code) {
            $costs[$code]=$zero();$add($costs[$code],$lines[$code.':0']['months']??[]);$add($costTotal,$costs[$code]);
        }
        // Aufwendungen werden als positive Zahl erfasst und abgezogen (Nutzerentscheidung 18.11.2026).
        $db1=$zero();for($m=1;$m<=12;$m++) $db1[$m]=$revenue[$m]-$costTotal[$m];$db1['year']=$revenue['year']-$costTotal['year'];
        $margin=[];
        foreach (array_merge(range(1,12),['year']) as $k) $margin[$k]=abs($revenue[$k])<0.005?null:round($db1[$k]/$revenue[$k]*100,1);
        foreach ([&$regions,&$costs] as &$group) foreach ($group as &$series) $series=self::rounded($series);
        unset($group,$series);
        return ['regions'=>$regions,'revenue'=>self::rounded($revenue),'costs'=>$costs,'cost_total'=>self::rounded($costTotal),'db1'=>self::rounded($db1),'margin'=>$margin];
    }

    /** Sum of several totals() results (overall view over departments). */
    public static function sum(array $totalsList): array
    {
        $sumSeries=static function(array $list): array { $r=array_fill(1,12,0.0)+['year'=>0.0]; foreach($list as $s) foreach($r as $k=>$_) $r[$k]+=(float)($s[$k]??0); return self::rounded($r); };
        $regions=[];foreach (array_keys(BudgetPositionCatalog::REVENUES) as $code) $regions[$code]=$sumSeries(array_map(static fn($t)=>$t['regions'][$code],$totalsList));
        $costs=[];foreach (array_keys(BudgetPositionCatalog::COSTS) as $code) $costs[$code]=$sumSeries(array_map(static fn($t)=>$t['costs'][$code],$totalsList));
        $revenue=$sumSeries(array_column($totalsList,'revenue'));$db1=$sumSeries(array_column($totalsList,'db1'));
        $margin=[];foreach (array_merge(range(1,12),['year']) as $k) $margin[$k]=abs($revenue[$k])<0.005?null:round($db1[$k]/$revenue[$k]*100,1);
        return ['regions'=>$regions,'revenue'=>$revenue,'costs'=>$costs,'cost_total'=>$sumSeries(array_column($totalsList,'cost_total')),'db1'=>$db1,'margin'=>$margin];
    }

    public const NOTE_MAX = 20000;

    /** @return array<string,string> one (empty) note per area */
    public static function emptyNotes(): array
    {
        return array_fill_keys(array_keys(BudgetPositionCatalog::NOTE_AREAS),'');
    }

    /**
     * Reads posted area notes ("notes[area]", Editor.js JSON or plain text). Notes without visible
     * content are stored as empty. Rendering always goes through editorjs_html() (sanitised).
     * @return array{0:array<string,string>,1:array<string,string>} notes and field errors keyed "note:area"
     */
    public static function notesFromPost(mixed $posted): array
    {
        $posted=is_array($posted)?$posted:[];
        $notes=self::emptyNotes();$errors=[];
        foreach ($notes as $area=>$unused) {
            $value=$posted[$area]??'';
            $value=is_string($value)?trim($value):'';
            if ($value!=='' && !mb_check_encoding($value,'UTF-8')) $value='';
            if ($value!=='' && !editorjs_has_visible_content($value)) $value='';
            if (mb_strlen($value)>self::NOTE_MAX) { $errors['note:'.$area]='Die Notiz ist zu lang. Bitte kürzen.'; }
            $notes[$area]=$value;
        }
        return [$notes,$errors];
    }

    /** Canonical form used for change detection and the revision check. */
    public static function fingerprint(array $lines): string
    {
        $data=[];
        foreach ($lines as $key=>$line) $data[$key]=[(string)($line['label']??''),array_map(static fn($v)=>$v===null?null:number_format((float)$v,2,'.',''),array_values($line['months']))];
        return hash('sha256',json_encode($data,JSON_THROW_ON_ERROR));
    }

    public static function formatAmount(?float $value): string
    {
        if ($value===null) return '';
        $decimals=abs($value-round($value))<0.005?0:2;
        return number_format($value,$decimals,',','.');
    }

    private static function rounded(array $series): array { foreach ($series as $k=>$v) $series[$k]=round((float)$v,2); return $series; }

    private static function text(mixed $value,int $max): ?string
    {
        if (!is_scalar($value)) return '';
        $text=trim(preg_replace('/\s+/u',' ',(string)$value)??'');
        return mb_strlen($text)>$max?null:$text;
    }
}
