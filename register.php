<?php
// Загружаем конфигурацию
require_once 'config/constants.php';

// Стартуем сессию
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Если пользователь уже авторизован
if (isset($_SESSION['user_id'])) {
    header('Location: /');
    exit;
}

$role = $_GET['role'] ?? ($_POST['role'] ?? 'client');
$errors = [];

// Обработка формы регистрации
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = filter_var($_POST['email'], FILTER_SANITIZE_EMAIL);
    $password = $_POST['password'];
    $confirmPassword = $_POST['confirm_password'];
    $role = $_POST['role'];
    
    // Валидация
    if ($password !== $confirmPassword) {
        $errors[] = 'Пароли не совпадают';
    }
    
    if (strlen($password) < 6) {
        $errors[] = 'Пароль должен содержать минимум 6 символов';
    }
    
    if ($role === 'cosmetologist') {
        if (empty($_POST['first_name']) || empty($_POST['last_name'])) {
            $errors[] = 'Заполните имя и фамилию';
        }
        
        $userData = [
            'first_name' => $_POST['first_name'],
            'last_name' => $_POST['last_name'],
            'phone' => $_POST['phone'],
            'address' => $_POST['address'] ?? ''
        ];
    } else {
        if (empty($_POST['fullname'])) {
            $errors[] = 'Заполните ФИО';
        }
        
        $userData = [
            'fullname' => $_POST['fullname'],
            'phone' => $_POST['phone']
        ];
    }
    
    if (empty($errors)) {
        // Подключаемся к БД
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if ($conn->connect_error) {
            die("Connection failed: " . $conn->connect_error);
        }
        
        // Проверяем email
        $stmt = $conn->prepare("SELECT id FROM Users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        if ($stmt->get_result()->fetch_assoc()) {
            $errors[] = 'Email уже используется';
        } else {
            // Генерируем соль и хэшируем пароль
            $salt = bin2hex(random_bytes(16));
            $hashedPassword = hash('sha256', $password . $salt);
            
            // Начинаем транзакцию
            $conn->begin_transaction();
            
            try {
                // Создаем пользователя
                $stmt = $conn->prepare("INSERT INTO Users (email, password, salt) VALUES (?, ?, ?)");
                $stmt->bind_param("sss", $email, $hashedPassword, $salt);
                $stmt->execute();
                $userId = $conn->insert_id;
                
                // Создаем запись в соответствующей таблице
                if ($role === 'cosmetologist') {
                    $stmt = $conn->prepare("INSERT INTO Cosmetologist (user_id, first_name, last_name, phone, address) 
                                            VALUES (?, ?, ?, ?, ?)");
                    $stmt->bind_param("issss", $userId, 
                        $userData['first_name'], 
                        $userData['last_name'],
                        $userData['phone'],
                        $userData['address'] ?? ''
                    );
                    $stmt->execute();
                    
                    $profileId = $conn->insert_id;
                    
                    // Создаем запись для социальных сетей
                    $stmt = $conn->prepare("INSERT INTO cosmetologist_social (cosmetologist_id) VALUES (?)");
                    $stmt->bind_param("i", $profileId);
                    $stmt->execute();
                } else {
                    $stmt = $conn->prepare("INSERT INTO Clients (user_id, fullname, phone) VALUES (?, ?, ?)");
                    $stmt->bind_param("iss", $userId, $userData['fullname'], $userData['phone']);
                    $stmt->execute();
                    $profileId = $conn->insert_id;
                }
                
                // Генерируем токен верификации
                $token = bin2hex(random_bytes(32));
                $expires = date('Y-m-d H:i:s', strtotime('+24 hours'));
                
                $stmt = $conn->prepare("INSERT INTO verification_tokens (user_id, token, expires_at) VALUES (?, ?, ?)");
                $stmt->bind_param("iss", $userId, $token, $expires);
                $stmt->execute();
                
                $conn->commit();
                
                // Отправляем email (упрощенно)
                $verificationLink = SITE_URL . "/verify.php?token=" . $token;
                $subject = 'Verify your email - ' . SITE_NAME;
                $message = "Please verify your email: $verificationLink";
                mail($email, $subject, $message);
                
                $_SESSION['flash']['success'] = 'Регистрация успешна! Проверьте вашу почту для подтверждения email.';
                header('Location: login.php');
                exit;
                
            } catch (Exception $e) {
                $conn->rollback();
                $errors[] = 'Ошибка регистрации: ' . $e->getMessage();
            }
        }
        
        $conn->close();
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Регистрация - <?= SITE_NAME ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .register-container {
            max-width: 600px;
            margin: 50px auto;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        .role-badge {
            padding: 8px 15px;
            border-radius: 20px;
            font-weight: bold;
        }
        .cosmetologist-badge {
            background-color: #e3f2fd;
            color: #1976d2;
        }
        .client-badge {
            background-color: #f3e5f5;
            color: #7b1fa2;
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
        <div class="register-container">
            <h2 class="text-center mb-4">
                Регистрация 
                <span class="role-badge <?= $role === 'cosmetologist' ? 'cosmetologist-badge' : 'client-badge' ?>">
                    <?= $role === 'cosmetologist' ? 'Косметолог' : 'Клиент' ?>
                </span>
            </h2>
            
            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <?php foreach ($errors as $error): ?>
                        <div><?= htmlspecialchars($error) ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            
            <form method="POST">
                <input type="hidden" name="role" value="<?= $role ?>">
                
                <div class="mb-3">
                    <label for="email" class="form-label">Email *</label>
                    <input type="email" class="form-control" id="email" name="email" required>
                </div>
                
                <div class="row mb-3">
                    <div class="col-md-6">
                        <label for="password" class="form-label">Пароль *</label>
                        <input type="password" class="form-control" id="password" name="password" required minlength="6">
                    </div>
                    <div class="col-md-6">
                        <label for="confirm_password" class="form-label">Подтвердите пароль *</label>
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                    </div>
                </div>
                
                <?php if ($role === 'cosmetologist'): ?>
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label for="first_name" class="form-label">Имя *</label>
                            <input type="text" class="form-control" id="first_name" name="first_name" required>
                        </div>
                        <div class="col-md-6">
                            <label for="last_name" class="form-label">Фамилия *</label>
                            <input type="text" class="form-control" id="last_name" name="last_name" required>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="mb-3">
                        <label for="fullname" class="form-label">ФИО *</label>
                        <input type="text" class="form-control" id="fullname" name="fullname" required>
                    </div>
                <?php endif; ?>
                
                <div class="mb-3">
                    <label for="phone" class="form-label">Телефон *</label>
                    <input type="tel" class="form-control" id="phone" name="phone" required>
                </div>
                
                <?php if ($role === 'cosmetologist'): ?>
                    <div class="mb-3">
                        <label for="address" class="form-label">Адрес</label>
                        <input type="text" class="form-control" id="address" name="address">
                    </div>
                <?php endif; ?>
                
                <div class="d-grid gap-2">
                    <button type="submit" class="btn btn-primary btn-lg">Зарегистрироваться</button>
                    <a href="login.php" class="btn btn-link">Уже есть аккаунт? Войти</a>
                </div>
                
                <div class="text-center mt-3">
                    <small class="text-muted">
                        Регистрируясь, вы соглашаетесь с условиями использования сервиса
                    </small>
                </div>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>