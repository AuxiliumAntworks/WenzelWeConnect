<?php

namespace App\Views;

use RuntimeException;

final class ViewRenderer
{
    public function __construct(private readonly ?string $basePath = null)
    {
    }

    public function render(string $view, array $data = []): string
    {
        $path = $this->resolve($view);

        extract($data, EXTR_SKIP);

        ob_start();
        try {
            require $path;
            return (string)ob_get_clean();
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
    }

    private function resolve(string $view): string
    {
        $view = trim(str_replace('\\', '/', $view), '/');
        if ($view === '' || str_contains($view, '..')) {
            throw new RuntimeException('Ungueltiger View-Name.');
        }

        $base = $this->basePath ?? dirname(__DIR__).'/Views';
        $path = $base.'/'.$view;
        if (!str_ends_with($path, '.php')) {
            $path .= '.php';
        }

        if (!is_file($path)) {
            throw new RuntimeException('View nicht gefunden: '.$view);
        }

        return $path;
    }
}
