<?php
declare(strict_types=1);
namespace App\Services;

/** Keep the mail offer's provenance inside the editor document, never after its JSON. */
final class MailOfferNoteService
{
    public static function withTemplate(string $note,array $template): string
    {
        $note=self::normalize($note);
        return self::append($note,'Angebotsvorlage: '.$template['name'].' (#'.(int)$template['id'].')');
    }

    /** Read compatibility for the exact mixed format produced by the original mail importer. */
    public static function normalize(string $note): string
    {
        if(self::document($note)!==null)return $note;
        // Only repair a valid editor object followed by our known provenance line.
        // Arbitrary JSON, corrupt documents and unrelated trailing text stay untouched.
        if(!preg_match('/\A\s*(\{.*\})(?:\s|&#x20;|&#32;|&nbsp;)+(Angebotsvorlage: [^\r\n]+)\s*\z/su',$note,$parts))return $note;
        if(self::document($parts[1])===null)return $note;
        return self::append($parts[1],trim($parts[2]));
    }

    private static function append(string $note,string $text): string
    {
        $document=self::document($note);
        if($document===null)return trim($note).(trim($note)!==''?"\n\n":'').$text;
        $document['blocks'][]=['type'=>'paragraph','data'=>['text'=>htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')]];
        return json_encode($document,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    }

    private static function document(string $value): ?array
    {
        $document=json_decode($value,true);
        if(!is_array($document)||!isset($document['blocks'])||!is_array($document['blocks'])||!array_is_list($document['blocks']))return null;
        foreach($document['blocks'] as $block)if(!is_array($block)||!is_string($block['type']??null)||!is_array($block['data']??null))return null;
        return $document;
    }
}
