<?php
require_once '../../config/constants.php';
require_once '../../autoload.php';

$session = new Session();
if (!$session->isLoggedIn() || $session->getUserRole() !== 'client') {
    header('Location: /login.php');
    exit;
}

$profileId = $session->getProfileId();
$db = Database::getInstance();

// Обработка подтверждения записи
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm'])) {
    $bookingId = $_POST['booking_id'] ?? 0;
    
    if ($bookingId > 0) {
        // Проверяем, что запись принадлежит текущему клиенту
        $checkSql = "SELECT id FROM Books WHERE id = ? AND client_id = ? AND status = 'pending'";
        $checkResult = $db->fetchOne($checkSql, [$bookingId, $profileId]);
        
        if ($checkResult) {
            // Обновляем статус на confirmed
            $updateSql = "UPDATE Books SET status = 'confirmed' WHERE id = ?";
            if ($db->query($updateSql, [$bookingId])) {
                $_SESSION['success_message'] = 'Запись успешно подтверждена';
            } else {
                $_SESSION['error_message'] = 'Ошибка при подтверждении записи';
            }
        } else {
            $_SESSION['error_message'] = 'Запись не найдена или недоступна для подтверждения';
        }
        
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit;
    }
}

// Обработка отмены записи
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel'])) {
    $bookingId = $_POST['booking_id'] ?? 0;
    $reason = $_POST['reason'] ?? '';
    
    if ($bookingId > 0) {
        // Проверяем, что запись принадлежит текущему клиенту и имеет допустимый статус
        $checkSql = "SELECT id FROM Books WHERE id = ? AND client_id = ? AND status IN ('pending', 'confirmed')";
        $checkResult = $db->fetchOne($checkSql, [$bookingId, $profileId]);
        
        if ($checkResult) {
            // Обновляем статус на cancelled
            $updateSql = "UPDATE Books SET status = 'cancelled', cancel_reason = ? WHERE id = ?";
            if ($db->query($updateSql, [$reason, $bookingId])) {
                $_SESSION['success_message'] = 'Запись успешно отменена';
            } else {
                $_SESSION['error_message'] = 'Ошибка при отмене записи';
            }
        } else {
            $_SESSION['error_message'] = 'Запись не найдена или недоступна для отмены';
        }
        
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit;
    }
}

// Получаем данные клиента
$sql = "SELECT c.*, u.email FROM Clients c 
        JOIN Users u ON c.user_id = u.id 
        WHERE c.id = ?";
$profile = $db->fetchOne($sql, [$profileId]);

// Получаем активные записи
$bookingModel = new Booking();
$bookings = $bookingModel->getClientBookings($profileId);

// Проверяем сообщения
$successMessage = $_SESSION['success_message'] ?? null;
$errorMessage = $_SESSION['error_message'] ?? null;

