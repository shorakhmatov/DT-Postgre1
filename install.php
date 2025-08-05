<?php
/**
 * Скрипт установки для хостинга
 * Запустите этот файл один раз после загрузки на хостинг
 */

// Проверяем что скрипт запущен через веб-интерфейс
if (php_sapi_name() === 'cli') {
    die("Этот скрипт должен запускаться через веб-браузер\n");
}

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Установка DT-PostgreSQL System</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 800px; margin: 50px auto; padding: 20px; }
        .step { background: #f5f5f5; padding: 20px; margin: 20px 0; border-radius: 5px; }
        .success { background: #d4edda; color: #155724; }
        .error { background: #f8d7da; color: #721c24; }
        .warning { background: #fff3cd; color: #856404; }
        pre { background: #f8f9fa; padding: 10px; border-radius: 3px; overflow-x: auto; }
        .btn { background: #007bff; color: white; padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; }
        .btn:hover { background: #0056b3; }
    </style>
</head>
<body>
    <h1>🚀 Установка DT-PostgreSQL System</h1>
    
    <?php
    $step = $_GET['step'] ?? 'check';
    
    switch ($step) {
        case 'check':
            echo '<div class="step">';
            echo '<h2>Шаг 1: Проверка системных требований</h2>';
            
            $checks = [];
            
            // Проверка PHP версии
            $phpVersion = PHP_VERSION;
            $checks['PHP версия'] = version_compare($phpVersion, '7.4.0', '>=') ? 
                ['status' => 'success', 'message' => "PHP $phpVersion ✓"] :
                ['status' => 'error', 'message' => "PHP $phpVersion (требуется 7.4+)"];
            
            // Проверка расширений PHP
            $extensions = ['pdo', 'pdo_pgsql', 'redis', 'json'];
            foreach ($extensions as $ext) {
                $checks["Расширение $ext"] = extension_loaded($ext) ?
                    ['status' => 'success', 'message' => "Установлено ✓"] :
                    ['status' => 'error', 'message' => "Не установлено ✗"];
            }
            
            // Проверка прав на запись
            $writableDirs = ['logs', 'config'];
            foreach ($writableDirs as $dir) {
                $path = __DIR__ . '/' . $dir;
                $checks["Права записи $dir/"] = is_writable($path) ?
                    ['status' => 'success', 'message' => "Доступна запись ✓"] :
                    ['status' => 'warning', 'message' => "Нет прав записи ⚠"];
            }
            
            // Отображение результатов
            $hasErrors = false;
            foreach ($checks as $name => $check) {
                $class = $check['status'];
                if ($check['status'] === 'error') $hasErrors = true;
                echo "<div class='$class'><strong>$name:</strong> {$check['message']}</div>";
            }
            
            echo '</div>';
            
            if (!$hasErrors) {
                echo '<div class="step success">';
                echo '<h3>✅ Все проверки пройдены успешно!</h3>';
                echo '<a href="?step=config" class="btn">Перейти к настройке →</a>';
                echo '</div>';
            } else {
                echo '<div class="step error">';
                echo '<h3>❌ Обнаружены ошибки</h3>';
                echo '<p>Исправьте ошибки и обновите страницу</p>';
                echo '<button onclick="location.reload()" class="btn">Проверить снова</button>';
                echo '</div>';
            }
            break;
            
        case 'config':
            echo '<div class="step">';
            echo '<h2>Шаг 2: Настройка конфигурации</h2>';
            
            if ($_POST) {
                // Обработка формы настройки
                $config = [
                    'DB_HOST' => $_POST['db_host'] ?? 'localhost',
                    'DB_PORT' => $_POST['db_port'] ?? '5432',
                    'DB_NAME' => $_POST['db_name'] ?? '',
                    'DB_USER' => $_POST['db_user'] ?? '',
                    'DB_PASS' => $_POST['db_pass'] ?? '',
                    'REDIS_HOST' => $_POST['redis_host'] ?? '127.0.0.1',
                    'REDIS_PORT' => $_POST['redis_port'] ?? '6379',
                ];
                
                // Создание файла конфигурации
                $configContent = "<?php\n";
                foreach ($config as $key => $value) {
                    $configContent .= "define('$key', '" . addslashes($value) . "');\n";
                }
                $configContent .= "\n// Продакшн настройки\n";
                $configContent .= "define('SCRIPT_TIMEOUT', 60);\n";
                $configContent .= "define('ALPHA_PAUSE', 1);\n";
                $configContent .= "define('ENVIRONMENT', 'production');\n";
                $configContent .= "define('MAX_CONCURRENT_RUNS', 100);\n";
                $configContent .= "define('RATE_LIMIT_ENABLED', true);\n";
                $configContent .= "define('LOG_LEVEL', 'INFO');\n\n";
                
                // Добавляем функции из production конфига
                $productionConfig = file_get_contents(__DIR__ . '/config/config.production.php');
                $functionsStart = strpos($productionConfig, '/**');
                if ($functionsStart !== false) {
                    $configContent .= substr($productionConfig, $functionsStart);
                }
                
                if (file_put_contents(__DIR__ . '/config/config.php', $configContent)) {
                    echo '<div class="success">✅ Конфигурация сохранена успешно!</div>';
                    echo '<a href="?step=database" class="btn">Перейти к настройке БД →</a>';
                } else {
                    echo '<div class="error">❌ Ошибка сохранения конфигурации</div>';
                }
            } else {
                // Форма настройки
                echo '<form method="post">';
                echo '<h3>Настройки PostgreSQL:</h3>';
                echo '<p><label>Хост: <input type="text" name="db_host" value="localhost" required></label></p>';
                echo '<p><label>Порт: <input type="number" name="db_port" value="5432" required></label></p>';
                echo '<p><label>База данных: <input type="text" name="db_name" placeholder="dt_postgre" required></label></p>';
                echo '<p><label>Пользователь: <input type="text" name="db_user" placeholder="postgres" required></label></p>';
                echo '<p><label>Пароль: <input type="password" name="db_pass" required></label></p>';
                
                echo '<h3>Настройки Redis:</h3>';
                echo '<p><label>Хост: <input type="text" name="redis_host" value="127.0.0.1" required></label></p>';
                echo '<p><label>Порт: <input type="number" name="redis_port" value="6379" required></label></p>';
                
                echo '<p><button type="submit" class="btn">Сохранить конфигурацию</button></p>';
                echo '</form>';
            }
            echo '</div>';
            break;
            
        case 'database':
            echo '<div class="step">';
            echo '<h2>Шаг 3: Настройка базы данных</h2>';
            
            if (file_exists(__DIR__ . '/config/config.php')) {
                require_once __DIR__ . '/config/config.php';
                
                try {
                    $pdo = getDbConnection();
                    echo '<div class="success">✅ Подключение к базе данных успешно!</div>';
                    
                    // Проверяем существование таблиц
                    $stmt = $pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema = 'public'");
                    $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
                    
                    $requiredTables = ['categories', 'products', 'orders', 'order_items', 'statistics'];
                    $missingTables = array_diff($requiredTables, $tables);
                    
                    if (empty($missingTables)) {
                        echo '<div class="success">✅ Все необходимые таблицы существуют!</div>';
                        echo '<a href="?step=test" class="btn">Перейти к тестированию →</a>';
                    } else {
                        echo '<div class="warning">⚠ Отсутствуют таблицы: ' . implode(', ', $missingTables) . '</div>';
                        echo '<p>Выполните SQL скрипты из папки database/ в вашей базе данных:</p>';
                        echo '<pre>psql -U ' . DB_USER . ' -d ' . DB_NAME . ' -f database/schema.sql
psql -U ' . DB_USER . ' -d ' . DB_NAME . ' -f database/test_data.sql</pre>';
                    }
                    
                } catch (Exception $e) {
                    echo '<div class="error">❌ Ошибка подключения к БД: ' . $e->getMessage() . '</div>';
                    echo '<a href="?step=config" class="btn">← Вернуться к настройке</a>';
                }
            } else {
                echo '<div class="error">❌ Файл конфигурации не найден</div>';
                echo '<a href="?step=config" class="btn">← Настроить конфигурацию</a>';
            }
            echo '</div>';
            break;
            
        case 'test':
            echo '<div class="step">';
            echo '<h2>Шаг 4: Тестирование системы</h2>';
            
            if (file_exists(__DIR__ . '/config/config.php')) {
                require_once __DIR__ . '/config/config.php';
                
                $tests = [];
                
                // Тест подключения к БД
                try {
                    $pdo = getDbConnection();
                    $stmt = $pdo->query("SELECT COUNT(*) FROM products");
                    $productCount = $stmt->fetchColumn();
                    $tests['База данных'] = ['status' => 'success', 'message' => "Подключение OK, товаров: $productCount"];
                } catch (Exception $e) {
                    $tests['База данных'] = ['status' => 'error', 'message' => $e->getMessage()];
                }
                
                // Тест подключения к Redis
                try {
                    $redis = getRedisConnection();
                    $redis->set('test_key', 'test_value', 10);
                    $value = $redis->get('test_key');
                    $tests['Redis'] = $value === 'test_value' ? 
                        ['status' => 'success', 'message' => 'Подключение OK'] :
                        ['status' => 'error', 'message' => 'Ошибка записи/чтения'];
                } catch (Exception $e) {
                    $tests['Redis'] = ['status' => 'error', 'message' => $e->getMessage()];
                }
                
                // Тест скриптов
                $scriptTests = ['alpha.php', 'beta.php', 'gamma.php'];
                foreach ($scriptTests as $script) {
                    $path = __DIR__ . '/scripts/' . $script;
                    $tests["Скрипт $script"] = file_exists($path) && is_readable($path) ?
                        ['status' => 'success', 'message' => 'Файл доступен'] :
                        ['status' => 'error', 'message' => 'Файл недоступен'];
                }
                
                // Отображение результатов
                foreach ($tests as $name => $test) {
                    $class = $test['status'];
                    echo "<div class='$class'><strong>$name:</strong> {$test['message']}</div>";
                }
                
                $allSuccess = !in_array('error', array_column($tests, 'status'));
                
                if ($allSuccess) {
                    echo '<div class="step success">';
                    echo '<h3>🎉 Установка завершена успешно!</h3>';
                    echo '<p>Система готова к работе. Вы можете:</p>';
                    echo '<ul>';
                    echo '<li><a href="client/" target="_blank">Открыть веб-клиент</a></li>';
                    echo '<li><a href="health.php" target="_blank">Проверить состояние системы</a></li>';
                    echo '<li><a href="scripts/gamma.php" target="_blank">Тест API статистики</a></li>';
                    echo '</ul>';
                    echo '<p><strong>Важно:</strong> Удалите файл install.php после завершения установки для безопасности!</p>';
                    echo '</div>';
                } else {
                    echo '<div class="step error">';
                    echo '<h3>❌ Обнаружены ошибки в тестах</h3>';
                    echo '<p>Исправьте ошибки и повторите тестирование</p>';
                    echo '<button onclick="location.reload()" class="btn">Тестировать снова</button>';
                    echo '</div>';
                }
            }
            echo '</div>';
            break;
    }
    ?>
    
    <div class="step">
        <h3>📋 Навигация по установке:</h3>
        <p>
            <a href="?step=check">1. Проверка требований</a> |
            <a href="?step=config">2. Настройка</a> |
            <a href="?step=database">3. База данных</a> |
            <a href="?step=test">4. Тестирование</a>
        </p>
    </div>
</body>
</html>
