<?php
declare(strict_types=1);

namespace App\Services {
    // Real cURL handles, but deterministic responses without network access.
    function curl_init(string $url): \CurlHandle {
        if (!empty($GLOBALS['mapTest'])) { throw new \RuntimeException('Unexpected tile request'); }
        $handle = \curl_init($url);
        $GLOBALS['handleReference'] = \WeakReference::create($handle);
        return $handle;
    }
    function curl_setopt_array(\CurlHandle $handle, array $options): bool {
        $GLOBALS['requestOptions'] = $options;
        return true;
    }
    function curl_exec(\CurlHandle $handle): bool {
        if (!$GLOBALS['transportSuccess']) { return false; }
        $body = $GLOBALS['responseBody'];
        return ($GLOBALS['requestOptions'][CURLOPT_WRITEFUNCTION])($handle, $body) === strlen($body);
    }
    function curl_getinfo(\CurlHandle $handle, int $option): int { return $GLOBALS['responseStatus']; }

    // Virtual tile cache: exercise real GD composition without changing storage.
    function is_dir(string $path): bool { return true; }
    function is_file(string $path): bool { return isset($GLOBALS['tileCache'][basename($path)]); }
    function filesize(string $path): int { return strlen($GLOBALS['tileCache'][basename($path)]); }
    function file_get_contents(string $path): string { return $GLOBALS['tileCache'][basename($path)]; }
}

namespace {
    require __DIR__.'/../vendor/autoload.php';

    use App\Services\{AiRequestLogContext, ContactSignatureAiService, IntermodalMapService, MailOfferAiService, OfferLoadingImportAiService};

    function resourceCheck(bool $condition, string $message): void {
        if (!$condition) { throw new RuntimeException($message); }
    }

    resourceCheck(extension_loaded('curl') && extension_loaded('gd'), 'Runtime test requires cURL and GD');
    set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
        throw new ErrorException($message, 0, $severity, $file, $line);
    }, E_DEPRECATED | E_USER_DEPRECATED);

    try {
        foreach ([MailOfferAiService::class, ContactSignatureAiService::class, OfferLoadingImportAiService::class] as $class) {
            $request = new ReflectionMethod($class, 'request');
            foreach ([
                [200, '{"status":"completed"}', true, null],
                [429, '{}', true, 429],
                [401, '{}', true, 502],
                [503, '{}', true, 502],
                [0, '', false, 502],
                [200, 'invalid-json', true, 502],
            ] as [$status, $body, $success, $expectedError]) {
                $GLOBALS['responseStatus'] = $status;
                $GLOBALS['responseBody'] = $body;
                $GLOBALS['transportSuccess'] = $success;
                $attempt = new AiRequestLogContext();
                $error = null;
                try {
                    $result = $request->invoke(new $class(), ['input'=>'synthetic'], 'synthetic-key', $attempt);
                    resourceCheck($result === ['status'=>'completed'], $class.': response changed');
                } catch (RuntimeException $exception) {
                    $error = $exception->getCode();
                }
                resourceCheck($error === $expectedError, $class.': error status changed');
                resourceCheck($attempt->httpStatus === $status, $class.': HTTP status lost');
                resourceCheck($GLOBALS['handleReference']->get() === null, $class.': handle retained after request');
            }
        }

        $GLOBALS['mapTest'] = true;
        $GLOBALS['tileCache'] = [];
        foreach (['1_0_0.png'=>[210, 40, 30], '1_1_0.png'=>[20, 160, 70]] as $name=>$rgb) {
            $tile = imagecreatetruecolor(256, 256);
            imagefill($tile, 0, 0, imagecolorallocate($tile, ...$rgb));
            ob_start();
            imagepng($tile);
            $GLOBALS['tileCache'][$name] = ob_get_clean();
            unset($tile);
        }
        // Crop across two tiles; dimensions and both source colours must survive.
        $plan = ['w'=>256, 'h'=>128, 'zoom'=>1, 'originX'=>128.0, 'originY'=>0.0];
        $png = IntermodalMapService::pdfRealMapTilesPngBinary($plan);
        resourceCheck(is_string($png) && str_starts_with($png, "\x89PNG\r\n\x1a\n"), 'PNG output missing');
        $map = imagecreatefromstring($png);
        resourceCheck($map !== false && imagesx($map) === 256 && imagesy($map) === 128, 'Map dimensions changed');
        for ($y = 0; $y < 128; $y++) {
            for ($x = 0; $x < 256; $x++) {
                $expected = $x < 128 ? (210 << 16 | 40 << 8 | 30) : (20 << 16 | 160 << 8 | 70);
                resourceCheck(imagecolorat($map, $x, $y) === $expected, 'Tile composition changed');
            }
        }
        unset($map);
        resourceCheck(IntermodalMapService::pdfRealMapTilesPngBinary(array_replace($plan, ['originY'=>-512.0])) === null, 'No-tile fallback changed');
        // Cached but undecodable tiles preserve the existing null fallback.
        $GLOBALS['tileCache'] = array_fill_keys(array_keys($GLOBALS['tileCache']), str_repeat('invalid tile ', 30));
        resourceCheck(IntermodalMapService::pdfRealMapTilesPngBinary($plan) === null, 'Invalid-tile fallback changed');
    } finally {
        restore_error_handler();
    }
    echo "PHP 8.5 resource runtime: AI responses/errors, handle release, GD pixels and fallbacks passed (offline).\n";
}
