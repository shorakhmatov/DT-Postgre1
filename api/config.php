<?php
/**
 * Упрощенная конфигурация для Vercel
 * Все настройки через переменные окружения
 */

// Константы подключения к базе данных
define('DB_HOST', $_ENV['DB_HOST'] ?? getenv('DB_HOST') ?? 'localhost');
define('DB_PORT', $_ENV['DB_PORT'] ?? getenv('DB_PORT') ?? '5432');
define('DB_NAME', $_ENV['DB_NAME'] ?? getenv('DB_NAME') ?? 'dt_postgre');
define('DB_USER', $_ENV['DB_USER'] ?? getenv('DB_USER') ?? 'postgres');
define('DB_PASS', $_ENV['DB_PASS'] ?? getenv('DB_PASS') ?? '12345678');

// Константы подключения к Redis
define('REDIS_HOST', $_ENV['REDIS_HOST'] ?? getenv('REDIS_HOST') ?? 'localhost');
define('REDIS_PORT', $_ENV['REDIS_PORT'] ?? getenv('REDIS_PORT') ?? '6379');
define('REDIS_PASSWORD', $_ENV['REDIS_PASSWORD'] ?? getenv('REDIS_PASSWORD') ?? '');

// Общие настройки
define('ENVIRONMENT', $_ENV['ENVIRONMENT'] ?? getenv('ENVIRONMENT') ?? 'development');
define('ALPHA_PAUSE', 1); // Пауза в секундах для Alpha скрипта

/**
 * Подключение к PostgreSQL
 */
function getDbConnection() {
    static $pdo = null;
    
    if ($pdo === null) {
        try {
            $dsn = "pgsql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME;
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            error_log("Database connection failed: " . $e->getMessage());
            throw new Exception("Database connection failed");
        }
    }
    
    return $pdo;
}

/**
 * Подключение к Redis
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
        } catch (Exception $e) {
            error_log("Redis connection failed: " . $e->getMessage());
            throw new Exception("Redis connection failed");
        }
    }
    
    return $redis;
}

/**
 * Установка CORS заголовков
 */
function setCorsHeaders() {
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Content-Type: application/json; charset=utf-8');
    
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(200);
        exit();
    }
}

/**
 * Rate limiting
 */
function checkRateLimit($key, $limit, $window) {
    try {
        $redis = getRedisConnection();
        $current = $redis->incr("rate_limit:$key");
        
        if ($current === 1) {
            $redis->expire("rate_limit:$key", $window);
        }
        
        return $current <= $limit;
    } catch (Exception $e) {
        // Если Redis недоступен, разрешаем запрос
        return true;
    }
}

/**
 * Проверка состояния системы
 */
function healthCheck() {
    $health = [
        'status' => 'ok',
        'checks' => []
    ];
    
    // Проверка PostgreSQL
    try {
        $pdo = getDbConnection();
        $stmt = $pdo->query('SELECT 1');
        $health['checks']['database'] = 'ok';
    } catch (Exception $e) {
        $health['checks']['database'] = 'error';
        $health['status'] = 'error';
    }
    
    // Проверка Redis
    try {
        $redis = getRedisConnection();
        $redis->ping();
        $health['checks']['redis'] = 'ok';
    } catch (Exception $e) {
        $health['checks']['redis'] = 'error';
        if ($health['status'] === 'ok') {
            $health['status'] = 'warning';
        }
    }
    
    return $health;
}

/**
 * Генерация номера заказа
 */
function generateOrderNumber() {
    return 'ORD-' . date('Ymd') . '-' . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
}

/**
 * Получение случайного продукта
 */
function getRandomProduct() {
    $pdo = getDbConnection();
    $stmt = $pdo->query('SELECT id, name, price FROM products ORDER BY RANDOM() LIMIT 1');
    return $stmt->fetch();
}

/**
 * Получение случайной категории
 */
function getRandomCategory() {
    $pdo = getDbConnection();
    $stmt = $pdo->query('SELECT id, name FROM categories ORDER BY RANDOM() LIMIT 1');
    return $stmt->fetch();
}
?>
