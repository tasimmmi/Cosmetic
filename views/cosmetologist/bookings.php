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
$clientModel = new Client();
$serviceModel = new Service();

// Фильтр по статусу
$status = $_GET['status'] ?? 'all';
$showNewForm = isset($_GET['new']) ? true : false;
$statusFilter = $status === 'all' ? '' : "AND b.status = '$status'";

// Получаем клиентов и услуги для формы
$clients = $clientModel->getCosmetologistClients($profileId);
$services = $serviceModel->getCosmetologistServices($profileId);

// Обработка действий
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Создание нового клиента и/или записи
    if (isset($_POST['create_booking'])) {
        $clientId = $_POST['client_id'];
        $newClientName = $_POST['new_client_name'] ?? '';
        $newClientPhone = $_POST['new_client_phone'] ?? '';
        $newClientCommunication = $_POST['new_client_communication'] ?? 'phone';
        $serviceId = $_POST['service_id'];
        $bookingDate = $_POST['booking_date'];
        $bookingTime = $_POST['booking_time'];
        $description = $_POST['description'] ?? '';
        
        // Если выбран "Новый клиент", создаем его
        if ($clientId === 'new' && !empty($newClientName) && !empty($newClientPhone)) {
            // Создаем нового клиента
            $clientData = [
                'creator_id' => $profileId,
                'fullname' => $newClientName,
                'phone' => $newClientPhone,
                'communication' => $newClientCommunication
            ];
            
            try {
                $newClientId = $clientModel->create($clientData);
                if ($newClientId) {
                    $clientId = $newClientId;
                    $_SESSION['success_message'] = 'Новый клиент создан и запись добавлена';
                } else {
                    $_SESSION['error_message'] = 'Ошибка при создании клиента';
                    header('Location: bookings.php?new=true' . ($status !== 'all' ? "&status=$status" : ''));
                    exit;
                }
            } catch (Exception $e) {
                $_SESSION['error_message'] = 'Ошибка при создании клиента: ' . $e->getMessage();
                header('Location: bookings.php?new=true' . ($status !== 'all' ? "&status=$status" : ''));
                exit;
            }
        }
        
        // Создаем запись
        if ($clientId && $clientId !== 'new') {
            // Собираем полную дату и время
            $schedule = $bookingDate . ' ' . $bookingTime . ':00';
            
            // Подготавливаем данные для метода create
            $bookingData = [
                'cosmetologist_id' => $profileId,
                'service_id' => $serviceId,
                'client_id' => $clientId,
                'schedule' => $schedule,
                'description' => $description
            ];
            
            // Создаем запись
            try {
                $result = $bookingModel->create($bookingData);
                
                if ($result) {
                    $_SESSION['success_message'] = isset($_SESSION['success_message']) 
                        ? $_SESSION['success_message'] 
                        : 'Запись успешно создана';
                } else {
                    $_SESSION['error_message'] = 'Ошибка при создании записи';
                }
            } catch (Exception $e) {
                $_SESSION['error_message'] = 'Ошибка: ' . $e->getMessage();
            }
        }
        
        header('Location: bookings.php' . ($status !== 'all' ? "?status=$status" : ''));
        exit;
    }
    
    // Действия с существующими записями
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
    
    header('Location: bookings.php' . ($status !== 'all' ? "?status=$status" : ''));
    exit;
}

}

// Получаем записи с использованием представления
$bookings = $bookingModel->getBookings($profileId, $status);

