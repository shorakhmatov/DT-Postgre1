<?php
/**
 * Vercel Serverless Function - Alpha
 * Генерирует и заполняет строку в БД с защитой от повторного запуска
 */

require_once __DIR__ . '/config.php';

// Установка CORS заголовков
setCorsHeaders();

// Rate limiting по IP
$clientIP = getClientIP();
$rateLimitKey = "alpha_rate_limit:" . $clientIP;

if (!checkRateLimit($rateLimitKey, 5, 60)) {
    http_response_code(429);
    echo json_encode([
        'status' => 'error',
        'message' => 'Rate limit exceeded. Try again later.',
        'timestamp' => date('Y-m-d H:i:s')
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Ключ блокировки в Redis
$lockKey = 'alpha_script_lock';

try {
    // Подключение к Redis
    $redis = getRedisConnection();
    
    // Проверяем блокировку
    if ($redis->exists($lockKey)) {
        logMessage("Alpha script is already running, skipping execution", 'WARNING');
        echo json_encode([
            'status' => 'skipped',
            'message' => 'Script is already running',
            'timestamp' => date('Y-m-d H:i:s')
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    // Устанавливаем блокировку с TTL (меньше для Vercel)
    $redis->setex($lockKey, SCRIPT_TIMEOUT, time());
    
    logMessage("Alpha script started, lock acquired", 'INFO');
    
    // Подключение к базе данных
    $pdo = getDbConnection();
    
    // Генерируем случайные данные для заказа
    $orderNumber = generateOrderNumber();
    $customerNames = ['Иван Петров', 'Мария Сидорова', 'Алексей Козлов', 'Елена Васильева', 'Дмитрий Смирнов'];
    $customerEmails = ['ivan@example.com', 'maria@example.com', 'alex@example.com', 'elena@example.com', 'dmitry@example.com'];
    
    $customerName = $customerNames[array_rand($customerNames)];
    $customerEmail = $customerEmails[array_rand($customerEmails)];
    
    // Получаем случайный продукт
    $product = getRandomProduct($pdo);
    
    if (!$product) {
        throw new Exception("No active products found");
    }
    
    $quantity = mt_rand(1, 3);
    $totalAmount = $product['price'] * $quantity;
    
    // Начинаем транзакцию
    $pdo->beginTransaction();
    
    try {
        // Создаем заказ
        $stmt = $pdo->prepare("
            INSERT INTO orders (order_number, customer_name, customer_email, total_amount, status, purchase_time) 
            VALUES (?, ?, ?, ?, 'completed', CURRENT_TIMESTAMP)
            RETURNING id, purchase_time
        ");
        
        $stmt->execute([$orderNumber, $customerName, $customerEmail, $totalAmount]);
        $order = $stmt->fetch();
        
        // Добавляем позицию заказа
        $stmt = $pdo->prepare("
            INSERT INTO order_items (order_id, product_id, quantity, unit_price, total_price)
            VALUES (?, ?, ?, ?, ?)
        ");
        
        $stmt->execute([
            $order['id'],
            $product['id'],
            $quantity,
            $product['price'],
            $totalAmount
        ]);
        
        // Обновляем статистику
        $stmt = $pdo->prepare("
            INSERT INTO statistics (stat_type, stat_key, stat_value, numeric_value, updated_at)
            VALUES ('order', 'last_generated_order', ?, ?, CURRENT_TIMESTAMP)
            ON CONFLICT (stat_type, stat_key) 
            DO UPDATE SET stat_value = EXCLUDED.stat_value, 
                         numeric_value = EXCLUDED.numeric_value,
                         updated_at = CURRENT_TIMESTAMP
        ");
        
        $stmt->execute([$orderNumber, $order['id']]);
        
        // Пауза в 1 секунду (как требуется в задании)
        sleep(ALPHA_PAUSE);
        
        // Коммитим транзакцию
        $pdo->commit();
        
        $result = [
            'status' => 'success',
            'message' => 'Order created successfully',
            'data' => [
                'order_id' => $order['id'],
                'order_number' => $orderNumber,
                'customer_name' => $customerName,
                'product_name' => $product['name'],
                'quantity' => $quantity,
                'total_amount' => $totalAmount,
                'purchase_time' => $order['purchase_time']
            ],
            'timestamp' => date('Y-m-d H:i:s'),
            'platform' => 'vercel'
        ];
        
        logMessage("Alpha script completed successfully. Order ID: " . $order['id'], 'INFO');
        
    } catch (Exception $e) {
        // Откатываем транзакцию в случае ошибки
        $pdo->rollback();
        throw $e;
    }
    
} catch (Exception $e) {
    $result = [
        'status' => 'error',
        'message' => $e->getMessage(),
        'timestamp' => date('Y-m-d H:i:s'),
        'platform' => 'vercel'
    ];
    
    logMessage("Alpha script failed: " . $e->getMessage(), 'ERROR');
    
} finally {
    // Всегда освобождаем блокировку
    if (isset($redis) && $redis->exists($lockKey)) {
        $redis->del($lockKey);
        logMessage("Alpha script lock released", 'INFO');
    }
}

// Выводим результат в JSON формате
echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
?>
