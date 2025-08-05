<?php
/**
 * Конфигурация для Vercel Serverless Functions
 */

// Настройки PostgreSQL для Vercel (используем переменные окружения)
define('DB_HOST', $_ENV['DB_HOST'] ?? getenv('DB_HOST') ?? 'localhost');
define('DB_PORT', $_ENV['DB_PORT'] ?? getenv('DB_PORT') ?? '5432');
define('DB_NAME', $_ENV['DB_NAME'] ?? getenv('DB_NAME') ?? 'dt_postgre');
define('DB_USER', $_ENV['DB_USER'] ?? getenv('DB_USER') ?? 'postgres');
define('DB_PASS', $_ENV['DB_PASS'] ?? getenv('DB_PASS') ?? '');

// Настройки Redis для Vercel
define('REDIS_HOST', $_ENV['REDIS_HOST'] ?? getenv('REDIS_HOST') ?? '127.0.0.1');
define('REDIS_PORT', $_ENV['REDIS_PORT'] ?? getenv('REDIS_PORT') ?? '6379');
define('REDIS_PASSWORD', $_ENV['REDIS_PASSWORD'] ?? getenv('REDIS_PASSWORD') ?? '');

// Vercel специфичные настройки
define('SCRIPT_TIMEOUT', 25); // Vercel ограничение 30 секунд
define('ALPHA_PAUSE', 1);
define('ENVIRONMENT', 'vercel');
define('MAX_CONCURRENT_RUNS', 10); // Ограничение для serverless
define('RATE_LIMIT_ENABLED', true);
define('LOG_LEVEL', 'INFO');

/**
 * Подключение к PostgreSQL с оптимизацией для serverless
 */
function getDbConnection() {
    static $pdo = null;
    
    if ($pdo === null) {
        try {
            $dsn = "pgsql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME;
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 10, // Короткий таймаут для serverless
                PDO::ATTR_PERSISTENT => false, // Не используем persistent в serverless
            ];
            
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
            
            // Настройки для PostgreSQL
            $pdo->exec("SET timezone = 'UTC'");
            $pdo->exec("SET client_encoding = 'UTF8'");
            
        } catch (PDOException $e) {
            error_log("Database connection failed: " . $e->getMessage());
            throw new Exception("Database connection failed");
        }
    }
    
    return $pdo;
}

/**
 * Подключение к Redis с обработкой ошибок для Vercel
 */
function getRedisConnection() {
    static $redis = null;
    
    if ($redis === null) {
        try {
            $redis = new Redis();
            $redis->connect(REDIS_HOST, REDIS_PORT, 5);
            
            if (REDIS_PASSWORD) {
                $redis->auth(REDIS_PASSWORD);
            }
            
            $redis->select(0);
            $redis->ping();
            
        } catch (Exception $e) {
            error_log("Redis connection failed: " . $e->getMessage());
            throw new Exception("Cache service unavailable");
        }
    }
    
    return $redis;
}

/**
 * Логирование для Vercel (используем error_log)
 */
function logMessage($message, $level = 'INFO') {
    $timestamp = date('Y-m-d H:i:s');
    $logEntry = "[$timestamp] [$level] $message";
    error_log($logEntry);
}

/**
 * Rate limiting с использованием Redis
 */
function checkRateLimit($key, $maxRequests = 10, $timeWindow = 60) {
    if (!RATE_LIMIT_ENABLED) {
        return true;
    }
    
    try {
        $redis = getRedisConnection();
        $current = $redis->incr($key);
        
        if ($current === 1) {
            $redis->expire($key, $timeWindow);
        }
        
        return $current <= $maxRequests;
        
    } catch (Exception $e) {
        logMessage("Rate limiting failed: " . $e->getMessage(), 'WARNING');
        return true;
    }
}

/**
 * Получение IP адреса клиента
 */
function getClientIP() {
    // Vercel специфичные заголовки
    $ipKeys = [
        'HTTP_X_FORWARDED_FOR', 
        'HTTP_X_REAL_IP', 
        'HTTP_CF_CONNECTING_IP', // Cloudflare
        'HTTP_X_VERCEL_FORWARDED_FOR', // Vercel
        'REMOTE_ADDR'
    ];
    
    foreach ($ipKeys as $key) {
        if (!empty($_SERVER[$key])) {
            $ip = $_SERVER[$key];
            if (strpos($ip, ',') !== false) {
                $ip = trim(explode(',', $ip)[0]);
            }
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return $ip;
            }
        }
    }
    
    return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
}

/**
 * Генерация уникального номера заказа
 */
function generateOrderNumber() {
    $prefix = 'ORD';
    $date = date('Ymd');
    $random = str_pad(mt_rand(1, 99999), 5, '0', STR_PAD_LEFT);
    $micro = substr(microtime(), 2, 6);
    
    return "{$prefix}-{$date}-{$random}-{$micro}";
}

/**
 * Получение случайного продукта
 */
function getRandomProduct($pdo) {
    $stmt = $pdo->query("SELECT id, name, price FROM products WHERE is_active = true ORDER BY RANDOM() LIMIT 1");
    return $stmt->fetch();
}

/**
 * Получение случайной категории
 */
function getRandomCategory($pdo) {
    $stmt = $pdo->query("SELECT id, name FROM categories ORDER BY RANDOM() LIMIT 1");
    return $stmt->fetch();
}

/**
 * Health check для Vercel
 */
function healthCheck() {
    $status = ['status' => 'ok', 'checks' => [], 'platform' => 'vercel'];
    
    // Проверка БД
    try {
        $pdo = getDbConnection();
        $stmt = $pdo->query("SELECT 1");
        $status['checks']['database'] = 'ok';
    } catch (Exception $e) {
        $status['checks']['database'] = 'error';
        $status['status'] = 'error';
    }
    
    // Проверка Redis
    try {
        $redis = getRedisConnection();
        $redis->ping();
        $status['checks']['redis'] = 'ok';
    } catch (Exception $e) {
        $status['checks']['redis'] = 'error';
        $status['status'] = 'error';
    }
    
    // Информация о Vercel окружении
    $status['vercel'] = [
        'region' => $_ENV['VERCEL_REGION'] ?? 'unknown',
        'deployment_id' => $_ENV['VERCEL_DEPLOYMENT_ID'] ?? 'unknown',
        'function_name' => $_ENV['AWS_LAMBDA_FUNCTION_NAME'] ?? 'unknown'
    ];
    
    return $status;
}

/**
 * CORS заголовки для API
 */
function setCorsHeaders() {
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Content-Type: application/json; charset=utf-8');
    
    // Обработка preflight запросов
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(200);
        exit;
    }
}
?>