// Статистика
$stats = $db->fetchOne(
    "SELECT 
        COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending,
        COUNT(CASE WHEN status = 'confirmed' THEN 1 END) as confirmed,
        COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed,
        COUNT(CASE WHEN status = 'cancelled' THEN 1 END) as cancelled
     FROM Books WHERE cosmetologist_id = ?",
    [$profileId]
);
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
            transition: transform 0.2s;
            border: none;
            border-radius: 8px;
            padding: 15px;
            height: 120px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            text-align: center;
        }
        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
        }
        .booking-form {
            background: #f8faff;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 20px;
            border: 1px solid #e6efff;
        }
        .form-label {
            font-size: 0.9rem;
            font-weight: 600;
            color: #444;
            margin-bottom: 5px;
        }
        .client-select {
            max-height: 200px;
            overflow-y: auto;
        }
        .status-badge {
            font-size: 0.85rem;
            padding: 4px 10px;
            font-weight: 500;
        }
        .action-buttons {
            display: flex;
            gap: 5px;
        }
        .btn-sm {
            padding: 4px 8px;
            font-size: 0.85rem;
        }
        .new-booking-btn {
            border-radius: 20px;
            padding: 6px 15px;
        }
        .booking-row {
            transition: background-color 0.2s;
        }
        .booking-row:hover {
            background-color: #f8f9fa;
        }
        .compact-header {
            padding-bottom: 15px;
            margin-bottom: 15px;
            border-bottom: 1px solid #eee;
        }
        .new-client-fields {
            background: #e8f4fd;
            border-radius: 6px;
            padding: 15px;
            margin-top: 10px;
            border: 1px solid #cce7ff;
            display: none;
        }
        .new-client-fields.show {
            display: block;
        }
        .communication-options {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 5px;
        }
        .communication-option {
            flex: 1;
            min-width: 120px;
        }
        .communication-option input[type="radio"] {
            display: none;
        }
        .communication-option label {
            display: block;
            padding: 8px 12px;
            background: #f8f9fa;
            border: 1px solid #dee2e6;
            border-radius: 6px;
            text-align: center;
            cursor: pointer;
            transition: all 0.2s;
            font-size: 0.85rem;
        }
        .communication-option input[type="radio"]:checked + label {
            background: #0d6efd;
            color: white;
            border-color: #0d6efd;
        }
        .communication-option label:hover {
            background: #e9ecef;
        }
    </style>
