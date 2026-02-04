<?php
// Загружаем конфигурацию
require_once 'config/constants.php';

// Простая автозагрузка классов
function myAutoload($class) {
    $prefixes = [
        '' => '', // корневая директория
        'lib\\' => 'lib/',
        'models\\' => 'models/',
        'controllers\\' => 'controllers/'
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
            return;
        }
    }
}

spl_autoload_register('myAutoload');

// Стартуем сессию
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Проверяем авторизацию (прямой вызов без namespace)
if (isset($_SESSION['user_id'])) {
    $role = $_SESSION['user_role'] ?? null;
    if ($role === 'cosmetologist') {
        header('Location: views/cosmetologist/dashboard.php');
    } else {
        header('Location: views/client/dashboard.php');
    }
    exit;
}

// Показываем главную страницу
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Главная - <?= SITE_NAME ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .hero {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 100px 0;
        }
        .role-card {
            transition: transform 0.3s;
            border: none;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        .role-card:hover {
            transform: translateY(-10px);
        }
        .icon-container {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
        }
        .cosmetologist-icon {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }
        .client-icon {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm">
        <div class="container">
            <a class="navbar-brand fw-bold text-primary" href="/">
                <i class="fas fa-spa me-2"></i><?= SITE_NAME ?>
            </a>
            <div class="navbar-nav ms-auto">
                <a href="login.php" class="nav-link">Вход</a>
                <a href="register.php" class="nav-link">Регистрация</a>
            </div>
        </div>
    </nav>

    <section class="hero text-center">
        <div class="container">
            <h1 class="display-4 fw-bold mb-4">Платформа для косметологов</h1>
            <p class="lead mb-5">Управляйте записями, клиентами и финансами в одном месте</p>
            
            <div class="row justify-content-center mt-5">
                <div class="col-md-5 mb-4">
                    <div class="card role-card h-100">
                        <div class="card-body text-center p-5">
                            <div class="icon-container cosmetologist-icon">
                                <i class="fas fa-spa fa-2x text-white"></i>
                            </div>
                            <h3 class="card-title mb-3">Я косметолог</h3>
                            <p class="card-text mb-4">Создайте профессиональную визитку, управляйте расписанием и клиентами</p>
                            <a href="register.php?role=cosmetologist" class="btn btn-primary btn-lg">Зарегистрироваться</a>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-5 mb-4">
                    <div class="card role-card h-100">
                        <div class="card-body text-center p-5">
                            <div class="icon-container client-icon">
                                <i class="fas fa-user fa-2x text-white"></i>
                            </div>
                            <h3 class="card-title mb-3">Я клиент</h3>
                            <p class="card-text mb-4">Находите специалистов, записывайтесь онлайн и управляйте своими визитами</p>
                            <a href="register.php?role=client" class="btn btn-success btn-lg">Зарегистрироваться</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <div class="container py-5">
        <div class="row text-center">
            <div class="col-md-4 mb-4">
                <i class="fas fa-calendar-alt fa-3x text-primary mb-3"></i>
                <h4>Онлайн-запись</h4>
                <p>Клиенты записываются 24/7 через вашу персональную страницу</p>
            </div>
            <div class="col-md-4 mb-4">
                <i class="fas fa-chart-line fa-3x text-primary mb-3"></i>
                <h4>Аналитика</h4>
                <p>Отслеживайте доходы, расходы и популярность услуг</p>
            </div>
            <div class="col-md-4 mb-4">
                <i class="fas fa-mobile-alt fa-3x text-primary mb-3"></i>
                <h4>Для Instagram</h4>
                <p>Ссылка на запись в bio Instagram для привлечения клиентов</p>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>