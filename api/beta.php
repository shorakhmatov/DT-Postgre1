<?php
/**
 * Vercel Serverless Function - Beta
 * Запускает Alpha скрипт N раз (адаптировано для serverless)
 */

require_once __DIR__ . '/config.php';

// Установка CORS заголовков
setCorsHeaders();

// Получаем параметр N из GET или POST запроса
$n = isset($_GET['n']) ? (int)$_GET['n'] : (isset($_POST['n']) ? (int)$_POST['n'] : 1);

// Ограничиваем для Vercel (serverless ограничения)
$maxRuns = 50; // Меньше чем в обычной версии
if ($n > $maxRuns) {
    $n = $maxRuns;
}

if ($n < 1) {
    $n = 1;
}

// Rate limiting
$clientIP = getClientIP();
$rateLimitKey = "beta_rate_limit:" . $clientIP;

if (!checkRateLimit($rateLimitKey, 3, 300)) { // 3 запроса в 5 минут
    http_response_code(429);
    echo json_encode([
        'status' => 'error',
        'message' => 'Rate limit exceeded. Beta script can be called max 3 times per 5 minutes.',
        'timestamp' => date('Y-m-d H:i:s')
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

logMessage("Beta script started with N = $n", 'INFO');

$startTime = microtime(true);

try {
    // В Vercel serverless мы не можем запускать параллельные процессы
    // Поэтому симулируем параллельность через множественные HTTP запросы
    
    $results = [];
    $successfulRuns = 0;
    $failedRuns = 0;
    $skippedRuns = 0;
    
    // Получаем базовый URL для вызова Alpha функции
    $baseUrl = 'https://' . $_SERVER['HTTP_HOST'];
    $alphaUrl = $baseUrl . '/api/alpha';
    
    // Создаем множественные HTTP запросы к Alpha функции
    $multiHandle = curl_multi_init();
    $curlHandles = [];
    
    // Ограничиваем количество одновременных запросов для Vercel
    $batchSize = min($n, 10);
    
    for ($i = 0; $i < $batchSize; $i++) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $alphaUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 25); // Vercel timeout
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_USERAGENT, 'DT-Postgre-Beta/1.0');
        
        curl_multi_add_handle($multiHandle, $ch);
        $curlHandles[] = $ch;
    }
    
    // Выполняем запросы
    $running = null;
    do {
        curl_multi_exec($multiHandle, $running);
        curl_multi_select($multiHandle);
    } while ($running > 0);
    
    // Собираем результаты
    foreach ($curlHandles as $ch) {
        $response = curl_multi_getcontent($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        
        if ($httpCode === 200 && $response) {
            $decoded = json_decode($response, true);
            if ($decoded) {
                $results[] = $decoded;
                switch ($decoded['status'] ?? 'unknown') {
                    case 'success':
                        $successfulRuns++;
                        break;
                    case 'skipped':
                        $skippedRuns++;
                        break;
                    case 'error':
                        $failedRuns++;
                        break;
                }
            }
        } else {
            $failedRuns++;
        }
        
        curl_multi_remove_handle($multiHandle, $ch);
        curl_close($ch);
    }
    
    curl_multi_close($multiHandle);
    
    // Если запрошено больше чем batch size, остальные помечаем как skipped
    if ($n > $batchSize) {
        $skippedRuns += ($n - $batchSize);
    }
    
    $endTime = microtime(true);
    $executionTime = round($endTime - $startTime, 2);
    
    // Подключаемся к базе данных для получения актуальной статистики
    $pdo = getDbConnection();
    
    // Получаем общее количество заказов
    $stmt = $pdo->query("SELECT COUNT(*) as total_orders FROM orders");
    $totalOrders = $stmt->fetch()['total_orders'];
    
    // Получаем количество заказов за последние 5 минут
    $stmt = $pdo->query("
        SELECT COUNT(*) as recent_orders 
        FROM orders 
        WHERE purchase_time >= NOW() - INTERVAL '5 minutes'
    ");
    $recentOrders = $stmt->fetch()['recent_orders'];
    
    $response = [
        'status' => 'completed',
        'message' => "Beta script completed execution of $n Alpha instances (Vercel serverless mode)",
        'execution_stats' => [
            'requested_runs' => $n,
            'actual_requests' => $batchSize,
            'successful_runs' => $successfulRuns,
            'skipped_runs' => $skippedRuns,
            'failed_runs' => $failedRuns,
            'execution_time_seconds' => $executionTime,
            'total_orders_in_db' => $totalOrders,
            'recent_orders_created' => $recentOrders
        ],
        'platform' => 'vercel',
        'limitations' => [
            'max_concurrent_requests' => $batchSize,
            'serverless_timeout' => '30s',
            'note' => 'Vercel serverless limitations apply'
        ],
        'timestamp' => date('Y-m-d H:i:s')
    ];
    
    logMessage("Beta script completed. Stats: Success=$successfulRuns, Skipped=$skippedRuns, Failed=$failedRuns, Time={$executionTime}s", 'INFO');
    
} catch (Exception $e) {
    $response = [
        'status' => 'error',
        'message' => $e->getMessage(),
        'platform' => 'vercel',
        'timestamp' => date('Y-m-d H:i:s')
    ];
    
    logMessage("Beta script failed: " . $e->getMessage(), 'ERROR');
}

// Выводим результат в JSON формате
echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
?>
