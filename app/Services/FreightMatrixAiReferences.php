<?php
declare(strict_types=1);
namespace App\Services;
use RuntimeException;

/** Assign immutable source cells by ID, without asking the model to copy their text again. */
final class FreightMatrixAiReferences
{
    public function __construct(private readonly FreightMatrixAiGrid $grid) {}

    public function source(): array
    {
        return array_map(static fn(array $cell):array=>['id'=>'R'.$cell['r'].'C'.$cell['c'],'t'=>$cell['t']],$this->grid->grid);
    }

    public function schema(): array
    {
        $schema=FreightMatrixAiSchema::definition();
        $schema['$defs']['cell']=['type'=>'string'];
        // Bound enum size for the provider contract; all sizes are also verified against the grid locally.
        $ids=array_column($this->source(),'id');
        if($ids && count($ids)<=400)$schema['properties']['zones']['items']['properties']['geo_cells']['items']=['type'=>'string','enum'=>$ids];
        return $schema;
    }

    public function resolve(array $mapping): array
    {
        FreightMatrixAiSchema::check($mapping,$this->schema());
        $resolved=$this->expand($mapping,FreightMatrixAiSchema::definition());
        foreach($resolved['zones'] as $zone)foreach($zone['geo_cells'] as $cell){
            if(trim($cell['t'])==='')throw new RuntimeException('Eine leere Quellzelle kann keine Geografiezuordnung sein.',422);
        }
        return $resolved;
    }

    private function expand(mixed $value,array $schema): mixed
    {
        if($value===null)return null;
        if(isset($schema['$ref'])||isset($schema['anyOf'])){
            if(!is_string($value)||!preg_match('/^R([1-9]\d*)C([1-9]\d*)$/D',$value,$match))throw new RuntimeException('Die KI hat eine ungültige Zellreferenz geliefert.',422);
            $r=(int)$match[1];$c=(int)$match[2];
            if($r>$this->grid->rowCount||$c>$this->grid->columnCount)throw new RuntimeException('Die Zellreferenz liegt außerhalb der Quelle.',422);
            return ['r'=>$r,'c'=>$c,'t'=>$this->grid->cells[$r][$c]??''];
        }
        if(($schema['type']??null)==='object'){
            foreach($value as $key=>$item)$value[$key]=$this->expand($item,$schema['properties'][$key]);
        }elseif(($schema['type']??null)==='array'){
            foreach($value as $key=>$item)$value[$key]=$this->expand($item,$schema['items']);
        }
        return $value;
    }
}
