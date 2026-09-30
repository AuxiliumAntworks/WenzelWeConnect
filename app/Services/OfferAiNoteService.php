<?php
declare(strict_types=1);
namespace App\Services;

use PDO;

/** Dedicated plaintext field; never infer or erase the contents of an internal note. */
final class OfferAiNoteService
{
    public const MAX_LENGTH=100000;

    public static function fromPost(PDO $pdo,array $post): ?string
    {
        if(!array_key_exists('ai_assistant_note',$post))return null;
        $value=$post['ai_assistant_note'];
        if(!is_string($value)||!mb_check_encoding($value,'UTF-8')||str_contains($value,"\0")||mb_strlen($value)>self::MAX_LENGTH)throw new OfferFormValidationException('ai_note_invalid');
        if(!\App\Core\DatabaseSchema::hasColumn($pdo,'offers','ai_assistant_note'))throw new OfferFormValidationException('ai_note_schema');
        return trim($value);
    }

    public static function legacyCopy(string $internalNote): string
    {
        $text=trim(\editorjs_plain_text(MailOfferNoteService::normalize($internalNote)));
        return str_starts_with($text,'KI-Auswertung der Kundenanfrage') && str_contains($text,'Ursprungsmail') ? $text : '';
    }
}
