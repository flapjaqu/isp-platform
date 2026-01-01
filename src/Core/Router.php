<?php
/**
 * ISP-Core Router
 * Simple, fast, secure routing system
 * K.I.S.S. Principle - Keep It Simple, Stupid
 */

namespace ISP\Core;

class Router {
    private array $routes = [];
    private array $params = [];
    private string $basePath = '';
    
    public function __construct(string $basePath = '') {
        $this->basePath = rtrim($basePath, '/');
    }
    
    /**
     * Add a route to the router
     */
    public function add(string $method, string $route, array $params): void {
        // Convert route to regex pattern
        $route = $this->basePath . $route;
        $pattern = $this->convertToRegex($route);
        
        $this->routes[$pattern][$method] = $params;
    }
    
    /**
     * Add GET route
     */
    public function get(string $route, array $params): void {
        $this->add('GET', $route, $params);
    }
    
    /**
     * Add POST route
     */
    public function post(string $route, array $params): void {
        $this->add('POST', $route, $params);
    }
    
    /**
     * Add PUT route
     */
    public function put(string $route, array $params): void {
        $this->add('PUT', $route, $params);
    }
    
    /**
     * Add DELETE route
     */
    public function delete(string $route, array $params): void {
        $this->add('DELETE', $route, $params);
    }
    
    /**
     * Dispatch the request
     */
    public function dispatch(string $url, string $method = 'GET'): bool {
        $url = $this->basePath . $url;
        $url = $this->removeQueryString($url);
        
        foreach ($this->routes as $pattern => $methods) {
            if (preg_match($pattern, $url, $matches)) {
                if (isset($methods[$method])) {
                    $params = $methods[$method];
                    
                    // Extract named parameters
                    $this->params = $this->extractParams($matches, $params);
                    
                    // Call the controller
                    return $this->callController($params);
                }
            }
        }
        
        // 404 - Route not found
        http_response_code(404);
        $this->callController(['controller' => 'Error', 'action' => 'notFound']);
        return false;
    }
    
    /**
     * Convert route to regex pattern
     */
    private function convertToRegex(string $route): string {
        // Convert {param} to named capture group
        $route = preg_replace('/{([a-zA-Z0-9_]+)}/', '(?P<$1>[^/]+)', $route);
        
        // Convert optional {param?} to optional named capture group
        $route = preg_replace('/{([a-zA-Z0-9_]+)\?}/', '(?P<$1>[^/]*)', $route);
        
        // Escape special characters and add delimiters
        $route = '#^' . preg_quote($route, '#') . '$#';
        
        // Unescape the capture groups
        $route = str_replace('\\(', '(', $route);
        $route = str_replace('\\)', ')', $route);
        $route = str_replace('\\?', '?', $route);
        $route = str_replace('\\:', ':', $route);
        
        return $route;
    }
    
    /**
     * Extract parameters from URL matches
     */
    private function extractParams(array $matches, array $params): array {
        $extracted = [];
        
        foreach ($params as $key => $value) {
            if ($key === 'controller' || $key === 'action') {
                $extracted[$key] = $value;
            } else {
                $extracted[$key] = $value;
            }
        }
        
        // Add URL parameters
        foreach ($matches as $key => $value) {
            if (is_string($key)) {
                $extracted[$key] = $value;
            }
        }
        
        return $extracted;
    }
    
    /**
     * Call the controller method
     */
    private function callController(array $params): bool {
        $controller = $params['controller'] ?? 'Home';
        $action = $params['action'] ?? 'index';
        
        // Build controller class name
        $controllerClass = "ISP\\Controllers\\{$controller}Controller";
        
        // Check if controller exists
        if (!class_exists($controllerClass)) {
            http_response_code(404);
            $this->callController(['controller' => 'Error', 'action' => 'controllerNotFound']);
            return false;
        }
        
        // Instantiate controller
        $controllerInstance = new $controllerClass();
        
        // Check if action exists
        if (!method_exists($controllerInstance, $action)) {
            http_response_code(404);
            $this->callController(['controller' => 'Error', 'action' => 'actionNotFound']);
            return false;
        }
        
        // Call the action with parameters
        $controllerInstance->$action($params);
        return true;
    }
    
    /**
     * Remove query string from URL
     */
    private function removeQueryString(string $url): string {
        if ($pos = strpos($url, '?')) {
            return substr($url, 0, $pos);
        }
        return $url;
    }
    
    /**
     * Get current parameters
     */
    public function getParams(): array {
        return $this->params;
    }
    
    /**
     * Generate URL from route name
     */
    public function generateUrl(string $route, array $params = []): string {
        // This is a simple implementation
        // In a real app, you'd maintain a reverse routing table
        $url = $this->basePath . $route;
        
        foreach ($params as $key => $value) {
            $url = str_replace('{' . $key . '}', $value, $url);
        }
        
        return $url;
    }
}
