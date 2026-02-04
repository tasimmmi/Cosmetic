<?php
// Загружаем конфигурацию
require_once 'config/constants.php';

// Простая автозагрузка
spl_autoload_register(function ($class) {
    $file = str_replace('\\', '/', $class) . '.php';
    if (file_exists($file)) {
        require $file;
    }
});

// Стартуем сессию
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Проверяем, есть ли сохраненная услуга в сессии для бронирования
$hasSelectedService = isset($_SESSION['selected_service_data']);

// Если пользователь уже авторизован
if (isset($_SESSION['user_id'])) {
    $role = $_SESSION['user_role'] ?? null;
    
    // Проверяем, есть ли сохраненная услуга для бронирования
    if ($hasSelectedService) {
        $serviceData = $_SESSION['selected_service_data'];
        $redirectUrl = '/card.php?cosmetologist=' . $serviceData['cosmetologist_slug'] . '&booking=true';
    } else {
        // Стандартный редирект в зависимости от роли
        if ($role === 'cosmetologist') {
            $redirectUrl = 'views/cosmetologist/dashboard.php';
        } else {
            $redirectUrl = 'views/client/dashboard.php';
        }
    }
    
    header('Location: ' . $redirectUrl);
    exit;
}

$error = null;

// Обработка формы входа
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = filter_var($_POST['email'], FILTER_SANITIZE_EMAIL);
    $password = $_POST['password'];
    
    // Получаем redirect URL из формы
    $redirect = $_POST['redirect'] ?? '';
    
    // Подключаемся к БД
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error);
    }
    
    // Ищем пользователя
    $stmt = $conn->prepare("SELECT id, email, password, salt FROM Users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    
    if ($user) {
        $hashedPassword = hash('sha256', $password . $user['salt']);
        
        if ($hashedPassword === $user['password']) {
            // Проверяем роль пользователя
            $stmt = $conn->prepare("SELECT id FROM Cosmetologist WHERE user_id = ?");
            $stmt->bind_param("i", $user['id']);
            $stmt->execute();
            $cosmetologist = $stmt->get_result()->fetch_assoc();
            
            if ($cosmetologist) {
                $role = 'cosmetologist';
                $profileId = $cosmetologist['id'];
            } else {
                $stmt = $conn->prepare("SELECT id FROM Clients WHERE user_id = ?");
                $stmt->bind_param("i", $user['id']);
                $stmt->execute();
                $client = $stmt->get_result()->fetch_assoc();
                
                if ($client) {
                    $role = 'client';
                    $profileId = $client['id'];
                } else {
                    $error = 'Профиль не найден';
                }
            }
            
            if (!$error) {
                // Устанавливаем сессию
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_email'] = $user['email'];
                $_SESSION['user_role'] = $role;
                $_SESSION['profile_id'] = $profileId;
                
                // Определяем URL для редиректа
                if ($hasSelectedService) {
                    // Перенаправляем на страницу бронирования с выбранной услугой
                    $serviceData = $_SESSION['selected_service_data'];
                    $redirectUrl = '/card.php?cosmetologist=' . $serviceData['cosmetologist_slug'] . '&booking=true';
                    
                    // Очищаем данные услуги из сессии (они будут использованы на странице card.php)
                    // Данные остаются в сессии до момента использования на странице card.php
                } elseif (!empty($redirect)) {
                    // Используем переданный redirect URL
                    $redirectUrl = $redirect;
                } else {
                    // Стандартный редирект в зависимости от роли
                    if ($role === 'cosmetologist') {
                        $redirectUrl = 'views/cosmetologist/dashboard.php';
                    } else {
                        $redirectUrl = 'views/client/dashboard.php';
                    }
                }
                
                header('Location: ' . $redirectUrl);
                exit;
            }
        } else {
            $error = 'Неверный пароль';
        }
    } else {
        $error = 'Пользователь не найден';
    }
    
    $conn->close();
}

