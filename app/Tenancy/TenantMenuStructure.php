<?php
declare(strict_types=1);
namespace App\Tenancy;
use InvalidArgumentException;

/** Preferences transform only existing, already permission-filtered menu entries. */
final class TenantMenuStructure
{
    public static function entries(array $groups): array
    {
        $result=[];
        foreach($groups as $group=>$data) foreach($data['sections'] as $section=>$items) foreach($items as $item) {
            $id=hash('sha256',$group.'|'.$item[0]);
            $result[$id]=['group'=>$group,'section'=>$section,'href'=>$item[0],'label'=>$item[1],'icon'=>$item[2]];
        }
        return $result;
    }
    public static function validate(array $values, array $groups): array
    {
        $catalog=self::entries($groups);$result=[];
        if(count($values)>500 || array_diff_key($values,$catalog))throw new InvalidArgumentException('Unbekannter Menüpunkt.');
        foreach($values as $id=>$value) {
            if(!is_array($value)||array_diff(array_keys($value),['label','section','order','hidden']))throw new InvalidArgumentException('Ungültige Menüstruktur.');
            foreach(['label','section'] as $key) {
                if(!is_string($value[$key]??null)||!mb_check_encoding($value[$key],'UTF-8')||mb_strlen($value[$key])>100||preg_match('/[\x00-\x1f\x7f]/u',$value[$key]))throw new InvalidArgumentException('Ungültige Menübezeichnung.');
                $value[$key]=trim($value[$key]);
            }
            if($catalog[$id]['group']==='main' && $value['section']!=='')throw new InvalidArgumentException('Direkteinstiege haben keine Untergruppen.');
            if($value['label']==='')throw new InvalidArgumentException('Menübezeichnung fehlt.');
            $order=filter_var($value['order']??null,FILTER_VALIDATE_INT);
            if($order===false||$order<0||$order>9999)throw new InvalidArgumentException('Ungültige Menüreihenfolge.');
            if(!in_array($value['hidden']??'0',['0','1',0,1],true))throw new InvalidArgumentException('Ungültige Menüsichtbarkeit.');
            $result[$id]=['label'=>$value['label'],'section'=>$value['section'],'order'=>$order,'hidden'=>(int)($value['hidden']??0)];
        }
        ksort($result);return $result;
    }
    public static function apply(array $groups,array $values): array
    {
        foreach($groups as $group=>&$data) {
            $items=[];$index=0;
            foreach($data['sections'] as $section=>$rows) foreach($rows as $row) {
                $id=hash('sha256',$group.'|'.$row[0]);$value=$values[$id]??[];
                if(!empty($value['hidden']))continue;
                $row[1]=$value['label']??$row[1];
                $items[]=['section'=>$value['section']??$section,'row'=>$row,'order'=>$value['order']??$index,'index'=>$index++];
            }
            usort($items,static fn($a,$b)=>[$a['order'],$a['index']]<=>[$b['order'],$b['index']]);
            $data['sections']=[];
            foreach($items as $item)$data['sections'][$item['section']][]=$item['row'];
            if(!$data['sections'])$data['sections']=[''=>[]];
        }
        unset($data);return $groups;
    }
}
