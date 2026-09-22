<?php

namespace App\Http\Controller;

use App\Views\ViewRenderer;

abstract class AbstractController
{
    public function __construct(private readonly ?ViewRenderer $views = null)
    {
    }

    protected function render(string $view, array $data = []): string
    {
        return $this->viewRenderer()->render($view, $data);
    }

    protected function redirect(string $url, int $status = 302): never
    {
        if ($status < 300 || $status > 399) {
            $status = 302;
        }

        header('Location: '.\App\Http\SystemUrl::canonical($url), true, $status);
        exit;
    }

    private function viewRenderer(): ViewRenderer
    {
        return $this->views ?? new ViewRenderer();
    }
}
