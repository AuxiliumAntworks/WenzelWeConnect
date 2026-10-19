<?php
declare(strict_types=1);
namespace App\Views;
use App\Services\CustomerDocumentActionText;

/** Escape at the view boundary; preserve only the submitted action's own controls. */
final class CustomerDocumentRecoveryInput
{
    public function __construct(private readonly array $input=[]) {}
    public function active(string $action): bool {return ($this->input['document_action']??null)===$action;}
    public function value(string $action,string $name,string $default=''): string
    {return $this->active($action)&&is_string($this->input[$name]??null)?$this->input[$name]:$default;}
    public function ids(string $action,string $name): array
    {return $this->active($action)&&is_array($this->input[$name]??null)?array_values(array_filter(array_map(static fn($id)=>is_scalar($id)?(int)$id:0,$this->input[$name]),static fn($id)=>$id>0)):[];}
    public function people(array $users,string $action,string $name): array
    {
        $known=array_map('intval',array_column($users,'id'));
        foreach(array_diff($this->ids($action,$name),$known) as $id)$users[]=['id'=>$id,'name'=>'Benutzer #'.$id.' – nicht mehr zulässig','email'=>''];
        return $users;
    }
    public function format(string $action): string
    {
        if (!$this->active($action)) return CustomerDocumentActionText::FORMAT;
        return ($this->input['document_text_format']??null)===CustomerDocumentActionText::FORMAT?CustomerDocumentActionText::FORMAT:CustomerDocumentActionText::LITERAL_FORMAT;
    }
    public function editor(string $action,string $name,string $default=''): string
    {
        $value=$this->value($action,$name,$default);
        if (!$this->active($action)) return $value;
        if (in_array($this->input['document_text_format']??null,[CustomerDocumentActionText::FORMAT,CustomerDocumentActionText::LITERAL_FORMAT],true)) {
            $decoded=json_decode($value,true);if(is_array($decoded)&&is_array($decoded['blocks']??null))return $value;
        }
        $text=htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $text=str_replace(["\r\n","\r","\n"],'<br>',$text);
        return json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>$text]]]],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    }
}
