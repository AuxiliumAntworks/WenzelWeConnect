<?php
declare(strict_types=1);
namespace App\Services;

use RuntimeException;

/** Processing region of the shared OpenAI access. Unknown values fail closed, never fall back to another region. */
final class OpenAiEndpoint
{
    public const DEFAULT_REGION = 'global';
    private const BASE_URLS = ['global'=>'https://api.openai.com', 'eu'=>'https://eu.api.openai.com'];

    public static function regions(): array
    {
        return ['global'=>'Global (api.openai.com)', 'eu'=>'Europäische Union (eu.api.openai.com)'];
    }

    public static function validRegion(mixed $region): string
    {
        if (!is_string($region) || !isset(self::BASE_URLS[$region])) {
            throw new RuntimeException('Ungültige OpenAI-Verarbeitungsregion.');
        }
        return $region;
    }

    public static function responsesUrl(mixed $region): string
    {
        return self::BASE_URLS[self::validRegion($region)].'/v1/responses';
    }
}
