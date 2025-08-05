<?php
/**
 * Vercel Serverless Function - Health Check
 * Проверка состояния системы для мониторинга
 */

require_once __DIR__ . '/config.php';

// Установка CORS заголовков
setCorsHeaders();

try {
    $health = healthCheck();
    
    // HTTP статус код в зависимости от состояния
    $httpStatus = 200;
    if ($health['status'] === 'error') {
        $httpStatus = 503; // Service Unavailable
    } elseif ($health['status'] === 'warning') {
        $httpStatus = 200; // OK but with warnings
    }
    
    http_response_code($httpStatus);
    
    $health['timestamp'] = date('Y-m-d H:i:s');
    $health['server'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
    
    echo json_encode($health, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Health check failed',
        'platform' => 'vercel',
        'timestamp' => date('Y-m-d H:i:s')
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}
?>