// Получаем redirect URL из GET параметра
$redirect = $_GET['redirect'] ?? '';
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Вход - <?= SITE_NAME ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .login-container {
            max-width: 400px;
            margin: 100px auto;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        .hero-info {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-light bg-light">
        <div class="container">
            <a class="navbar-brand" href="/"><?= SITE_NAME ?></a>
        </div>
    </nav>

    <div class="container">
        <div class="login-container">
            <h2 class="text-center mb-4">
                <i class="fas fa-sign-in-alt"></i> Вход в систему
            </h2>
            
            <?php if ($hasSelectedService): ?>
                <div class="hero-info">
                    <h5><i class="fas fa-calendar-check"></i> Запись на услугу</h5>
                    <p class="mb-0">Для бронирования выбранной услуги необходимо авторизоваться</p>
                </div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['flash']['success'])): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i> <?= htmlspecialchars($_SESSION['flash']['success']) ?>
                </div>
                <?php unset($_SESSION['flash']['success']); ?>
            <?php endif; ?>
            
            <form method="POST">
                <input type="hidden" name="redirect" value="<?= htmlspecialchars($redirect) ?>">
                
                <div class="mb-3">
                    <label for="email" class="form-label">
                        <i class="fas fa-envelope"></i> Email
                    </label>
                    <input type="email" class="form-control" id="email" name="email" required
                           placeholder="Введите ваш email">
                </div>
                
                <div class="mb-3">
                    <label for="password" class="form-label">
                        <i class="fas fa-lock"></i> Пароль
                    </label>
                    <input type="password" class="form-control" id="password" name="password" required
                           placeholder="Введите ваш пароль">
                </div>
                
                <div class="mb-3 form-check">
                    <input type="checkbox" class="form-check-input" id="remember" name="remember">
                    <label class="form-check-label" for="remember">
                        Запомнить меня
                    </label>
                </div>
                
                <div class="d-grid gap-2">
                    <button type="submit" class="btn btn-primary btn-lg">
                        <i class="fas fa-sign-in-alt"></i> Войти
                    </button>
                    
                    <div class="text-center mt-3">
                        <p class="mb-1">
                            <a href="register.php<?= $redirect ? '?redirect=' . urlencode($redirect) : '' ?>"
                               class="text-decoration-none">
                                <i class="fas fa-user-plus"></i> Нет аккаунта? Зарегистрироваться
                            </a>
                        </p>
                        <p class="mb-0">
                            <a href="forgot-password.php" class="text-decoration-none">
                                <i class="fas fa-question-circle"></i> Забыли пароль?
                            </a>
                        </p>
                    </div>
                </div>
            </form>
            
            <?php if ($hasSelectedService): ?>
                <div class="alert alert-info mt-4">
                    <h6><i class="fas fa-info-circle"></i> Что будет после входа?</h6>
                    <p class="mb-0">После успешного входа вы будете перенаправлены на страницу с выбранной услугой, где сможете завершить бронирование.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Автофокус на поле email
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('email').focus();
        });
        
        // Показать/скрыть пароль (опционально)
        const passwordInput = document.getElementById('password');
        const togglePassword = document.createElement('span');
        togglePassword.innerHTML = '<i class="fas fa-eye"></i>';
        togglePassword.style.cursor = 'pointer';
        togglePassword.style.position = 'absolute';
        togglePassword.style.right = '10px';
        togglePassword.style.top = '50%';
        togglePassword.style.transform = 'translateY(-50%)';
        togglePassword.style.color = '#666';
        
        // Добавляем кнопку показа пароля
        passwordInput.parentElement.style.position = 'relative';
        passwordInput.parentElement.appendChild(togglePassword);
        
        togglePassword.addEventListener('click', function() {
            const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
            passwordInput.setAttribute('type', type);
            this.innerHTML = type === 'password' ? '<i class="fas fa-eye"></i>' : '<i class="fas fa-eye-slash"></i>';
        });
    </script>
</body>
</html>