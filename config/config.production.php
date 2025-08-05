<?php
/**
 * Продакшн конфигурация для хостинга
 * Скопируйте этот файл в config.php и настройте под ваш хостинг
 */

// Настройки PostgreSQL для хостинга
define('DB_HOST', 'localhost'); // Или IP адрес сервера БД
define('DB_PORT', '5432');
define('DB_NAME', 'your_database_name'); // Имя вашей базы данных
define('DB_USER', 'your_db_username');   // Пользователь БД
define('DB_PASS', 'your_secure_password'); // Надежный пароль

// Настройки Redis для хостинга
define('REDIS_HOST', '127.0.0.1'); // Или адрес Redis сервера
define('REDIS_PORT', 6379);
define('REDIS_DB', 0);
define('REDIS_PASSWORD', ''); // Пароль Redis если требуется

// Продакшн настройки
define('SCRIPT_TIMEOUT', 60); // Увеличенный таймаут для продакшн
define('ALPHA_PAUSE', 1);
define('ENVIRONMENT', 'production');

// Настройки безопасности
define('MAX_CONCURRENT_RUNS', 100); // Ограничение одновременных запусков
define('RATE_LIMIT_ENABLED', true);
define('LOG_LEVEL', 'INFO'); // ERROR, WARNING, INFO, DEBUG

/**
 * Улучшенная функция подключения к PostgreSQL с пулом соединений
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
                PDO::ATTR_PERSISTENT => true, // Постоянные соединения для продакшн
                PDO::ATTR_TIMEOUT => 30,
            ];
            
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
            
            // Настройки для PostgreSQL
            $pdo->exec("SET timezone = 'UTC'");
            $pdo->exec("SET client_encoding = 'UTF8'");
            
        } catch (PDOException $e) {
            error_log("Database connection failed: " . $e->getMessage());
            
            // В продакшн не показываем детали ошибки
            if (ENVIRONMENT === 'production') {
                throw new Exception("Database connection failed");
            } else {
                throw new Exception("Database connection failed: " . $e->getMessage());
            }
        }
    }
    
    return $pdo;
}

/**
 * Улучшенная функция подключения к Redis с обработкой ошибок
 */
function getRedisConnection() {
    static $redis = null;
    
    if ($redis === null) {
        try {
            $redis = new Redis();
            $redis->connect(REDIS_HOST, REDIS_PORT, 5); // 5 секунд таймаут
            
            if (defined('REDIS_PASSWORD') && REDIS_PASSWORD) {
                $redis->auth(REDIS_PASSWORD);
            }
            
            $redis->select(REDIS_DB);
            
            // Проверка соединения
            $redis->ping();
            
        } catch (Exception $e) {
            error_log("Redis connection failed: " . $e->getMessage());
            
            if (ENVIRONMENT === 'production') {
                throw new Exception("Cache service unavailable");
            } else {
                throw new Exception("Redis connection failed: " . $e->getMessage());
            }
        }
    }
    
    return $redis;
}

/**
 * Улучшенная функция логирования с ротацией логов
 */
function logMessage($message, $level = 'INFO') {
    if (!shouldLog($level)) {
        return;
    }
    
    $timestamp = date('Y-m-d H:i:s');
    $logEntry = "[$timestamp] [$level] $message" . PHP_EOL;
    
    $logFile = __DIR__ . '/../logs/app_' . date('Y-m-d') . '.log';
    
    // Создаем директорию если не существует
    $logDir = dirname($logFile);
    if (!is_dir($logDir)) {
        mkdir($logDir, 0755, true);
    }
    
    file_put_contents($logFile, $logEntry, FILE_APPEND | LOCK_EX);
    
    // Ротация логов - удаляем файлы старше 30 дней
    cleanOldLogs($logDir);
}

/**
 * Проверка нужно ли логировать сообщение данного уровня
 */
function shouldLog($level) {
    $levels = ['ERROR' => 0, 'WARNING' => 1, 'INFO' => 2, 'DEBUG' => 3];
    $currentLevel = $levels[LOG_LEVEL] ?? 2;
    $messageLevel = $levels[$level] ?? 2;
    
    return $messageLevel <= $currentLevel;
}

/**
 * Очистка старых логов
 */
function cleanOldLogs($logDir) {
    $files = glob($logDir . '/app_*.log');
    $cutoff = time() - (30 * 24 * 60 * 60); // 30 дней
    
    foreach ($files as $file) {
        if (filemtime($file) < $cutoff) {
            unlink($file);
        }
    }
}

/**
 * Rate limiting для защиты от злоупотреблений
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
        return true; // Разрешаем в случае ошибки
    }
}

/**
 * Функция для безопасного получения IP адреса
 */
function getClientIP() {
    $ipKeys = ['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CLIENT_IP', 'REMOTE_ADDR'];
    
    foreach ($ipKeys as $key) {
        if (!empty($_SERVER[$key])) {
            $ip = $_SERVER[$key];
            // Берем первый IP если их несколько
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
 * Генерация уникального номера заказа с префиксом
 */
function generateOrderNumber() {
    $prefix = 'ORD';
    $date = date('Ymd');
    $random = str_pad(mt_rand(1, 99999), 5, '0', STR_PAD_LEFT);
    $micro = substr(microtime(), 2, 3); // Микросекунды для уникальности
    
    return "{$prefix}-{$date}-{$random}-{$micro}";
}

/**
 * Получение случайного продукта с кэшированием
 */
function getRandomProduct($pdo) {
    static $products = null;
    
    if ($products === null) {
        $stmt = $pdo->query("SELECT id, name, price FROM products WHERE is_active = true");
        $products = $stmt->fetchAll();
    }
    
    if (empty($products)) {
        return null;
    }
    
    return $products[array_rand($products)];
}

/**
 * Получение случайной категории с кэшированием
 */
function getRandomCategory($pdo) {
    static $categories = null;
    
    if ($categories === null) {
        $stmt = $pdo->query("SELECT id, name FROM categories");
        $categories = $stmt->fetchAll();
    }
    
    if (empty($categories)) {
        return null;
    }
    
    return $categories[array_rand($categories)];
}

/**
 * Проверка состояния системы
 */
function healthCheck() {
    $status = ['status' => 'ok', 'checks' => []];
    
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
    
    // Проверка места на диске
    $freeSpace = disk_free_space(__DIR__);
    $status['checks']['disk_space'] = $freeSpace > (100 * 1024 * 1024) ? 'ok' : 'warning'; // 100MB
    
    return $status;
}
?>
