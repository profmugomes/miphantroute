<?php
// Copyright (c) 2025-2026 Murilo Gomes <profmugomes.com.br>. All Rights Reserved.

// Licensed under the PolyForm Perimeter License 1.0.1.
// See LICENSE.md for details.

namespace MiPhantRoute;

class MiPhantRoute
{
    private static string $sCurrentSubNamespace = '';
    private static string $sCurrentURLPrefix = '';
    
    private static mixed $s404Handler = null;
    
    private static array $sRoutes = [];
    private static array $sCurrentMiddleware = [];
    private static array $sMiddlewareRegistry = [];
    private static array $sNamedRoutes = [];
    
    private static string $sNamespace = '';
    private static string $sPathDefault = '';
    
    public static function Load(string $namespace, string $pathDefault)
    {
        self::$sNamespace = $namespace;
        self::$sPathDefault = $pathDefault;
    }
    
    public static function routeMiddleware(string $name, callable $handler): void
    {
        self::$sMiddlewareRegistry[$name] = $handler;
    }
    
    public static function routeGroup(string $url_prefix, string $sub_namespace, callable $callback, array $middleware = []): void
    {
        $previous_sub = self::$sCurrentSubNamespace;
        $previous_prefix = self::$sCurrentURLPrefix;
        $previous_middleware = self::$sCurrentMiddleware;
        
        $trimmed = trim($sub_namespace, '\\');
        self::$sCurrentSubNamespace = $trimmed !== '' ? $trimmed . '\\' : '';
        
        $url_prefix = '/' . trim($url_prefix, '/');
        self::$sCurrentURLPrefix = $previous_prefix . ($url_prefix === '/' ? '' : $url_prefix);
        self::$sCurrentMiddleware = array_merge($previous_middleware, $middleware);
        
        $callback();
        
        self::$sCurrentSubNamespace = $previous_sub;
        self::$sCurrentURLPrefix = $previous_prefix;
        self::$sCurrentMiddleware = $previous_middleware;
    }
    
    private static function addRoute(string $method, string $path, string|callable $handler, string $name = '', array $middleware = []) {
        $full_path = self::$sCurrentURLPrefix . '/' . trim($path, '/');
        $full_path = $full_path === '/' ? '/' : rtrim($full_path, '/');
        
        self::$sRoutes[$method][$full_path] = [
            'handler'       => $handler,
            'sub_namespace' =>self::$sCurrentSubNamespace,
            'middleware'    => array_merge(self::$sCurrentMiddleware, $middleware),
        ];
        
        if ($name) {
            self::$sNamedRoutes[$name] = $full_path;
        }
    }
    
    public static function routeGET(string $path, string|callable $handler, string $name = '', array $middleware = []): void
    {
        self::addRoute('GET', $path, $handler, $name, $middleware);
    }
    
    public static function routePOST(string $path, string|callable $handler, string $name = '', array $middleware = []): void
    {
        self::addRoute('POST', $path, $handler, $name, $middleware);
    }
    
    public static function routePUT(string $path, string|callable $handler, string $name = '', array $middleware = []): void
    {
        self::addRoute('PUT', $path, $handler, $name, $middleware);
    }
    
    public static function routePATCH(string $path, string|callable $handler, string $name = '', array $middleware = []): void
    {
        self::addRoute('PATCH', $path, $handler, $name, $middleware);
    }
    
    public static function routeDELETE(string $path, string|callable $handler, string $name = '', array $middleware = []): void
    {
        self::addRoute('DELETE', $path, $handler, $name, $middleware);
    }
    
    public static function route404(mixed $function): void
    {
        self::$s404Handler = $function;
    }
    
    public static function route(string $name, array $params = []): string
    {
        if (!isset(self::$sNamedRoutes[$name])) {
            trigger_error("Rota com o nome '{$name}' não foi encontrada.", E_USER_WARNING);
            return '#';
        }
        
        $path = self::$sNamedRoutes[$name];
        
        foreach ($params as $key => $value) {
            if (strpos($path, "{{$key}}") !== false) {
                $path = str_replace("{{$key}}", $value, $path);
                unset($params[$key]);
            }
        }
        
        if (!empty($params)) {
            $path .= '?' . http_build_query($params);
        }
        
        return $path;
    }
    
