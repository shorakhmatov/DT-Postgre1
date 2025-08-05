<?php
/**
 * Unified API endpoint for Vercel
 * Обрабатывает все API запросы через один файл
 */

// Подключаем конфигурацию
require_once __DIR__ . '/config.php';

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
            
            // Alpha логика - создание заказа
            executeAlpha();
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
            
            // Beta логика - запуск N заказов
            executeBeta($n);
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
            
            // Gamma логика - получение статистики
            executeGamma();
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

/**
 * Alpha функция - создание одного заказа
 */
function executeAlpha() {
    $lockKey = 'alpha_lock';
    $redis = null;
    
    try {
        // Получаем Redis соединение для блокировки
        $redis = getRedisConnection();
        
        // Проверяем блокировку
        if ($redis->exists($lockKey)) {
            echo json_encode([
                'success' => false,
                'error' => 'Alpha script is already running',
                'skipped' => true
            ]);
            return;
        }
        
        // Устанавливаем блокировку на 30 секунд
        $redis->setex($lockKey, 30, time());
        
        // Получаем соединение с БД
        $pdo = getDbConnection();
        
        // Начинаем транзакцию
        $pdo->beginTransaction();
        
        // Генерируем данные заказа
        $orderNumber = generateOrderNumber();
        $product = getRandomProduct();
        $category = getRandomCategory();
        $quantity = rand(1, 5);
        $totalAmount = $product['price'] * $quantity;
        
        // Создаем заказ
        $stmt = $pdo->prepare("
            INSERT INTO orders (order_number, total_amount, status, purchase_time) 
            VALUES (?, ?, 'completed', NOW()) 
            RETURNING id
        ");
        $stmt->execute([$orderNumber, $totalAmount]);
        $orderId = $stmt->fetchColumn();
        
        // Добавляем товар в заказ
        $stmt = $pdo->prepare("
            INSERT INTO order_items (order_id, product_id, quantity, unit_price) 
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$orderId, $product['id'], $quantity, $product['price']]);
        
        // Обновляем статистику
        $stmt = $pdo->prepare("
            INSERT INTO statistics (category_id, total_orders, total_amount) 
            VALUES (?, 1, ?) 
            ON CONFLICT (category_id) 
            DO UPDATE SET 
                total_orders = statistics.total_orders + 1,
                total_amount = statistics.total_amount + EXCLUDED.total_amount,
                updated_at = NOW()
        ");
        $stmt->execute([$category['id'], $totalAmount]);
        
        // Пауза 1 секунда
        sleep(ALPHA_PAUSE);
        
        // Коммитим транзакцию
        $pdo->commit();
        
        // Снимаем блокировку
        $redis->del($lockKey);
        
        echo json_encode([
            'success' => true,
            'order_id' => $orderId,
            'order_number' => $orderNumber,
            'product' => $product['name'],
            'category' => $category['name'],
            'quantity' => $quantity,
            'total_amount' => $totalAmount,
            'execution_time' => ALPHA_PAUSE + 0.1 // примерное время
        ]);
        
    } catch (Exception $e) {
        // Откатываем транзакцию при ошибке
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollback();
        }
        
        // Снимаем блокировку при ошибке
        if ($redis) {
            $redis->del($lockKey);
        }
        
        error_log("Alpha error: " . $e->getMessage());
        echo json_encode([
            'success' => false,
            'error' => 'Failed to create order: ' . $e->getMessage()
        ]);
    }
}

/**
 * Beta функция - запуск N заказов
 */
