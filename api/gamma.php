<?php
/**
 * Vercel Serverless Function - Gamma
 * Генерирует статистику по последним 100 заказам (оптимизировано для serverless)
 */

require_once __DIR__ . '/config.php';

// Установка CORS заголовков
setCorsHeaders();

// Rate limiting
$clientIP = getClientIP();
$rateLimitKey = "gamma_rate_limit:" . $clientIP;

if (!checkRateLimit($rateLimitKey, 60, 60)) { // 60 запросов в минуту
    http_response_code(429);
    echo json_encode([
        'status' => 'error',
        'message' => 'Rate limit exceeded',
        'timestamp' => date('Y-m-d H:i:s')
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $startTime = microtime(true);
    
    // Подключение к базе данных
    $pdo = getDbConnection();
    
    // Оптимизированный запрос для получения статистики по последним 100 заказам
    $stmt = $pdo->prepare("
        WITH last_100_orders AS (
            SELECT 
                o.id,
                o.purchase_time,
                oi.product_id,
                oi.quantity,
                p.category_id,
                c.name as category_name
            FROM orders o
            JOIN order_items oi ON o.id = oi.order_id
            JOIN products p ON oi.product_id = p.id
            JOIN categories c ON p.category_id = c.id
            WHERE o.status = 'completed'
            ORDER BY o.purchase_time DESC
            LIMIT 100
        ),
        category_stats AS (
            SELECT 
                category_id,
                category_name,
                SUM(quantity) as total_quantity,
                COUNT(DISTINCT id) as orders_count
            FROM last_100_orders
            GROUP BY category_id, category_name
        ),
        time_range AS (
            SELECT 
                MIN(purchase_time) as first_order_time,
                MAX(purchase_time) as last_order_time,
                COUNT(DISTINCT id) as total_orders,
                SUM(quantity) as total_products
            FROM last_100_orders
        )
        SELECT 
            json_build_object(
                'category_stats', json_agg(
                    json_build_object(
                        'category_id', cs.category_id,
                        'category_name', cs.category_name,
                        'total_quantity', cs.total_quantity,
                        'orders_count', cs.orders_count,
                        'percentage', ROUND((cs.total_quantity::decimal / NULLIF(tr.total_products, 0) * 100), 2)
                    ) ORDER BY cs.total_quantity DESC
                ),
                'time_range', json_build_object(
                    'first_order_time', tr.first_order_time,
                    'last_order_time', tr.last_order_time,
                    'time_span_hours', EXTRACT(EPOCH FROM (tr.last_order_time - tr.first_order_time)) / 3600,
                    'time_span_minutes', EXTRACT(EPOCH FROM (tr.last_order_time - tr.first_order_time)) / 60
                ),
                'summary', json_build_object(
                    'total_orders', tr.total_orders,
                    'total_products_sold', tr.total_products,
                    'avg_products_per_order', ROUND(tr.total_products::decimal / NULLIF(tr.total_orders, 0), 2)
                )
            ) as statistics
        FROM category_stats cs
        CROSS JOIN time_range tr
        GROUP BY tr.first_order_time, tr.last_order_time, tr.total_orders, tr.total_products
    ");
    
    $stmt->execute();
    $result = $stmt->fetch();
    
    $executionTime = round((microtime(true) - $startTime) * 1000, 2); // в миллисекундах
    
    if ($result && $result['statistics']) {
        $statistics = json_decode($result['statistics'], true);
        
        // Добавляем метаинформацию о производительности
        $response = [
            'status' => 'success',
            'data' => $statistics,
            'meta' => [
                'query_execution_time_ms' => $executionTime,
                'generated_at' => date('Y-m-d H:i:s'),
                'timezone' => date('T'),
                'data_source' => 'last_100_completed_orders',
                'platform' => 'vercel',
                'region' => $_ENV['VERCEL_REGION'] ?? 'unknown'
            ]
        ];
        
        logMessage("Gamma script executed successfully in {$executionTime}ms", 'INFO');
        
    } else {
        // Если нет данных, возвращаем пустую статистику
        $response = [
            'status' => 'success',
            'data' => [
                'category_stats' => [],
                'time_range' => [
                    'first_order_time' => null,
                    'last_order_time' => null,
                    'time_span_hours' => 0,
                    'time_span_minutes' => 0
                ],
                'summary' => [
                    'total_orders' => 0,
                    'total_products_sold' => 0,
                    'avg_products_per_order' => 0
                ]
            ],
            'meta' => [
                'query_execution_time_ms' => $executionTime,
                'generated_at' => date('Y-m-d H:i:s'),
                'timezone' => date('T'),
                'data_source' => 'last_100_completed_orders',
                'platform' => 'vercel',
                'message' => 'No completed orders found'
            ]
        ];
        
        logMessage("Gamma script executed successfully but no data found in {$executionTime}ms", 'WARNING');
    }
    
} catch (Exception $e) {
    $executionTime = round((microtime(true) - $startTime) * 1000, 2);
    
    $response = [
        'status' => 'error',
        'message' => $e->getMessage(),
        'meta' => [
            'query_execution_time_ms' => $executionTime,
            'generated_at' => date('Y-m-d H:i:s'),
            'timezone' => date('T'),
            'platform' => 'vercel'
        ]
    ];
    
    logMessage("Gamma script failed: " . $e->getMessage() . " (execution time: {$executionTime}ms)", 'ERROR');
}

// Выводим результат в JSON формате
echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
?>
