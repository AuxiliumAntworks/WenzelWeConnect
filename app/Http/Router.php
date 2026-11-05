<?php

namespace App\Http;

use App\Auth\Auth;
use App\Core\PageRuntime;
use RuntimeException;

final class Router
{
    public const PUBLIC = '@public';
    public const LOGIN = '@login';
    public const SUPERADMIN = '@superadmin';

    /** @var array<string,array<string,array{handler:callable|array{0:class-string,1:string},access:string|list<string>}>> */
    private array $routes = [];
    /** @var array<string,bool> path => tenant-ready for every registered method (for links in views) */
    private static array $tenantReadyPaths = [];

    public function get(string $path, callable|array $handler, string|array $access, bool $tenantReady = false): self
    {
        return $this->add('GET', $path, $handler, $access, $tenantReady);
    }

    public function post(string $path, callable|array $handler, string|array $access, bool $tenantReady = false): self
    {
        return $this->add('POST', $path, $handler, $access, $tenantReady);
    }

    public function add(string $method, string $path, callable|array $handler, string|array $access, bool $tenantReady = false): self
    {
        $method = strtoupper($method);
        $access = is_array($access) ? array_values(array_unique(array_filter(array_map('strval', $access)))) : trim($access);
        if ($access === '' || $access === []) {
            throw new RuntimeException('Route benötigt eine explizite Access-Deklaration: '.$method.' '.$path);
        }
        $this->routes[$method][$this->normalizePath($path)] = ['handler'=>$handler, 'access'=>$access, 'tenantReady'=>$tenantReady];
        $normalized = $this->normalizePath($path);
        self::$tenantReadyPaths[$normalized] = (self::$tenantReadyPaths[$normalized] ?? true) && $tenantReady;
        return $this;
    }

    /** null when the path is not registered (e.g. prefix routes); otherwise whether further tenants may use it. */
    public static function tenantReadyPath(string $path): ?bool
    {
        $path = parse_url($path, PHP_URL_PATH) ?: '/';
        return self::$tenantReadyPaths[$path === '/' ? '/' : rtrim($path, '/')] ?? null;
    }

    public function dispatch(string $method, string $path): bool
    {
        $method = strtoupper($method);
        $path = $this->normalizePath($path);
        $route = $this->routes[$method][$path] ?? null;

        if ($route === null) {
            foreach ($this->routes[$method] ?? [] as $registeredPath => $candidate) {
                if (str_ends_with($registeredPath, '/*')
                    && str_starts_with($path, substr($registeredPath, 0, -1))) {
                    $route = $candidate;
                    break;
                }
            }
        }

        if ($route === null && $method === 'HEAD') {
            $route = $this->routes['GET'][$path] ?? null;
            if ($route === null) {
                foreach ($this->routes['GET'] ?? [] as $registeredPath => $candidate) {
                    if (str_ends_with($registeredPath, '/*')
                        && str_starts_with($path, substr($registeredPath, 0, -1))) {
                        $route = $candidate;
                        break;
                    }
                }
            }
        }

        if ($route === null) {
            return false;
        }

        $this->enforceAccess($route['access']);
        $public = in_array(self::PUBLIC, is_array($route['access']) ? $route['access'] : [$route['access']], true);
        if (!$public && !TenantAreaBoundary::enforce($path, $route['tenantReady'])) { return true; }
        if (!TenantOfferRouteBoundary::enforce($method, $path, $route['tenantReady'])) { return true; }
        if (!TenantTenderRouteBoundary::enforce($path, $route['tenantReady'])) { return true; }
        PageRuntime::markNewStructure();
        $response = $this->invoke($route['handler']);
        if (is_string($response)) {
            echo $response;
        }

        return true;
    }

    /** @param string|list<string> $access */
    private function enforceAccess(string|array $access): void
    {
        $requirements = is_array($access) ? $access : [$access];
        if (in_array(self::PUBLIC, $requirements, true)) {
            if (count($requirements) !== 1) {
                throw new RuntimeException('PUBLIC darf nicht mit anderen Access-Anforderungen kombiniert werden.');
            }
            return;
        }

        Auth::requireLogin();
        foreach ($requirements as $requirement) {
            if ($requirement === self::LOGIN) { continue; }
            if ($requirement === self::SUPERADMIN) {
                if (!function_exists('current_user_is_superadmin') || !\current_user_is_superadmin()) {
                    http_response_code(403);
                    exit('Nicht berechtigt.');
                }
                continue;
            }
            Auth::requirePermission($requirement);
        }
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
