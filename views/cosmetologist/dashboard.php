<?php
require_once '../../config/constants.php';
require_once '../../autoload.php';

$session = new Session();
if (!$session->isLoggedIn() || $session->getUserRole() !== 'cosmetologist') {
    header('Location: /login.php');
    exit;
}

$profileId = $session->getProfileId();
$db = Database::getInstance();
$bookingModel = new Booking();

// Получаем данные косметолога для отображения в header
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
$stmt = $conn->prepare("SELECT first_name FROM Cosmetologist WHERE id = ?");
$stmt->bind_param("i", $profileId);
$stmt->execute();
$result = $stmt->get_result();
$profile = $result->fetch_assoc();
$conn->close();

// Фильтр по статусу
$status = $_GET['status'] ?? 'all';

// Обработка действий
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['confirm_booking'])) {
        $bookingModel->confirm($_POST['booking_id']);
    }
    if (isset($_POST['cancel_booking'])) {   
        $bookingModel->cancel($_POST['booking_id']);
    }
    if (isset($_POST['complete_booking'])) {
        $bookingModel->complete($_POST['booking_id']);
    }
    
    header('Location: dashboard.php' . ($status !== 'all' ? "?status=$status" : ''));
    exit;
}

// Получаем записи с использованием представления
$bookings = $bookingModel->getTodayCosmetologistBookings($profileId, $status);

// Статистика
$stats = $bookingModel->getTodayCosmetologistStatistic($profileId);

// Получаем данные косметолога
$cosmetologistModel = new Cosmetologist();
$profile = $cosmetologistModel->getById($profileId);

// Статистика через представления из БД
$todayBookings = $db->fetchAll(
    "SELECT * FROM v_today_booking_details WHERE cosmetologist_id = ?",
    [$profileId]
);

$pendingBookings = $db->fetchAll(
    "SELECT COUNT(*) as count FROM Books 
     WHERE cosmetologist_id = ? AND status = 'pending'",
    [$profileId]
);

$pendingCount = $pendingBookings[0]['count'] ?? 0;

// Ссылка на визитку
$cardUrl = $cosmetologistModel->getCardUrl($profileId);

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Записи клиентов - <?= SITE_NAME ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .stat-card {
            transition: transform 0.3s;
            border: none;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
        }
        .stat-card:hover {
            transform: translateY(-5px);
        }
        .stat-icon {
            font-size: 2.5rem;
            margin-bottom: 15px;
        }
        .card-url {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 5px;
            word-break: break-all;
        }
    </style>
