<?php
require_once 'config/constants.php';
require_once 'config/database.php';

$session = new Session();

$token = $_GET['token'] ?? '';

if (empty($token)) {
    header('Location: /');
    exit;
}

$auth = new Auth();
$result = $auth->verifyEmail($token);

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Верификация - <?= SITE_NAME ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-5">
        <div class="row justify-content-center">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-body text-center p-5">
                        <?php if ($result['success']): ?>
                            <i class="fas fa-check-circle fa-5x text-success mb-4"></i>
                            <h2>Email подтвержден!</h2>
                            <p class="lead">Ваш email был успешно подтвержден.</p>
                            <a href="login.php" class="btn btn-primary btn-lg">Войти в систему</a>
                        <?php else: ?>
                            <i class="fas fa-times-circle fa-5x text-danger mb-4"></i>
                            <h2>Ошибка верификации</h2>
                            <p class="lead"><?= htmlspecialchars($result['error']) ?></p>
                            <a href="register.php" class="btn btn-secondary">Зарегистрироваться</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>