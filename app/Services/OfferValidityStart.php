<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\DatabaseSchema;
use PDO;
final class OfferValidityStart
{
    public static function fromPost(PDO $pdo,array $post,array $offer): array
    {
        if(!array_key_exists('valid_from',$post))return [];
        if(!DatabaseSchema::hasColumn($pdo,'offers','valid_from'))throw new OfferFormValidationException('valid_from_schema');
        $value=$post['valid_from'];
        if(!is_string($value))throw new OfferFormValidationException('valid_from_invalid');
        $value=trim($value);
        if($value!=='') {
            $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$value);
            if(!$date||$date->format('Y-m-d')!==$value||(int)substr($value,0,4)<1000)throw new OfferFormValidationException('valid_from_invalid');
        }
        if(array_key_exists('valid_from_previous',$post)&&(!is_string($post['valid_from_previous'])||$post['valid_from_previous']!==(string)($offer['valid_from']??'')))throw new OfferFormValidationException('valid_from_conflict');
        return ['valid_from'=>$value===''?null:$value];
    }
}