</head>
<body>
    <?php include '../layouts/header.php'; ?>
    
    <div class="container-fluid">
        <div class="row">
            <?php include '../layouts/sidebar.php'; ?>
            
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 py-4">
                <h1 class="h2 mb-4">Добро пожаловать, <?= htmlspecialchars($profile['first_name']) ?>!</h1>
                
                <!-- Статистика -->
                <div class="row">
                    <div class="col-md-3">
                        <div class="stat-card bg-primary text-white">
                            <div class="stat-icon">
                                <i class="fas fa-calendar-day"></i>
                            </div>
                            <h4><?= count($todayBookings) ?></h4>
                            <p>Записей сегодня</p>
                        </div>
                    </div>
                    
                    <div class="col-md-3">
                        <div class="stat-card bg-warning text-white">
                            <div class="stat-icon">
                                <i class="fas fa-clock"></i>
                            </div>
                            <h4><?= $pendingCount ?></h4>
                            <p>Ожидают подтверждения</p>
                        </div>
                    </div>
                    
                    <div class="col-md-3">
                        <div class="stat-card bg-info text-white">
                            <div class="stat-icon">
                                <i class="fas fa-star"></i>
                            </div>
                            <h4><?= $profile['rating'] ?? 0 ?></h4>
                            <p>Рейтинг</p>
                        </div>
                    </div>
                    
                    <div class="col-md-3">
                        <div class="stat-card bg-success text-white">
                            <div class="stat-icon">
                                <i class="fas fa-link"></i>
                            </div>
                            <h4>1</h4>
                            <p>Визитка</p>
                        </div>
                    </div>
                </div>

                <!-- Ссылка на визитку
                <div class="card mt-4">
                    <div class="card-header">
                        <h5 class="mb-0">Ваша визитка для клиентов</h5>
                    </div>
                    <div class="card-body">
                        <p>Ссылка для записи клиентов. Добавьте ее в Instagram или отправляйте клиентам:</p>
                        <div class="card-url mb-3">
                            <strong><?= $cardUrl ?></strong>
                        </div>
                        <a href="<?= $cardUrl ?>" target="_blank" class="btn btn-primary">
                            <i class="fas fa-external-link-alt"></i> Открыть визитку
                        </a>
                        <a href="card.php" class="btn btn-outline-primary">
                            <i class="fas fa-cog"></i> Настроить визитку
                        </a>
                    </div>
                </div> -->

                <!-- Фильтры -->
                <div class="card mb-4">
                    <div class="card-body">
                        <div class="btn-group" role="group">
                            <a href="dashboard.php" class="btn btn-outline-primary <?= $status === 'all' ? 'active' : '' ?>">
                                Все записи
                            </a>
                            <a href="dashboard.php?status=pending" class="btn btn-outline-warning <?= $status === 'pending' ? 'active' : '' ?>">
                                Ожидают
                            </a>
                            <a href="dashboard.php?status=confirmed" class="btn btn-outline-info <?= $status === 'confirmed' ? 'active' : '' ?>">
                                Подтверждены
                            </a>
                            <a href="dashboard.php?status=completed" class="btn btn-outline-success <?= $status === 'completed' ? 'active' : '' ?>">
                                Выполнены
                            </a>
                            <a href="dashboard.php?status=cancelled" class="btn btn-outline-secondary <?= $status === 'cancelled' ? 'active' : '' ?>">
                                Отменены
                            </a>
                        </div>
                    </div>
                </div>
                
                <!-- Список записей -->
                <div class="card">
                    <div class="card-body">
                        <?php if (empty($bookings)): ?>
                            <p class="text-muted">Записей не найдено</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Дата и время</th>
                                            <th>Клиент</th>
                                            <th>Услуга</th>
                                            <th>Статус</th>
                                            <th>Контакты</th>
                                            <th>Действия</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($bookings as $booking): ?>
                                            <tr>
                                                <td>
                                                    <strong><?= date('d.m.Y', strtotime($booking['booking_date'])) ?></strong><br>
                                                    <?= date('H:i', strtotime($booking['booking_time'])) ?>
                                                </td>
                                                <td>
                                                    <strong><?= htmlspecialchars($booking['client_name']) ?></strong><br>
                                                    <small class="text-muted">ID: <?= $booking['client_id'] ?></small>
                                                </td>
                                                <td>
                                                    <?= htmlspecialchars($booking['service']) ?><br>
                                                    <small class="text-muted"><?= number_format($booking['service_price'] ?? 0, 2) ?> BYN</small>
                                                </td>
                                                <td>
                                                    <?php
                                                    $statusColors = [
                                                        'pending' => 'warning',
                                                        'confirmed' => 'info',
                                                        'completed' => 'success',
                                                        'cancelled' => 'secondary'
                                                    ];
                                                    $color = $statusColors[$booking['booking_status']] ?? 'secondary';
                                                    ?>
                                                    <span class="badge bg-<?= $color ?>">
                                                        <?= $booking['booking_status'] ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?= htmlspecialchars($booking['client_phone']) ?><br>
                                                    <small><?= $booking['client_preferred_contact'] ?></small>
                                                </td>
                                                <td>
                                                    <div class="btn-group btn-group-sm">
                                                        <?php if ($booking['booking_status'] === 'pending'): ?>
                                                            <form method="POST" style="display:inline;">
                                                                <input type="hidden" name="confirm_booking" value="1">
                                                                <input type="hidden" name="booking_id" value="<?= $booking['booking_id'] ?>">
                                                                <button type="submit" class="btn btn-success" title="Подтвердить">
                                                                    <i class="fas fa-check"></i>
                                                                </button>
                                                            </form>
                                                            <form method="POST" style="display:inline;">
                                                                <input type="hidden" name="cancel_booking" value="1">
                                                                <input type="hidden" name="booking_id" value="<?= $booking['booking_id'] ?>">
                                                                <button type="submit" class="btn btn-danger" title="Отменить">
                                                                    <i class="fas fa-times"></i>
                                                                </button>
                                                            </form>
                                                        <?php elseif ($booking['booking_status'] === 'confirmed'): ?>
                                                            <form method="POST" style="display:inline;">
                                                                <input type="hidden" name="complete_booking" value="1">
                                                                <input type="hidden" name="booking_id" value="<?= $booking['booking_id'] ?>">
                                                                <button type="submit" class="btn btn-success" title="Завершить">
                                                                    <i class="fas fa-check-double"></i>
                                                                </button>
                                                            </form>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>


