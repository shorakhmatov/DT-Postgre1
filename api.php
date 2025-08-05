<?php
/**
 * Unified API endpoint for Vercel
 * Обрабатывает все API запросы через один файл
 */

// Подключаем конфигурацию
require_once __DIR__ . '/api/config.php';

// Установка CORS заголовков
setCorsHeaders();

// Получаем путь запроса
$request_uri = $_SERVER['REQUEST_URI'] ?? '';
$path = parse_url($request_uri, PHP_URL_PATH);
$query = parse_url($request_uri, PHP_URL_QUERY);

// Парсим параметры запроса
parse_str($query ?? '', $params);

try {
    // Маршрутизация запросов
    switch ($path) {
        case '/api/health':
        case '/health':
            $health = healthCheck();
            $httpStatus = ($health['status'] === 'error') ? 503 : 200;
            http_response_code($httpStatus);
            $health['timestamp'] = date('Y-m-d H:i:s');
            $health['server'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
            echo json_encode($health, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            break;
            
        case '/api/alpha':
            // Проверка rate limiting
            if (!checkRateLimit('alpha', 1, 60)) {
                http_response_code(429);
                echo json_encode([
                    'success' => false,
                    'error' => 'Rate limit exceeded. Try again later.',
                    'retry_after' => 60
                ]);
                break;
            }
            
            // Подключаем и выполняем Alpha логику
            require_once __DIR__ . '/api/alpha.php';
            break;
            
        case '/api/beta':
            $n = intval($params['n'] ?? 1);
            if ($n < 1 || $n > 50) {
                http_response_code(400);
                echo json_encode([
                    'success' => false,
                    'error' => 'Parameter n must be between 1 and 50'
                ]);
                break;
            }
            
            // Проверка rate limiting
            if (!checkRateLimit('beta', 1, 300)) {
                http_response_code(429);
                echo json_encode([
                    'success' => false,
                    'error' => 'Rate limit exceeded. Try again later.',
                    'retry_after' => 300
                ]);
                break;
            }
            
            // Подключаем и выполняем Beta логику
            $_GET['n'] = $n;
            require_once __DIR__ . '/api/beta.php';
            break;
            
        case '/api/gamma':
            // Проверка rate limiting
            if (!checkRateLimit('gamma', 10, 60)) {
                http_response_code(429);
                echo json_encode([
                    'success' => false,
                    'error' => 'Rate limit exceeded. Try again later.',
                    'retry_after' => 60
                ]);
                break;
            }
            
            // Подключаем и выполняем Gamma логику
            require_once __DIR__ . '/api/gamma.php';
            break;
            
        default:
            http_response_code(404);
            echo json_encode([
                'success' => false,
                'error' => 'Endpoint not found',
                'available_endpoints' => [
                    '/api/health',
                    '/api/alpha',
                    '/api/beta?n=10',
                    '/api/gamma'
                ]
            ]);
            break;
    }
    
} catch (Exception $e) {
    error_log("API Error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Internal server error',
        'message' => ENVIRONMENT === 'production' ? 'Something went wrong' : $e->getMessage()
    ]);
}
?>
