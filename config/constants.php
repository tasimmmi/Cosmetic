<?php
// Настройки для Open Server
define('SITE_URL', 'http://cosmetic');
define('SITE_NAME', 'Косметологический портал');

// Настройки базы данных (Open Server по умолчанию)
define('DB_HOST', '127.0.1.16');
define('DB_NAME', 'cosmeticdb');
define('DB_USER', 'admin');
define('DB_PASS', 'admin');

// Настройки почты (для отправки верификационных писем)
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USER', 'your-email@gmail.com');
define('SMTP_PASS', 'your-app-password'); // Используйте пароль приложения для Gmail
define('SMTP_FROM', 'noreply@cosmetic-portal.com');
define('SMTP_FROM_NAME', SITE_NAME);

// Пути
define('UPLOAD_PATH', dirname(__DIR__) . '/public/uploads/');
define('AVATAR_PATH', UPLOAD_PATH . 'avatars/');

// Создаем директории для загрузок
if (!file_exists(AVATAR_PATH)) {
    mkdir(AVATAR_PATH, 0777, true);
}

// Включаем вывод ошибок для разработки
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Автозагрузка классов
spl_autoload_register(function ($class) {
    $prefixes = [
        'controllers/' => 'controllers/',
        'models/' => 'models/',
        'lib/' => 'lib/'
    ];
    
    foreach ($prefixes as $prefix => $base_dir) {
        $len = strlen($prefix);
        if (strncmp($prefix, $class, $len) !== 0) {
            continue;
        }
        
        $relative_class = substr($class, $len);
        $file = $base_dir . str_replace('\\', '/', $relative_class) . '.php';
        
        if (file_exists($file)) {
            require $file;
        }
    }
});

// Стартуем сессию
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
?>