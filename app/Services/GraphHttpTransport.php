<?php
declare(strict_types=1);

namespace App\Services;

interface GraphHttpTransport
{
    /** @return array{body:string,status:int,content_type:string,headers?:array<string,string>} */
    public function request(string $method, string $url, array $headers, ?string $body, int $timeout, int $connectTimeout = 8): array;

    /** @return array<array-key,array{ok:bool,response?:array,error?:string}> */
    public function multiGet(array $urls, array $headers): array;
}
