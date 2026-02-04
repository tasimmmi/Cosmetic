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

$bookingModel = new Booking();
$history = $bookingModel->getClientBookings($profileId);

// Статистика (исправленный запрос)
$stmt = $conn->prepare("SELECT 
                        COUNT(CASE WHEN b.status = 'completed' THEN 1 END) as completed,
                        COUNT(CASE WHEN b.status = 'cancelled' THEN 1 END) as cancelled,
                        SUM(CASE WHEN b.status = 'completed' THEN s.price ELSE 0 END) as total_spent
                        FROM Books b
                        JOIN Services s ON b.service_id = s.id
                        WHERE b.client_id = ?");
$stmt->bind_param("i", $profileId);
$stmt->execute();
$stats = $stmt->get_result()->fetch_assoc();

$conn->close();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>История посещений - <?= SITE_NAME ?></title>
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

    <div class="container-fluid">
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
                <h2 class="mb-4">История посещений</h2>
                
                <!-- Статистика -->
                <div class="row mb-4">
                    <div class="col-md-4">
                        <div class="card bg-success text-white">
                            <div class="card-body text-center">
                                <h4><?= $stats['completed'] ?? 0 ?></h4>
                                <p class="mb-0">Завершенных визитов</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card bg-warning text-white">
                            <div class="card-body text-center">
                                <h4><?= $stats['cancelled'] ?? 0 ?></h4>
                                <p class="mb-0">Отмененных записей</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card bg-primary text-white">
                            <div class="card-body text-center">
                                <h4><?= number_format($stats['total_spent'] ?? 0, 2) ?> BYN</h4>
                                <p class="mb-0">Всего потрачено</p>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- История -->
                <div class="card">
                    <div class="card-body">
                        <?php if (empty($history)): ?>
                            <div class="alert alert-info">
                                У вас пока нет истории посещений.
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Дата</th>
                                            <th>Время</th>
                                            <th>Услуга</th>
                                            <th>Косметолог</th>
                                            <th>Статус</th>
                                            <th>Цена</th>
                                            <th>Комментарий</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($history as $visit): ?>
                                            <tr>
                                                <td><?= date('d.m.Y', strtotime($visit['schedule'])) ?></td>
                                                <td><?= date('H:i', strtotime($visit['schedule'])) ?></td>
                                                <td><?= htmlspecialchars($visit['service']) ?></td>
                                                <td><a href="../../card.php?cosmetologist=<?= urlencode($visit['cosmetologist_slug']) ?>" 
                                                       class="text-decoration-none">
                                                        <?= htmlspecialchars($visit['cosmetologist_name']) ?>
                                                    </a></td>
                                                <td>
                                                    <span class="badge bg-<?= 
                                                        $visit['status'] === 'completed' ? 'success' : 
                                                        ($visit['status'] === 'cancelled' ? 'secondary' : 'warning')
                                                    ?>">
                                                        <?= 
                                                            $visit['status'] === 'completed' ? 'Выполнено' :
                                                            ($visit['status'] === 'cancelled' ? 'Отменено' : 'Ожидание')
                                                        ?>
                                                    </span>
                                                </td>
                                                <td><?= number_format($visit['price'], 2) ?> BYN</td>
                                                <td><?= htmlspecialchars($visit['description'] ?? '') ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>