</head>
<body>
    <?php include '../layouts/header.php'; ?>
    
    <div class="container-fluid">
        <div class="row">
            <?php include '../layouts/sidebar.php'; ?>
            
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 py-4">
                <div class="d-flex justify-content-between align-items-center compact-header">
                    <h1 class="h3 mb-0 fw-bold">Записи клиентов</h1>
                    <div>
                        <?php if ($showNewForm): ?>
                            <a href="bookings.php<?= $status !== 'all' ? "?status=$status" : '' ?>" 
                               class="btn btn-outline-secondary btn-sm">
                                <i class="fas fa-times"></i> Отмена
                            </a>
                        <?php else: ?>
                            <a href="bookings.php?new=true<?= $status !== 'all' ? "&status=$status" : '' ?>" 
                               class="btn btn-primary new-booking-btn">
                                <i class="fas fa-plus-circle me-1"></i> Новая запись
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Форма новой записи -->
                <?php if ($showNewForm): ?>
                    <div class="booking-form">
                        <h5 class="mb-4"><i class="fas fa-plus-circle me-2 text-success"></i>Новая запись</h5>
                        
                        <form method="POST" action="" id="bookingForm">
                            <input type="hidden" name="create_booking" value="1">
                            
                            <div class="row g-3">
                                <!-- Выбор клиента -->
                                <div class="col-md-6">
                                    <label class="form-label">Клиент</label>
                                    <select class="form-select form-select-sm" name="client_id" id="clientSelect" required>
                                        <option value="">Выберите клиента...</option>
                                        <option value="new">➕ Новый клиент</option>
                                        <?php foreach ($clients as $client): ?>
                                            <option value="<?= $client['client_id'] ?>">
                                                <?= htmlspecialchars($client['fullname']) ?> 
                                                (<?= htmlspecialchars($client['phone']) ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    
                                    <!-- Поля для нового клиента -->
                                    <div class="new-client-fields" id="newClientFields">
                                        <div class="mb-3">
                                            <label class="form-label small fw-bold">ФИО клиента</label>
                                            <input type="text" 
                                                   class="form-control form-control-sm" 
                                                   name="new_client_name" 
                                                   id="newClientName"
                                                   placeholder="Иванов Иван Иванович">
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label class="form-label small fw-bold">Телефон</label>
                                            <input type="tel" 
                                                   class="form-control form-control-sm" 
                                                   name="new_client_phone" 
                                                   id="newClientPhone"
                                                   placeholder="+375 (29) 123-45-67">
                                        </div>
                                        
                                        <div class="mb-0">
                                            <label class="form-label small fw-bold">Предпочитаемый способ связи</label>
                                            <div class="communication-options">
                                                <div class="communication-option">
                                                    <input type="radio" id="commPhone" name="new_client_communication" value="phone" checked>
                                                    <label for="commPhone"><i class="fas fa-phone me-1"></i>Телефон</label>
                                                </div>
                                                <div class="communication-option">
                                                    <input type="radio" id="commWhatsapp" name="new_client_communication" value="whatsapp">
                                                    <label for="commWhatsapp"><i class="fab fa-whatsapp me-1"></i>WhatsApp</label>
                                                </div>
                                                <div class="communication-option">
                                                    <input type="radio" id="commTelegram" name="new_client_communication" value="telegram">
                                                    <label for="commTelegram"><i class="fab fa-telegram me-1"></i>Telegram</label>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Выбор услуги -->
                                <div class="col-md-6">
                                    <label class="form-label">Услуга</label>
                                    <select class="form-select form-select-sm" name="service_id" id="serviceSelect" required>
                                        <option value="">Выберите услугу...</option>
                                        <?php foreach ($services as $service): ?>
                                            <option value="<?= $service['id'] ?>" data-price="<?= $service['price'] ?>">
                                                <?= htmlspecialchars($service['service']) ?> 
                                                (<?= number_format($service['price'], 0) ?> руб, 
                                                <?= $service['duration'] ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                
                                <!-- Дата и время -->
                                <div class="col-md-3">
                                    <label class="form-label">Дата</label>
                                    <input type="date" 
                                           class="form-control form-control-sm" 
                                           name="booking_date" 
                                           id="bookingDate"
                                           value="<?= date('Y-m-d') ?>"
                                           min="<?= date('Y-m-d') ?>"
                                           required>
                                </div>
                                
                                <div class="col-md-3">
                                    <label class="form-label">Время</label>
                                    <input type="time" 
                                           class="form-control form-control-sm" 
                                           name="booking_time" 
                                           id="bookingTime"
                                           value="<?= date('H:00', strtotime('+1 hour')) ?>"
                                           required>
                                </div>
                                
                                <!-- Примечание -->
                                <div class="col-12">
                                    <label class="form-label">Примечание</label>
                                    <textarea class="form-control form-control-sm" 
                                              name="description" 
                                              rows="2" 
                                              placeholder="Дополнительная информация..."></textarea>
                                </div>
                                
                                <!-- Кнопки -->
                                <div class="col-12">
                                    <div class="d-flex justify-content-end gap-2">
                                        <a href="bookings.php<?= $status !== 'all' ? "?status=$status" : '' ?>" 
                                           class="btn btn-outline-secondary btn-sm">
                                            Отмена
                                        </a>
                                        <button type="submit" class="btn btn-success btn-sm" id="submitBtn">
                                            <i class="fas fa-save me-1"></i> Создать запись
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>
                
                <!-- Статистика -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="stat-card bg-warning text-white">
                            <h4><?= $stats['pending'] ?? 0 ?></h4>
                            <p class="mb-0">Ожидают подтверждения</p>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-card bg-info text-white">
                            <h4><?= $stats['confirmed'] ?? 0 ?></h4>
                            <p class="mb-0">Подтверждены</p>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-card bg-success text-white">
                            <h4><?= $stats['completed'] ?? 0 ?></h4>
                            <p class="mb-0">Выполнены</p>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-card bg-secondary text-white">
                            <h4><?= $stats['cancelled'] ?? 0 ?></h4>
                            <p class="mb-0">Отменены</p>
                        </div>
                    </div>
                </div>
                
                <!-- Фильтры -->
                <div class="card mb-4">
                    <div class="card-body">
                        <div class="btn-group" role="group">
                            <a href="bookings.php" class="btn btn-outline-primary <?= $status === 'all' ? 'active' : '' ?>">
                                Все записи
                            </a>
                            <a href="bookings.php?status=pending" class="btn btn-outline-warning <?= $status === 'pending' ? 'active' : '' ?>">
                                Ожидают
                            </a>
                            <a href="bookings.php?status=confirmed" class="btn btn-outline-info <?= $status === 'confirmed' ? 'active' : '' ?>">
                                Подтверждены
                            </a>
                            <a href="bookings.php?status=completed" class="btn btn-outline-success <?= $status === 'completed' ? 'active' : '' ?>">
                                Выполнены
                            </a>
                            <a href="bookings.php?status=cancelled" class="btn btn-outline-secondary <?= $status === 'cancelled' ? 'active' : '' ?>">
                                Отменены
                            </a>
                        </div>
                    </div>
                </div>
                
                <!-- Список записей -->
                <div class="card">
                    <div class="card-body">
                        <?php if (empty($bookings)): ?>
                            <div class="text-center py-4">
                                <i class="fas fa-calendar-times text-muted mb-3" style="font-size: 2rem;"></i>
                                <p class="text-muted mb-0">Записей не найдено</p>
                                <?php if (!$showNewForm): ?>
                                    <a href="bookings.php?new=true<?= $status !== 'all' ? "&status=$status" : '' ?>" 
                                       class="btn btn-primary mt-3">
                                        <i class="fas fa-plus-circle me-1"></i> Создать первую запись
                                    </a>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Дата и время</th>
                                            <th>Клиент</th>
                                            <th>Услуга</th>
                                            <th>Цена</th>
                                            <th>Статус</th>
                                            <th>Контакты</th>
                                            <th>Действия</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($bookings as $booking): ?>
                                            <tr class="booking-row">
                                                <td>
                                                    <strong><?= date('d.m.Y', strtotime($booking['booking_date'])) ?></strong><br>
                                                    <small class="text-muted"><?= date('H:i', strtotime($booking['booking_time'])) ?></small>
                                                </td>
                                                <td>
                                                    <strong><?= htmlspecialchars($booking['client_name']) ?></strong><br>
                                                    <small class="text-muted">ID: <?= $booking['client_id'] ?></small>
                                                </td>
                                                <td>
                                                    <?= htmlspecialchars($booking['service']) ?><br>
                                                    <?php if (!empty($booking['service_description'])): ?>
                                                        <small class="text-muted"><?= htmlspecialchars(substr($booking['service_description'], 0, 30)) ?>...</small>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <strong><?= number_format($booking['price'] ?? 0, 0) ?> руб</strong>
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
                                                    $statusNames = [
                                                        'pending' => 'ожидает',
                                                        'confirmed' => 'подтверждено',
                                                        'completed' => 'выполнено',
                                                        'cancelled' => 'отменено'
                                                    ];
                                                    $statusName = $statusNames[$booking['booking_status']] ?? $booking['booking_status'];
                                                    ?>
                                                    <span class="badge status-badge bg-<?= $color ?>">
                                                        <?= $statusName ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <small>
                                                        <i class="fas fa-phone fa-xs me-1"></i><?= htmlspecialchars($booking['client_phone']) ?><br>
                                                        <i class="fas fa-comment fa-xs me-1"></i><?= $booking['client_preferred_contact'] ?>
                                                    </small>
                                                </td>
                                                <td>
                                                    <div class="action-buttons">
                                                        <?php if ($booking['booking_status'] === 'pending'): ?>
                                                            <form method="POST" style="display:inline;">
                                                                <input type="hidden" name="confirm_booking" value="1">
                                                                <input type="hidden" name="booking_id" value="<?= $booking['booking_id'] ?>">
                                                                <button type="submit" class="btn btn-success btn-sm" title="Подтвердить">
                                                                    <i class="fas fa-check"></i>
                                                                </button>
                                                            </form>
                                                            <form method="POST" style="display:inline;">
                                                                <input type="hidden" name="cancel_booking" value="1">
                                                                <input type="hidden" name="booking_id" value="<?= $booking['booking_id'] ?>">
                                                                <button type="submit" class="btn btn-danger btn-sm" title="Отменить">
                                                                    <i class="fas fa-times"></i>
                                                                </button>
                                                            </form>
                                                        <?php elseif ($booking['booking_status'] === 'confirmed'): ?>
                                                            <form method="POST" style="display:inline;">
                                                                <input type="hidden" name="complete_booking" value="1">
                                                                <input type="hidden" name="booking_id" value="<?= $booking['booking_id'] ?>">
                                                                <button type="submit" class="btn btn-success btn-sm" title="Завершить">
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
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Элементы формы
            const clientSelect = document.getElementById('clientSelect');
            const newClientFields = document.getElementById('newClientFields');
            const newClientName = document.getElementById('newClientName');
            const newClientPhone = document.getElementById('newClientPhone');
            const bookingForm = document.getElementById('bookingForm');
            const submitBtn = document.getElementById('submitBtn');
            const bookingDate = document.getElementById('bookingDate');
            const bookingTime = document.getElementById('bookingTime');
            const serviceSelect = document.getElementById('serviceSelect');
            
            // Показать/скрыть поля нового клиента
            if (clientSelect && newClientFields) {
                clientSelect.addEventListener('change', function() {
                    if (this.value === 'new') {
                        newClientFields.classList.add('show');
                        newClientName.required = true;
                        newClientPhone.required = true;
                    } else {
                        newClientFields.classList.remove('show');
                        newClientName.required = false;
                        newClientPhone.required = false;
                    }
                });
            }
            
            // Валидация формы
            if (bookingForm) {
                bookingForm.addEventListener('submit', function(e) {
                    if (clientSelect.value === 'new') {
                        if (!newClientName.value.trim()) {
                            e.preventDefault();
                            alert('Пожалуйста, введите ФИО нового клиента');
                            newClientName.focus();
                            return false;
                        }
                        if (!newClientPhone.value.trim()) {
                            e.preventDefault();
                            alert('Пожалуйста, введите телефон нового клиента');
                            newClientPhone.focus();
                            return false;
                        }
                    }
                    
                    // Проверка услуги
                    if (!serviceSelect.value) {
                        e.preventDefault();
                        alert('Пожалуйста, выберите услугу');
                        serviceSelect.focus();
                        return false;
                    }
                    
                    // Показываем индикатор загрузки
                    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Создание...';
                    submitBtn.disabled = true;
                });
            }
            
            // Автоматическая установка времени и даты
            if (bookingDate && bookingTime) {
                const now = new Date();
                const today = new Date();
                const tomorrow = new Date(today);
                tomorrow.setDate(tomorrow.getDate() + 1);
                
                const todayStr = today.toISOString().split('T')[0];
                const tomorrowStr = tomorrow.toISOString().split('T')[0];
                
                // Если сейчас вечер (после 18:00), предлагаем завтрашний день
                if (now.getHours() >= 18) {
                    bookingDate.value = tomorrowStr;
                } else {
                    bookingDate.value = todayStr;
                }
                
                // Устанавливаем разумное время по умолчанию
                if (now.getHours() < 17) {
                    const nextHour = now.getHours() + 1;
                    bookingTime.value = (nextHour < 10 ? '0' : '') + nextHour + ':00';
                } else {
                    bookingTime.value = '09:00';
                }
            }
            
            // Маска для телефона
            if (newClientPhone) {
                newClientPhone.addEventListener('input', function(e) {
                    let x = e.target.value.replace(/\D/g, '').match(/(\d{0,3})(\d{0,2})(\d{0,3})(\d{0,2})(\d{0,2})/);
                    e.target.value = !x[2] ? x[1] : '+375' + x[9];
                });
            }
            
            // Показ уведомлений
            <?php if (isset($_SESSION['success_message'])): ?>
                showToast('success', '<?= $_SESSION['success_message'] ?>');
                <?php unset($_SESSION['success_message']); ?>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['error_message'])): ?>
                showToast('error', '<?= $_SESSION['error_message'] ?>');
                <?php unset($_SESSION['error_message']); ?>
            <?php endif; ?>
        });
        
        function showToast(type, message) {
            const toast = document.createElement('div');
            toast.className = 'position-fixed bottom-0 end-0 p-3';
            toast.style.zIndex = '1050';
            
            const bgColor = type === 'success' ? 'bg-success' : 'bg-danger';
            const icon = type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle';
            
            toast.innerHTML = `
                <div class="toast show" role="alert" aria-live="assertive" aria-atomic="true">
                    <div class="toast-header ${bgColor} text-white">
                        <strong class="me-auto"><i class="fas ${icon}"></i> ${type === 'success' ? 'Успешно' : 'Ошибка'}</strong>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="toast"></button>
                    </div>
                    <div class="toast-body">
                        ${message}
                    </div>
                </div>
            `;
            document.body.appendChild(toast);
            
            setTimeout(function() {
                toast.remove();
            }, 3000);
        }
    </script>
</body>
</html>