// Очищаем сообщения из сессии
unset($_SESSION['success_message']);
unset($_SESSION['error_message']);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Личный кабинет клиента - <?= SITE_NAME ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .booking-status {
            font-size: 0.8rem;
        }
        .action-buttons {
            white-space: nowrap;
        }
        .modal-dialog-centered {
            max-width: 400px;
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
            <!-- Sidebar клиента -->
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
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 py-4">
                <h1 class="h2 mb-4">Добро пожаловать, <?= htmlspecialchars($profile['fullname']) ?>!</h1>
                
                <!-- Сообщения -->
                <?php if ($successMessage): ?>
                    <div class="alert alert-success alert-dismissible fade show mb-4" role="alert">
                        <i class="fas fa-check-circle me-2"></i>
                        <?= htmlspecialchars($successMessage) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <?php if ($errorMessage): ?>
                    <div class="alert alert-danger alert-dismissible fade show mb-4" role="alert">
                        <i class="fas fa-exclamation-circle me-2"></i>
                        <?= htmlspecialchars($errorMessage) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <!-- Приветствие -->
                <div class="row mb-4">
                    <div class="col-md-8">
                        <div class="card">
                            <div class="card-body">
                                <h5 class="card-title">Ваши данные</h5>
                                <div class="row">
                                    <div class="col-md-6">
                                        <p><strong>Email:</strong> <?= htmlspecialchars($profile['email']) ?></p>
                                        <p><strong>Телефон:</strong> <?= htmlspecialchars($profile['phone']) ?></p>
                                    </div>
                                    <div class="col-md-6">
                                        <p><strong>Предпочтительный способ связи:</strong><br>
                                            <?= 
                                                $profile['communication'] === 'phone' ? 'Телефонный звонок' :
                                                ($profile['communication'] === 'email' ? 'Email' :
                                                ($profile['communication'] === 'whatsapp' ? 'WhatsApp' : 'Telegram'))
                                            ?>
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card bg-primary text-white">
                            <div class="card-body text-center">
                                <h1 class="display-4">
                                    <?= count(array_filter($bookings, fn($b) => $b['status'] === 'pending' || $b['status'] === 'confirmed')) ?>
                                </h1>
                                <p class="lead mb-0">Активных записей</p>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Ближайшие записи -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="mb-0">Ближайшие записи</h5>
                    </div>
                    <div class="card-body">
                        <?php 
                        $upcomingBookings = array_filter($bookings, function($booking) {
                            return in_array($booking['status'], ['pending', 'confirmed', 'completed', 'cancelled']) && 
                                   strtotime($booking['schedule']) >= time();
                        });
                        
                        if (empty($upcomingBookings)): ?>
                            <div class="alert alert-info">
                                У вас нет предстоящих записей.
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Дата и время</th>
                                            <th>Косметолог</th>
                                            <th>Услуга</th>
                                            <th>Статус</th>
                                            <th>Цена</th>
                                            <th>Действия</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($upcomingBookings as $booking): 
                                            $statusInfo = [
                                                'pending' => ['text' => 'Ожидает', 'color' => 'warning'],
                                                'confirmed' => ['text' => 'Подтверждена', 'color' => 'info'],
                                                'completed' => ['text' => 'Выполнена', 'color' => 'success'],
                                                'cancelled' => ['text' => 'Отменена', 'color' => 'secondary']
                                            ];
                                            $status = $statusInfo[$booking['status']] ?? $statusInfo['pending'];
                                            
                                            // Проверяем, можно ли отменить запись
                                            $canCancel = in_array($booking['status'], ['pending', 'confirmed']);
                                            $canConfirm = $booking['status'] === 'pending';
                                            $isCancelled = $booking['status'] === 'cancelled';
                                            $isCompleted = $booking['status'] === 'completed';
                                        ?>
                                            <tr>
                                                <td>
                                                    <strong><?= date('d.m.Y', strtotime($booking['schedule'])) ?></strong><br>
                                                    <?= date('H:i', strtotime($booking['schedule'])) ?>
                                                </td>
                                                <td><a href="../../card.php?cosmetologist=<?= urlencode($booking['cosmetologist_slug']) ?>" 
                                                       class="text-decoration-none">
                                                        <?= htmlspecialchars($booking['cosmetologist_name']) ?>
                                                    </a></td>
                                                <td><?= htmlspecialchars($booking['service']) ?></td>
                                                <td>
                                                    <span class="badge bg-<?= $status['color'] ?> booking-status">
                                                        <?= $status['text'] ?>
                                                    </span>
                                                </td>
                                                <td><?= number_format($booking['price'], 2) ?> BYN</td>
                                                <td class="action-buttons">
                                                    <?php if (!$isCancelled && !$isCompleted): ?>
                                                        <?php if ($canConfirm): ?>
                                                            <form method="POST" class="d-inline">
                                                                <input type="hidden" name="confirm" value="1">
                                                                <input type="hidden" name="booking_id" value="<?= $booking['id'] ?>">
                                                                <button type="submit" class="btn btn-sm btn-success me-1">
                                                                    <i class="fas fa-check"></i> Подтвердить
                                                                </button>
                                                            </form>
                                                        <?php endif; ?>
                                                        
                                                        <?php if ($canCancel): ?>
                                                            <button type="button" class="btn btn-sm btn-outline-danger" 
                                                                    data-bs-toggle="modal" 
                                                                    data-bs-target="#cancelModal<?= $booking['id'] ?>">
                                                                <i class="fas fa-times"></i> Отменить
                                                            </button>
                                                        <?php endif; ?>
                                                    <?php else: ?>
                                                        <span class="text-muted">Действия недоступны</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                            
                                            <!-- Модальное окно для отмены -->
                                            <?php if ($canCancel): ?>
                                                <div class="modal fade" id="cancelModal<?= $booking['id'] ?>" tabindex="-1">
                                                    <div class="modal-dialog modal-dialog-centered">
                                                        <div class="modal-content">
                                                            <div class="modal-header">
                                                                <h5 class="modal-title">Отмена записи</h5>
                                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                            </div>
                                                            <form method="POST">
                                                                <div class="modal-body">
                                                                    <p>Вы уверены, что хотите отменить запись?</p>
                                                                    <div class="alert alert-warning">
                                                                        <i class="fas fa-exclamation-triangle me-2"></i>
                                                                        После отмены восстановить запись будет невозможно.
                                                                    </div>
                                                                    <p class="mb-2">
                                                                        <strong>Услуга:</strong> <?= htmlspecialchars($booking['service']) ?><br>
                                                                        <strong>Дата:</strong> <?= date('d.m.Y H:i', strtotime($booking['schedule'])) ?><br>
                                                                        <strong>Косметолог:</strong> <?= htmlspecialchars($booking['cosmetologist_name']) ?>
                                                                    </p>
                                                                    <div class="mb-3">
                                                                        <label for="cancel_reason<?= $booking['id'] ?>" class="form-label">Причина отмены (необязательно):</label>
                                                                        <textarea class="form-control" id="cancel_reason<?= $booking['id'] ?>" name="reason" rows="2" 
                                                                                  placeholder="Укажите причину отмены..."></textarea>
                                                                    </div>
                                                                </div>
                                                                
                                                                <div class="modal-footer">
                                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                                                                        Нет, оставить
                                                                    </button>
                                                                    <input type="hidden" name="cancel" value="1">
                                                                    <input type="hidden" name="booking_id" value="<?= $booking['id'] ?>">
                                                                    <button type="submit" class="btn btn-danger">
                                                                        Да, отменить запись
                                                                    </button>
                                                                </div>
                                                            </form>
                                                        </div>
                                                    </div>
                                                </div>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Рекомендации -->
                <div class="row">
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">Быстрые действия</h5>
                            </div>
                            <div class="card-body">
                                <div class="d-grid gap-2">
                                    <a href="history.php" class="btn  btn-primary ">
                                        <i class="fas fa-history"></i> История посещений
                                    </a>
                                    <a href="profile.php" class="btn btn-outline-primary">
                                        <i class="fas fa-user-cog"></i> Настройки профиля
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">Полезная информация</h5>
                            </div>
                            <div class="card-body">
                                <ul class="list-unstyled">
                                    <li class="mb-2">
                                        <i class="fas fa-check text-success me-2"></i>
                                        Подтверждайте записи за 24 часа до визита
                                    </li>
                                    <li class="mb-2">
                                        <i class="fas fa-check text-success me-2"></i>
                                        Отменяйте записи не менее чем за 4 часа
                                    </li>
                                    <li class="mb-2">
                                        <i class="fas fa-check text-success me-2"></i>
                                        Оставляйте отзывы после процедур
                                    </li>
                                    <li>
                                        <i class="fas fa-check text-success me-2"></i>
                                        Сохраняйте контакты косметологов
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Автоматическое скрытие сообщений через 5 секунд
        document.addEventListener('DOMContentLoaded', function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                setTimeout(() => {
                    const bsAlert = new bootstrap.Alert(alert);
                    bsAlert.close();
                }, 5000);
            });
            
            // Обработка подтверждения отмены через форму
            document.querySelectorAll('form[onsubmit]').forEach(form => {
                form.addEventListener('submit', function(e) {
                    if (!confirm('Вы уверены, что хотите отменить запись?')) {
                        e.preventDefault();
                    }
                });
            });
        });
    </script>
</body>
</html>