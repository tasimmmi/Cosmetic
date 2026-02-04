<?php
// Загружаем конфигурацию
require_once '../../config/constants.php';
require_once '../../autoload.php';

// Стартуем сессию
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Проверяем авторизацию
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'client') {
    header('Location: /login.php');
    exit;
}

$profileId = $_SESSION['profile_id'];

// Подключаемся к БД
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Получаем данные клиента
$stmt = $conn->prepare("SELECT c.*, u.email FROM Clients c 
                        JOIN Users u ON c.user_id = u.id 
                        WHERE c.id = ?");
$stmt->bind_param("i", $profileId);
$stmt->execute();
$profile = $stmt->get_result()->fetch_assoc();

// Получаем статистику
$stmt = $conn->prepare("SELECT 
                        COUNT(*) as total_bookings,
                        COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed,
                        COUNT(CASE WHEN status = 'cancelled' THEN 1 END) as cancelled
                        FROM Books WHERE client_id = ?");
$stmt->bind_param("i", $profileId);
$stmt->execute();
$stats = $stmt->get_result()->fetch_assoc();

$conn->close();

// Обработка обновления профиля
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    
    $stmt = $conn->prepare("UPDATE Clients SET 
                            fullname = ?, 
                            phone = ?, 
                            communication = ? 
                            WHERE id = ?");
    $stmt->bind_param("sssi", 
        $_POST['fullname'],
        $_POST['phone'],
        $_POST['communication'],
        $profileId
    );
    
    if ($stmt->execute()) {
        $success = "Профиль успешно обновлен!";
        // Обновляем данные в переменной
        $profile['fullname'] = $_POST['fullname'];
        $profile['phone'] = $_POST['phone'];
        $profile['communication'] = $_POST['communication'];
    } else {
        $error = "Ошибка при обновлении профиля: " . $conn->error;
    }
    
    $conn->close();
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Настройки профиля - <?= SITE_NAME ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm">
        <div class="container">
            <a class="navbar-brand fw-bold text-primary" href="/">
                <i class="fas fa-spa me-2"></i><?= SITE_NAME ?>
            </a>
            <div class="navbar-nav ms-auto">
                <span class="nav-link text-dark">
                    <i class="fas fa-user me-1"></i>
                    <?= htmlspecialchars($profile['fullname']) ?>
                </span>
                <a class="nav-link" href="/logout.php">
                    <i class="fas fa-sign-out-alt me-1"></i>Выход
                </a>
            </div>
        </div>
    </nav>

    <div class="container-fluid mt-4">
        <div class="row">
            <!-- Sidebar -->
            <nav class="col-md-2 d-md-block bg-light sidebar">
                <div class="position-sticky pt-3">
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link active" href="dashboard.php">
                                <i class="fas fa-tachometer-alt"></i> Дашборд
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="history.php">
                                <i class="fas fa-history"></i> История посещений
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="profile.php">
                                <i class="fas fa-user-cog"></i> Настройки профиля
                            </a>
                        </li>
                    </ul>
                </div>
            </nav>
            <!-- Main content -->
            <div class="col-md-9">
                <h2 class="mb-4">Настройки профиля</h2>
                
                <?php if (isset($success)): ?>
                    <div class="alert alert-success"><?= $success ?></div>
                <?php endif; ?>
                
                <?php if (isset($error)): ?>
                    <div class="alert alert-danger"><?= $error ?></div>
                <?php endif; ?>
                
                <div class="row">
                    <div class="col-md-8">
                        <div class="card mb-4">
                            <div class="card-header">
                                <h5 class="mb-0">Основная информация</h5>
                            </div>
                            <div class="card-body">
                                <form method="POST">
                                    <div class="row mb-3">
                                        <div class="col-md-6">
                                            <label for="fullname" class="form-label">ФИО *</label>
                                            <input type="text" class="form-control" id="fullname" name="fullname" 
                                                   value="<?= htmlspecialchars($profile['fullname']) ?>" required>
                                        </div>
                                        <div class="col-md-6">
                                            <label for="email" class="form-label">Email</label>
                                            <input type="email" class="form-control" id="email" 
                                                   value="<?= htmlspecialchars($profile['email']) ?>" disabled>
                                            <small class="text-muted">Email нельзя изменить</small>
                                        </div>
                                    </div>
                                    
                                    <div class="row mb-3">
                                        <div class="col-md-6">
                                            <label for="phone" class="form-label">Телефон *</label>
                                            <input type="tel" class="form-control" id="phone" name="phone" 
                                                   value="<?= htmlspecialchars($profile['phone']) ?>" required>
                                        </div>
                                        <div class="col-md-6">
                                            <label for="communication" class="form-label">Предпочтительный способ связи</label>
                                            <select class="form-select" id="communication" name="communication">
                                                <option value="phone" <?= $profile['communication'] === 'phone' ? 'selected' : '' ?>>Телефонный звонок</option>
                                                <option value="whatsapp" <?= $profile['communication'] === 'whatsapp' ? 'selected' : '' ?>>WhatsApp</option>
                                                <option value="telegram" <?= $profile['communication'] === 'telegram' ? 'selected' : '' ?>>Telegram</option>
                                                <option value="email" <?= $profile['communication'] === 'email' ? 'selected' : '' ?>>Email</option>
                                            </select>
                                        </div>
                                    </div>
                                    
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-save"></i> Сохранить изменения
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-md-4">
                        <div class="card mb-4">
                            <div class="card-header">
                                <h5 class="mb-0">Статистика</h5>
                            </div>
                            <div class="card-body">
                                <ul class="list-group list-group-flush">
                                    <li class="list-group-item d-flex justify-content-between align-items-center">
                                        Всего записей
                                        <span class="badge bg-primary rounded-pill"><?= $stats['total_bookings'] ?? 0 ?></span>
                                    </li>
                                    <li class="list-group-item d-flex justify-content-between align-items-center">
                                        Завершено
                                        <span class="badge bg-success rounded-pill"><?= $stats['completed'] ?? 0 ?></span>
                                    </li>
                                    <li class="list-group-item d-flex justify-content-between align-items-center">
                                        Отменено
                                        <span class="badge bg-secondary rounded-pill"><?= $stats['cancelled'] ?? 0 ?></span>
                                    </li>
                                    <li class="list-group-item d-flex justify-content-between align-items-center">
                                        В процессе
                                        <span class="badge bg-warning rounded-pill">
                                            <?= ($stats['total_bookings'] ?? 0) - ($stats['completed'] ?? 0) - ($stats['cancelled'] ?? 0) ?>
                                        </span>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>