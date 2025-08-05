<?php
/**
 * Конфигурация подключения к базе данных и Redis
 */

// Настройки PostgreSQL
define('DB_HOST', 'localhost');
define('DB_PORT', '5432');
define('DB_NAME', 'dt_postgre');
define('DB_USER', 'postgres');
define('DB_PASS', '12345678Did'); // Измените на ваш пароль

// Настройки Redis
define('REDIS_HOST', '127.0.0.1');
define('REDIS_PORT', 6379);
define('REDIS_DB', 0);

// Общие настройки
define('SCRIPT_TIMEOUT', 30); // Таймаут для блокировки скрипта Alpha в секундах
define('ALPHA_PAUSE', 1); // Пауза в скрипте Alpha в секундах

/**
 * Функция для подключения к PostgreSQL
 */
function getDbConnection() {
    try {
        $dsn = "pgsql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME;
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        return $pdo;
    } catch (PDOException $e) {
        error_log("Database connection failed: " . $e->getMessage());
        throw new Exception("Database connection failed");
    }
}

/**
 * Функция для подключения к Redis
 */
function getRedisConnection() {
    try {
        $redis = new Redis();
        $redis->connect(REDIS_HOST, REDIS_PORT);
        $redis->select(REDIS_DB);
        return $redis;
    } catch (Exception $e) {
        error_log("Redis connection failed: " . $e->getMessage());
        throw new Exception("Redis connection failed");
    }
}

/**
 * Функция для логирования
 */
function logMessage($message, $level = 'INFO') {
    $timestamp = date('Y-m-d H:i:s');
    $logEntry = "[$timestamp] [$level] $message" . PHP_EOL;
    file_put_contents(__DIR__ . '/../logs/app.log', $logEntry, FILE_APPEND | LOCK_EX);
}

/**
 * Функция для генерации уникального номера заказа
 */
function generateOrderNumber() {
    return 'ORD-' . date('Ymd') . '-' . str_pad(mt_rand(1, 9999), 4, '0', STR_PAD_LEFT);
}

/**
 * Функция для получения случайного продукта
 */
function getRandomProduct($pdo) {
    $stmt = $pdo->query("SELECT id, name, price FROM products WHERE is_active = true ORDER BY RANDOM() LIMIT 1");
    return $stmt->fetch();
}

/**
 * Функция для получения случайной категории
 */
function getRandomCategory($pdo) {
    $stmt = $pdo->query("SELECT id, name FROM categories ORDER BY RANDOM() LIMIT 1");
    return $stmt->fetch();
}
?>