    public static function dispatchRoute(): void
    {
        $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        echo $path;
        http_response_code(200);
        $route_found = false;
                
        if (isset(self::$sRoutes[$method])) {
            foreach (self::$sRoutes[$method] as $registered_path => $route_data) {
                $pattern = preg_replace_callback('/\{([a-zA-Z0-9_]+)(?::([^}]+))?\}/', function ($m) {
                    return isset($m[2]) ? '(' . $m[2] . ')' : '([^/]+)';
                }, $registered_path);
                
                $pattern = '#^' . $pattern . '/?$#';
                
                if (preg_match($pattern, $path, $matches)) {
                    array_shift($matches);
                    
                    $handler_entry = $route_data['handler'];
                    $sub_ns        = $route_data['sub_namespace'];
                    
                    if (is_callable($handler_entry)) {
                        $middleware_list = $route_data['middleware'] ?? [];
                        $callable = $handler_entry;
                        
                        if (!empty($middleware_list)) {
                            $next = function () use ($callable, $matches, &$route_found) {
                                $callable(...$matches);
                                $route_found = true;
                            };
                            for ($i = count($middleware_list) - 1; $i >= 0; $i--) {
                                $name = $middleware_list[$i];
                                $param = null;
                                if (str_contains($name, ':')) {
                                    [$name, $param] = explode(':', $name, 2);
                                }
                                $current = $next;
                                if (!isset(self::$sMiddlewareRegistry[$name])) {
                                    error_log("Erro: Middleware '{$name}' não registrado.");
                                    continue;
                                }
                                $mw = self::$sMiddlewareRegistry[$name];
                                $next = function () use ($mw, $current, $param) {
                                    $mw($current, $param);
                                };
                            }
                            $next();
                        } else {
                            $callable(...$matches);
                            $route_found = true;
                        }
                        break;
                    }
                    
                    if (strpos($handler_entry, '@') === false) {
                        error_log("Erro: Formato de rota inválido. Use 'controllers/pasta/arquivoController@funcao'.");
                    }
                    
                    list($controller_path, $function_name) = explode('@', $handler_entry);
                    
                    $sub_folder = !empty($sub_ns) ? str_replace('\\', '/', $sub_ns) : '';
                    $file_path = self::$sPathDefault . '/Controllers/' . $sub_folder . $controller_path . '.php';
                    
                    if (file_exists($file_path)) {
                        require($file_path);
                    } else {
                        error_log("Erro: O arquivo de controller '{$file_path}' não foi encontrado.");
                    }
                    
                    $formatted_ns = str_replace('/', '\\', $controller_path);
                    $full_function = '\\' . self::$sNamespace . '\\' . $sub_ns . $formatted_ns . '\\' . $function_name;
                    
                    if (function_exists($full_function)) {
                        $middleware_list = $route_data['middleware'] ?? [];
                        
                        if (!empty($middleware_list)) {
                            $next = function () use ($full_function, $matches, &$route_found) {
                                $full_function(...$matches);
                                $route_found = true;
                            };
                            for ($i = count($middleware_list) - 1; $i >= 0; $i--) {
                                $name = $middleware_list[$i];
                                $param = null;
                                if (str_contains($name, ':')) {
                                    [$name, $param] = explode(':', $name, 2);
                                }
                                $current = $next;
                                if (!isset(self::$sMiddlewareRegistry[$name])) {
                                    error_log("Erro: Middleware '{$name}' não registrado.");
                                    continue;
                                }
                                $mw = self::$sMiddlewareRegistry[$name];
                                $next = function () use ($mw, $current, $param) {
                                    $mw($current, $param);
                                };
                            }
                            $next();
                        } else {
                            $full_function(...$matches);
                            $route_found = true;
                        }
                    } else {
                        error_log("Erro: A função '{$function_name}' não existe dentro do namespace '{$full_function}'.");
                    }
                    break;
                }
            }
        }
        
        if (!$route_found) {
            http_response_code(404);
            if (is_callable(self::$s404Handler)) {
                (self::$s404Handler)();
            } else {
                $errorView = dirname(__FILE__, 2) . '/app/views/errors/404.php';
                if (file_exists($errorView)) {
                    require($errorView);
                } else {
                    echo "404 - Página não encontrada.";
                }
            }
        }
    }
}
