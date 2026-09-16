<?php
namespace App\Services;
use Throwable;

final class OfferBlockNameService
{
    public static function slug(string $name): string {
    $map = ['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss','Ä'=>'Ae','Ö'=>'Oe','Ü'=>'Ue'];
    $name = strtr($name, $map);
    $slug = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', $name));
    $slug = trim((string)$slug, '_');
    return $slug !== '' ? $slug : 'baustein';
}

}