function executeBeta($n) {
    $startTime = microtime(true);
    $results = [];
    $successfulRuns = 0;
    $skippedRuns = 0;
    
    // Ограничиваем количество запросов для Vercel
    $maxConcurrent = min($n, 10); // Максимум 10 одновременных запросов
    
    try {
        // Для Vercel используем последовательное выполнение с небольшими паузами
        for ($i = 0; $i < $n; $i++) {
            $alphaStart = microtime(true);
            
            // Вызываем Alpha функцию напрямую
            ob_start();
            executeAlpha();
            $alphaResult = ob_get_clean();
            
            $alphaEnd = microtime(true);
            $alphaData = json_decode($alphaResult, true);
            
            if ($alphaData && $alphaData['success']) {
                $successfulRuns++;
            } else {
                if (isset($alphaData['skipped']) && $alphaData['skipped']) {
                    $skippedRuns++;
                }
            }
            
            $results[] = [
                'run' => $i + 1,
                'success' => $alphaData['success'] ?? false,
                'execution_time' => round($alphaEnd - $alphaStart, 3),
                'data' => $alphaData
            ];
            
            // Небольшая пауза между запросами
            if ($i < $n - 1) {
                usleep(100000); // 0.1 секунды
            }
        }
        
        $endTime = microtime(true);
        $totalTime = round($endTime - $startTime, 3);
        
        echo json_encode([
            'success' => true,
            'requested_runs' => $n,
            'successful_runs' => $successfulRuns,
            'skipped_runs' => $skippedRuns,
            'failed_runs' => $n - $successfulRuns - $skippedRuns,
            'execution_stats' => [
                'total_time_seconds' => $totalTime,
                'execution_time_seconds' => $totalTime,
                'successful_runs' => $successfulRuns,
                'skipped_runs' => $skippedRuns
            ],
            'results' => $results
        ]);
        
    } catch (Exception $e) {
        error_log("Beta error: " . $e->getMessage());
        echo json_encode([
            'success' => false,
            'error' => 'Failed to execute beta script: ' . $e->getMessage(),
            'partial_results' => $results
        ]);
    }
}

/**
 * Gamma функция - получение статистики
 */
function executeGamma() {
    try {
        $pdo = getDbConnection();
        
        // Оптимизированный запрос для получения статистики по последним 100 заказам
        $stmt = $pdo->prepare("
            WITH recent_orders AS (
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
                    category_name,
                    SUM(quantity) as total_quantity,
                    COUNT(DISTINCT id) as order_count
                FROM recent_orders
                GROUP BY category_name
                ORDER BY total_quantity DESC
            ),
            time_range AS (
                SELECT 
                    MIN(purchase_time) as first_order_time,
                    MAX(purchase_time) as last_order_time,
                    COUNT(DISTINCT id) as total_orders
                FROM recent_orders
            )
            SELECT 
                json_build_object(
                    'categories', json_agg(
                        json_build_object(
                            'category', cs.category_name,
                            'quantity', cs.total_quantity,
                            'orders', cs.order_count
                        ) ORDER BY cs.total_quantity DESC
                    ),
                    'time_range', json_build_object(
                        'first_order', to_char(tr.first_order_time, 'YYYY-MM-DD HH24:MI:SS'),
                        'last_order', to_char(tr.last_order_time, 'YYYY-MM-DD HH24:MI:SS'),
                        'total_orders', tr.total_orders,
                        'time_span_minutes', EXTRACT(EPOCH FROM (tr.last_order_time - tr.first_order_time)) / 60
                    )
                ) as stats
            FROM category_stats cs
            CROSS JOIN time_range tr
        ");
        
        $stmt->execute();
        $result = $stmt->fetch();
        
        if ($result && $result['stats']) {
            $stats = json_decode($result['stats'], true);
            
            echo json_encode([
                'success' => true,
                'timestamp' => date('Y-m-d H:i:s'),
                'data' => [
                    'categories' => $stats['categories'] ?? [],
                    'time_range' => $stats['time_range'] ?? [
                        'first_order' => null,
                        'last_order' => null,
                        'total_orders' => 0,
                        'time_span_minutes' => 0
                    ]
                ]
            ]);
        } else {
            echo json_encode([
                'success' => true,
                'timestamp' => date('Y-m-d H:i:s'),
                'data' => [
                    'categories' => [],
                    'time_range' => [
                        'first_order' => null,
                        'last_order' => null,
                        'total_orders' => 0,
                        'time_span_minutes' => 0
                    ]
                ]
            ]);
        }
        
    } catch (Exception $e) {
        error_log("Gamma error: " . $e->getMessage());
        echo json_encode([
            'success' => false,
            'error' => 'Failed to get statistics: ' . $e->getMessage()
        ]);
    }
}
?>
