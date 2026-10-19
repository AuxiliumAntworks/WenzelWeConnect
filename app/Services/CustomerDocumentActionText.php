<?php
declare(strict_types=1);
namespace App\Services;

use RuntimeException;

/** Opt-in text adapter for the existing document forms. No database or transport access. */
final class CustomerDocumentActionText
{
    public const FORMAT = 'editorjs-text-v1';
    public const LITERAL_FORMAT = 'editorjs-literal-text-v1';
    private const EXCLUDED = ['{document.place}','{document.page_break}','{page.break}','{user.name}','{user.signature}','{user.signatur}'];

    public static function catalog(): array
    {
        return array_values(array_filter(EditorVariableCatalogService::items('document'),
            static fn(array $item): bool => !in_array($item['token'],self::EXCLUDED,true)));
    }

    /** Older open forms retain their exact text, including literal JSON and variables. */
    public static function input(array $input,array $document): array
    {
        if (!in_array($input['document_text_format']??null,[self::FORMAT,self::LITERAL_FORMAT],true)) return $input;
        $map=CustomerDocumentService::templateVariables($document);
        $allowed=[];
        foreach(self::catalog() as $item) {
            $token=$item['token'];
            if(array_key_exists($token,$map)) {
                $allowed[$token]=$map[$token];
                $allowed['{'.$token.'}']=$map[$token];
            }
        }
        foreach(['comment','mail_message'] as $field) {
            if(!array_key_exists($field,$input)) continue;
            if(!is_string($input[$field])) throw new RuntimeException('Ungültiger Dokumenttext.');
            $value=$input[$field];$data=json_decode($value,true);
            if(is_array($data)&&array_key_exists('blocks',$data)) {
                if(!is_array($data['blocks'])) throw new RuntimeException('Ungültiger Dokumenttext.');
                $parts=[];
                foreach($data['blocks'] as $block) {
                    if(!is_array($block)||!is_array($block['data']??null)) throw new RuntimeException('Ungültiger Dokumenttext.');
                    $body=$block['data'];
                    if(in_array($block['type']??null,['paragraph','header'],true)&&is_string($body['text']??null)) {
                        $parts[]=($input['document_text_format']===self::LITERAL_FORMAT)?self::literalText($body['text']):editorjs_multiline_plain_text($body['text']);
                    } elseif(($block['type']??null)==='list'&&is_array($body['items']??null)) {
                        $parts[]=implode("\n",self::listLines($body['items'],(string)($body['style']??'unordered'),(int)($body['meta']['start']??1)));
                    } else {
                        throw new RuntimeException('Dieser Textblock kann nicht als Dokumenttext übernommen werden.');
                    }
                }
                $value=implode("\n\n",$input['document_text_format']===self::LITERAL_FORMAT?$parts:array_filter($parts,static fn(string $part):bool=>$part!==''));
            }
            // Replace once, after decoding formatting: customer values remain literal text.
            $input[$field]=($input['document_text_format']===self::LITERAL_FORMAT)?$value:strtr($value,$allowed);
        }
        if(in_array($input['document_action']??'', ['release_and_send','send_contact'],true)
            && array_key_exists('mail_message',$input) && trim($input['mail_message'])==='') {
            throw new RuntimeException('Bitte eine Nachricht eingeben.');
        }
        return $input;
    }

    private static function literalText(string $text): string
    {
        $text=preg_replace('~<\s*br\s*/?\s*>~iu',"\n",$text)??$text;
        $text=preg_replace('~</\s*(?:p|div|li|h[1-6]|tr)\s*>~iu',"\n",$text)??$text;
        // Decode after removing editor markup: escaped literal tags remain text.
        return html_entity_decode(strip_tags($text),ENT_QUOTES|ENT_HTML5,'UTF-8');
    }

    private static function listLines(array $items,string $style,int $start=1,int $depth=0): array
    {
        if($depth>30) throw new RuntimeException('Die Textliste ist zu tief verschachtelt.');
        $lines=[];$number=max(1,$start);
        foreach($items as $item) {
            if(is_string($item)) {$content=$item;$children=[];$checked=false;}
            elseif(is_array($item)&&is_string($item['content']??null)&&is_array($item['items']??[])) {
                $content=$item['content'];$children=$item['items']??[];$checked=!empty($item['meta']['checked']);
            } else throw new RuntimeException('Ungültige Textliste.');
            $prefix=match($style){'ordered'=>(string)$number++.'. ','checklist'=>$checked?'☑ ':'☐ ',default=>'• '};
            $lines[]=str_repeat('  ',$depth).$prefix.editorjs_multiline_plain_text($content);
            if($children) $lines=array_merge($lines,self::listLines($children,$style,1,$depth+1));
        }
        return $lines;
    }
}
