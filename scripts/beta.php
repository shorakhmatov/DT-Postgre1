<?php

require_once __DIR__ . '/../config/config.php';

// Получаем параметр N из GET или POST запроса
$n = isset($_GET['n']) ? (int)$_GET['n'] : (isset($_POST['n']) ? (int)$_POST['n'] : 1);

// Ограничиваем максимальное количество запусков для безопасности
$maxRuns = 1000;
if ($n > $maxRuns) {
    $n = $maxRuns;
}

if ($n < 1) {
    $n = 1;
}

logMessage("Beta script started with N = $n", 'INFO');

$startTime = microtime(true);
$results = [];
$processes = [];

try {
    // Определяем путь к Alpha скрипту
    $alphaScriptPath = __DIR__ . '/alpha.php';
    
    if (!file_exists($alphaScriptPath)) {
        throw new Exception("Alpha script not found at: $alphaScriptPath");
    }
    
    // Запускаем N процессов Alpha скрипта параллельно
    for ($i = 0; $i < $n; $i++) {
        $command = "php \"$alphaScriptPath\"";
        
        // Запускаем процесс в фоновом режиме
        if (PHP_OS_FAMILY === 'Windows') {
            // Для Windows
            $process = popen("start /B $command", 'r');
        } else {
            // Для Unix/Linux
            $process = popen("$command &", 'r');
        }
        
        if ($process) {
            $processes[] = $process;
        }
        
        logMessage("Started Alpha process #" . ($i + 1), 'DEBUG');
    }
    
    // Ждем завершения всех процессов и собираем результаты
    $completedProcesses = 0;
    $successfulRuns = 0;
    $failedRuns = 0;
    $skippedRuns = 0;
    
    // Даем время процессам запуститься и выполниться
    $maxWaitTime = 60; // максимальное время ожидания в секундах
    $waitStartTime = time();
    
    while ($completedProcesses < count($processes) && (time() - $waitStartTime) < $maxWaitTime) {
        foreach ($processes as $index => $process) {
            if ($process && !feof($process)) {
                $output = fread($process, 4096);
                if ($output) {
                    $results[$index] = $output;
                    pclose($process);
                    $processes[$index] = null;
                    $completedProcesses++;
                    
                    // Анализируем результат
                    $decoded = json_decode($output, true);
                    if ($decoded) {
                        switch ($decoded['status']) {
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
                }
            }
        }
        usleep(100000); // 0.1 секунды
    }
    
    // Закрываем оставшиеся процессы
    foreach ($processes as $process) {
        if ($process) {
            pclose($process);
        }
    }
    
    $endTime = microtime(true);
    $executionTime = round($endTime - $startTime, 2);
    
    // Подключаемся к базе данных для получения актуальной статистики
    $pdo = getDbConnection();
    
    // Получаем общее количество заказов
    $stmt = $pdo->query("SELECT COUNT(*) as total_orders FROM orders");
    $totalOrders = $stmt->fetch()['total_orders'];
    
    // Получаем количество заказов за последние 5 минут (примерное время выполнения)
    $stmt = $pdo->query("
        SELECT COUNT(*) as recent_orders 
        FROM orders 
        WHERE purchase_time >= NOW() - INTERVAL '5 minutes'
    ");
    $recentOrders = $stmt->fetch()['recent_orders'];
    
    $response = [
        'status' => 'completed',
        'message' => "Beta script completed execution of $n Alpha instances",
        'execution_stats' => [
            'requested_runs' => $n,
            'completed_processes' => $completedProcesses,
            'successful_runs' => $successfulRuns,
            'skipped_runs' => $skippedRuns,
            'failed_runs' => $failedRuns,
            'execution_time_seconds' => $executionTime,
            'total_orders_in_db' => $totalOrders,
            'recent_orders_created' => $recentOrders
        ],
        'timestamp' => date('Y-m-d H:i:s')
    ];
    
    logMessage("Beta script completed. Stats: Success=$successfulRuns, Skipped=$skippedRuns, Failed=$failedRuns, Time={$executionTime}s", 'INFO');
    
} catch (Exception $e) {
    $response = [
        'status' => 'error',
        'message' => $e->getMessage(),
        'timestamp' => date('Y-m-d H:i:s')
    ];
    
    logMessage("Beta script failed: " . $e->getMessage(), 'ERROR');
}

// Выводим результат в JSON формате
header('Content-Type: application/json');
echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
?>
