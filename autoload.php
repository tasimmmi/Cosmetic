<?php

// Ваш кастомный автозагрузчик классов
spl_autoload_register(function ($class) {
    $class = str_replace('\\', '/', $class);
    
    // Проверяем разные пути
    $paths = [
        __DIR__ . '/' . $class . '.php',
        __DIR__ . '/lib/' . $class . '.php',
        __DIR__ . '/models/' . $class . '.php',
        __DIR__ . '/controllers/' . $class . '.php',
        __DIR__ . '/views/' . $class . '.php'
    ];
    
    foreach ($paths as $path) {
        if (file_exists($path)) {
            require $path;
            return;
        }
    }
});
?>