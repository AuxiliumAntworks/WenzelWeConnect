<?php

namespace App\Http;

use App\Core\PageRuntime;
use RuntimeException;

final class Router
{
    /** @var array<string,array<string,callable|array{0:class-string,1:string}>> */
    private array $routes = [];

    public function get(string $path, callable|array $handler): self
    {
        return $this->add('GET', $path, $handler);
    }

    public function post(string $path, callable|array $handler): self
    {
        return $this->add('POST', $path, $handler);
    }

    public function add(string $method, string $path, callable|array $handler): self
    {
        $method = strtoupper($method);
        $this->routes[$method][$this->normalizePath($path)] = $handler;
        return $this;
    }

    public function dispatch(string $method, string $path): bool
    {
        $method = strtoupper($method);
        $path = $this->normalizePath($path);
        $handler = $this->routes[$method][$path] ?? null;

        if ($handler === null && $method === 'HEAD') {
            $handler = $this->routes['GET'][$path] ?? null;
        }

        if ($handler === null) {
            return false;
        }

        PageRuntime::markNewStructure();
        $response = $this->invoke($handler);
        if (is_string($response)) {
            echo $response;
        }

        return true;
    }

    private function invoke(callable|array $handler): mixed
    {
        if (is_array($handler) && isset($handler[0], $handler[1]) && is_string($handler[0]) && is_string($handler[1])) {
            $class = $handler[0];
            $method = $handler[1];
            if (!class_exists($class)) {
                throw new RuntimeException('Controller nicht gefunden: '.$class);
            }
            $controller = new $class();
            if (!method_exists($controller, $method)) {
                throw new RuntimeException('Controller-Methode nicht gefunden: '.$class.'::'.$method);
            }
            return $controller->{$method}();
        }

        return $handler();
    }

    private function normalizePath(string $path): string
    {
        $path = parse_url($path, PHP_URL_PATH) ?: '/';
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }
        return $path;
    }
}
