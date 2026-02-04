<?php
require_once '../../config/constants.php';
require_once '../../autoload.php';

$session = new Session();
if (!$session->isLoggedIn() || $session->getUserRole() !== 'cosmetologist') {
    header('Location: /login.php');
    exit;
}

$profileId = $session->getProfileId();
$cosmetologistModel = new Cosmetologist();

// Инициализируем переменные
$success = '';
$error = '';

// Получаем данные профиля
$profile = $cosmetologistModel->getById($profileId);

// Проверяем, что профиль найден
if (!$profile) {
    die("Профиль не найден!");
}

// Обработка обновления профиля
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Обработка обновления основной информации
    if (isset($_POST['update_profile'])) {
        $result = $cosmetologistModel->updateProfile($profileId, [
            'first_name' => $_POST['first_name'] ?? '',
            'last_name' => $_POST['last_name'] ?? '',
            'phone' => $_POST['phone'] ?? '',
            'address' => $_POST['address'] ?? ''
        ]);
        
        if ($result) {
            $success = "Профиль успешно обновлен!";
            // Обновляем данные профиля
            $profile = $cosmetologistModel->getById($profileId);
        } else {
            $error = "Ошибка при обновлении профиля";
        }
    }
}

// Функция для безопасного вывода
function safeEcho($value) {
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

// Убедимся, что все поля существуют
$profile['first_name'] = $profile['first_name'] ?? '';
$profile['last_name'] = $profile['last_name'] ?? '';
$profile['phone'] = $profile['phone'] ?? '';
$profile['email'] = $profile['email'] ?? '';
$profile['address'] = $profile['address'] ?? '';
$profile['avatar'] = $profile['avatar'] ?? ''; // Добавляем поле avatar
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Настройки профиля - <?= SITE_NAME ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .profile-avatar-container {
            width: 120px;
            height: 120px;
            margin: 0 auto 20px;
            position: relative;
        }
        .profile-avatar-circle {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            margin: 0 auto;
            border: 5px solid white;
            box-shadow: 0 4px 10px rgba(0,0,0,0.1);
        }
        .profile-avatar-circle img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .profile-avatar-circle .default-avatar {
            color: white;
            font-size: 2.5rem;
        }
        .stat-card {
            border: none;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 15px;
        }
    </style>
</head>
<body>
    <?php include '../layouts/header.php'; ?>

    <div class="container-fluid">
        <div class="row">
            <?php include '../layouts/sidebar.php'; ?>
                      
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 py-4">

                <h2 class="mb-4">Настройки профиля</h2>
                
                <?php if ($success): ?>
                    <div class="alert alert-success"><?= $success ?></div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?= $error ?></div>
                <?php endif; ?>
                
                <div class="row">
                    <div class="col-md-8">
                        <!-- Аватар и основная информация -->
                        <div class="card mb-4">
                            <div class="card-body text-center">
                                <div class="profile-avatar-container">
                                    <div class="profile-avatar-circle">
                                        <?php if (!empty($profile['avatar'])): ?>
                                            <img src="data:image/jpeg;base64,<?= base64_encode($profile['avatar']) ?>" 
                                                 alt="<?= safeEcho($profile['first_name'] . ' ' . $profile['last_name']) ?>"
                                                 class="avatar-image">
                                        <?php else: ?>
                                            <div class="default-avatar">
                                                <i class="fas fa-user"></i>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <h4><?= safeEcho($profile['first_name'] . ' ' . $profile['last_name']) ?></h4>
                                <p class="text-muted">Косметолог</p>
                            </div>
                        </div>
                        
                        <!-- Форма обновления профиля -->
                        <div class="card mb-4">
                            <div class="card-header">
                                <h5 class="mb-0">Основная информация</h5>
                            </div>
                            <div class="card-body">
                                <form method="POST">
                                    <input type="hidden" name="update_profile" value="1">
                                    
                                    <div class="row mb-3">
                                        <div class="col-md-6">
                                            <label for="first_name" class="form-label">Имя *</label>
                                            <input type="text" class="form-control" id="first_name" name="first_name" 
                                                   value="<?= safeEcho($profile['first_name']) ?>" required>
                                        </div>
                                        <div class="col-md-6">
                                            <label for="last_name" class="form-label">Фамилия *</label>
                                            <input type="text" class="form-control" id="last_name" name="last_name" 
                                                   value="<?= safeEcho($profile['last_name']) ?>" required>
                                        </div>
                                    </div>
                                    
                                    <div class="row mb-3">
                                        <div class="col-md-6">
                                            <label for="email" class="form-label">Email</label>
                                            <input type="email" class="form-control" id="email" 
                                                   value="<?= safeEcho($profile['email']) ?>" disabled>
                                            <small class="text-muted">Email нельзя изменить</small>
                                        </div>
                                        <div class="col-md-6">
                                            <label for="phone" class="form-label">Телефон *</label>
                                            <input type="tel" class="form-control" id="phone" name="phone" 
                                                   value="<?= safeEcho($profile['phone']) ?>" required>
                                        </div>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label for="address" class="form-label">Адрес</label>
                                        <textarea class="form-control" id="address" name="address" rows="2"><?= safeEcho($profile['address']) ?></textarea>
                                    </div>
                                    
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-save"></i> Сохранить изменения
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-md-4">
                        <!-- Ссылка на визитку -->
                        <div class="card mb-4">
                            <div class="card-header">
                                <h5 class="mb-0">Ваша визитка</h5>
                            </div>
                            <div class="card-body">
                                <?php
                                $slug = strtolower($profile['first_name']) . '-' . strtolower($profile['last_name']);
                                $cardUrl = SITE_URL . "/card.php?cosmetologist=" . $slug;
                                ?>
                                <p>Ссылка для клиентов:</p>
                                <div class="input-group mb-3">
                                    <input type="text" class="form-control" value="<?= $cardUrl ?>" readonly>
                                    <button class="btn btn-outline-secondary" type="button" onclick="copyToClipboard(this)">
                                        <i class="fas fa-copy"></i>
                                    </button>
                                </div>
                                <a href="<?= $cardUrl ?>" target="_blank" class="btn btn-primary w-100 mb-2">
                                    <i class="fas fa-external-link-alt"></i> Открыть визитку
                                </a>
                            </div>
                        </div>
                        <div class="card mb-4">
                            <div class="card-header">
                                <h5 class="mb-0">Советы по продвижению</h5>
                            </div>
                            <div class="card-body">
                                <ul class="list-unstyled">
                                    <li class="mb-2">
                                        <i class="fas fa-check text-success"></i>
                                        Добавьте ссылку в описание Instagram профиля
                                    </li>
                                    <li class="mb-2">
                                        <i class="fas fa-check text-success"></i>
                                        Отправляйте ссылку клиентам в мессенджерах
                                    </li>
                                    <li class="mb-2">
                                        <i class="fas fa-check text-success"></i>
                                        Разместите QR-код с ссылкой в салоне
                                    </li>
                                    <li>
                                        <i class="fas fa-check text-success"></i>
                                        Добавьте в подпись при рассылке по email
                                    </li>
                                </ul>
                            </div>
                        </div>
                                                
                        <!-- Быстрые действия -->
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">Быстрые действия</h5>
                            </div>
                            <div class="card-body">
                                <div class="d-grid gap-2">
                                    <a href="services.php" class="btn btn-outline-primary">
                                        <i class="fas fa-plus"></i> Добавить услугу
                                    </a>
                                    <a href="schedule.php" class="btn btn-outline-success">
                                        <i class="fas fa-calendar-plus"></i> Добавить расписание
                                    </a>
                                    <a href="reports.php" class="btn btn-outline-info">
                                        <i class="fas fa-chart-line"></i> Посмотреть отчеты
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script>
        function copyToClipboard(button) {
            const input = button.parentElement.querySelector('input');
            input.select();
            document.execCommand('copy');
            alert('Ссылка скопирована в буфер обмена!');
        }
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>