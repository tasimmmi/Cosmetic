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
$clientModel = new Client();
$cosmetologistModel = new Cosmetologist();
$bookingModel = new Booking();
$serviceModel = new Service();

// Получаем данные косметолога
$profile = $cosmetologistModel->getById($profileId);

// Фильтры
$search = $_GET['search'] ?? '';
$sort = $_GET['sort'] ?? 'recent';
$showHistory = isset($_GET['history']) ? intval($_GET['history']) : 0;
$showNewBooking = isset($_GET['new_booking']) ? intval($_GET['new_booking']) : 0;

// Получаем услуги для выпадающего списка
$services = $serviceModel->getCosmetologistServices($profileId);

// Обработка создания новой записи
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_booking'])) {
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
                header('Location: clients.php?new=true' . ($showHistory ? "&history=$showHistory" : '') . ($showNewBooking ? "&new_booking=$showNewBooking" : ''));
                exit;
            }
        } catch (Exception $e) {
            $_SESSION['error_message'] = 'Ошибка при создании клиента: ' . $e->getMessage();
            header('Location: clients.php?new=true' . ($showHistory ? "&history=$showHistory" : '') . ($showNewBooking ? "&new_booking=$showNewBooking" : ''));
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
    
    header('Location: clients.php' . ($showHistory ? "?history=$showHistory" : ''));
    exit;
}

// Получаем клиентов косметолога (только его клиенты)
$clients = $clientModel->getCosmetologistClients($profileId, $search, $sort);

// Получаем статистику по клиентам
$stats = $clientModel->getClientStatistics($profileId);

// Получаем историю для раскрытого клиента
$clientHistory = [];
if ($showHistory > 0) {
    $clientHistory = $bookingModel->getClientBookingHistory($showHistory, $profileId);
}

// Получаем данные для фильтра по статусу активности
$activeClients = $db->fetchAll(
    "SELECT COUNT(DISTINCT c.id) as count 
     FROM Clients c
     WHERE (c.creator_id = ? OR c.id IN (
         SELECT DISTINCT b.client_id 
         FROM Books b 
         WHERE b.cosmetologist_id = ?
     ))
     AND c.id IN (
         SELECT DISTINCT b2.client_id
         FROM Books b2
         WHERE b2.cosmetologist_id = ?
         AND b2.schedule >= DATE_SUB(NOW(), INTERVAL 30 DAY)
         AND b2.status != 'cancelled'
     )",
    [$profileId, $profileId, $profileId]
);

$totalClients = $db->fetchAll(
    "SELECT COUNT(DISTINCT c.id) as count 
     FROM Clients c
     WHERE c.creator_id = ? OR c.id IN (
         SELECT DISTINCT b.client_id 
         FROM Books b 
         WHERE b.cosmetologist_id = ?
     )",
    [$profileId, $profileId]
);

$activeClientsCount = $activeClients[0]['count'] ?? 0;
$totalClientsCount = $totalClients[0]['count'] ?? 0;

// Перевод статусов на русский
function translateStatus($status) {
    $translations = [
        'pending' => 'ожидает',
        'confirmed' => 'подтверждено',
        'completed' => 'выполнено',
        'cancelled' => 'отменено'
    ];
    return $translations[$status] ?? $status;
}

// Перевод способов связи
function translateCommunication($comm) {
    $translations = [
        'phone' => 'телефон',
        'email' => 'email',
        'whatsapp' => 'whatsapp',
        'telegram' => 'telegram'
    ];
    return $translations[$comm] ?? $comm;
}

// Получаем данные клиента для новой записи
$clientForBooking = [];
if ($showNewBooking > 0) {
    $clientForBooking = $clientModel->getClientDetails($showNewBooking, $profileId);
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Клиенты - <?= SITE_NAME ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .stat-card {
            transition: transform 0.2s;
            border: none;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 15px;
            height: 120px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }
        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
        }
        .stat-icon {
            font-size: 2rem;
            margin-bottom: 10px;
            opacity: 0.9;
        }
        .client-avatar {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: linear-gradient(45deg, #4a6cf7, #6a8eff);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 0.9rem;
            margin-right: 10px;
            flex-shrink: 0;
        }
        .client-row {
            transition: all 0.2s;
            border-left: 3px solid transparent;
            cursor: pointer;
            padding: 10px 0;
            border-bottom: 1px solid #eee;
        }
        .client-row:hover {
            background-color: #f5f8ff;
        }
        .client-row.active {
            background-color: #f0f7ff;
            border-left-color: #4a6cf7;
        }
        .client-info {
            display: flex;
            align-items: flex-start;
        }
        .contact-badge {
            font-size: 0.7rem;
            margin-left: 6px;
            padding: 2px 6px;
        }
        .client-stats {
            display: flex;
            gap: 10px;
            margin-top: 5px;
            flex-wrap: wrap;
        }
        .client-stat-item {
            background: #f8f9fa;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 0.8rem;
            color: #555;
            white-space: nowrap;
        }
        .client-stat-item .fa {
            font-size: 0.75rem;
        }
        .history-section {
            background: #f8faff;
            border-radius: 6px;
            padding: 15px;
            margin-top: 10px;
            border: 1px solid #e6efff;
            display: none;
        }
        .history-section.show {
            display: block;
        }
        .booking-item {
            background: white;
            border-radius: 5px;
            padding: 12px;
            margin-bottom: 8px;
            border-left: 3px solid #dee2e6;
            font-size: 0.9rem;
        }
        .booking-item.completed {
            border-left-color: #28a745;
            background-color: #f8fff9;
        }
        .booking-item.confirmed {
            border-left-color: #17a2b8;
            background-color: #f8fdff;
        }
        .booking-item.pending {
            border-left-color: #ffc107;
            background-color: #fffdf5;
        }
        .booking-item.cancelled {
            border-left-color: #6c757d;
            background-color: #f8f9fa;
        }
        .status-badge {
            font-size: 0.75rem;
            padding: 3px 8px;
            font-weight: 500;
        }
        .last-visit {
            font-size: 0.8rem;
            color: #666;
        }
        .empty-state {
            text-align: center;
            padding: 30px;
            color: #777;
        }
        .empty-state i {
            font-size: 2.5rem;
            margin-bottom: 10px;
            opacity: 0.4;
        }
        .compact-header {
            padding: 15px 0;
            margin-bottom: 10px;
        }
        .search-input {
            border-radius: 20px;
            padding-left: 40px;
            font-size: 0.9rem;
        }
        .search-container {
            position: relative;
        }
        .search-icon {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #777;
            z-index: 10;
        }
        .client-name {
            font-weight: 600;
            font-size: 0.95rem;
            color: #333;
            margin-bottom: 2px;
        }
        .client-contacts {
            font-size: 0.85rem;
            color: #666;
        }
        .new-booking-btn {
            padding: 4px 10px;
            font-size: 0.85rem;
        }
        .stats-row {
            margin-bottom: 15px;
        }
        .action-buttons {
            display: flex;
            gap: 8px;
            margin-bottom: 5px;
        }
        .booking-form-section {
            background: #f8faff;
            border-radius: 6px;
            padding: 20px;
            margin-top: 10px;
            border: 1px solid #e6efff;
            display: none;
        }
        .booking-form-section.show {
            display: block;
        }
        .form-label {
            font-size: 0.85rem;
            font-weight: 600;
            color: #444;
            margin-bottom: 5px;
        }
        .form-control-sm {
            font-size: 0.9rem;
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
        .creator-badge {
            font-size: 0.7rem;
            padding: 1px 5px;
            background: #6c5ce7;
            color: white;
            border-radius: 10px;
            margin-left: 5px;
        }
    </style>
</head>
<body>
    <?php include '../layouts/header.php'; ?>
    
    <div class="container-fluid">
        <div class="row">
            <?php include '../layouts/sidebar.php'; ?>
            
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-3 py-3">
                <div class="d-flex justify-content-between align-items-center compact-header">
                    <h1 class="h4 mb-0 fw-bold">Мои клиенты</h1>
                    <div>
                        <?php if ($showHistory): ?>
                            <a href="clients.php" class="btn btn-outline-secondary btn-sm">
                                <i class="fas fa-times"></i> Закрыть историю
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Статистика -->
                <div class="row stats-row">
                    <div class="col-md-3 col-6">
                        <div class="stat-card bg-primary text-white">
                            <div class="stat-icon">
                                <i class="fas fa-users"></i>
                            </div>
                            <h5 class="mb-1"><?= $totalClientsCount ?></h5>
                            <p class="mb-0 small opacity-90">Всего клиентов</p>
                        </div>
                    </div>
                    
                    <div class="col-md-3 col-6">
                        <div class="stat-card bg-success text-white">
                            <div class="stat-icon">
                                <i class="fas fa-user-check"></i>
                            </div>
                            <h5 class="mb-1"><?= $activeClientsCount ?></h5>
                            <p class="mb-0 small opacity-90">Активные</p>
                        </div>
                    </div>
                    
                    <div class="col-md-3 col-6">
                        <div class="stat-card bg-info text-white">
                            <div class="stat-icon">
                                <i class="fas fa-calendar-alt"></i>
                            </div>
                            <h5 class="mb-1"><?= number_format($stats['avg_visits'] ?? 0, 1) ?></h5>
                            <p class="mb-0 small opacity-90">Ср. посещений</p>
                        </div>
                    </div>
                    
                    <div class="col-md-3 col-6">
                        <div class="stat-card bg-warning text-white">
                            <div class="stat-icon">
                                <i class="fas fa-ruble-sign"></i>
                            </div>
                            <h5 class="mb-1"><?= number_format($stats['avg_revenue'] ?? 0, 0) ?></h5>
                            <p class="mb-0 small opacity-90">Ср. чек (руб)</p>
                        </div>
                    </div>
                </div>

                <!-- Поиск и фильтры -->
                <div class="card border-0 shadow-sm mb-3">
                    <div class="card-body py-3">
                        <div class="row g-2 align-items-center">
                            <div class="col-md-8">
                                <div class="search-container">
                                    <i class="fas fa-search search-icon"></i>
                                    <form method="GET" class="d-flex">
                                        <input type="text" 
                                               class="form-control search-input" 
                                               name="search" 
                                               placeholder="Поиск по имени или телефону..." 
                                               value="<?= htmlspecialchars($search) ?>">
                                        <?php if ($showHistory): ?>
                                            <input type="hidden" name="history" value="<?= $showHistory ?>">
                                        <?php endif; ?>
                                        <?php if ($showNewBooking): ?>
                                            <input type="hidden" name="new_booking" value="<?= $showNewBooking ?>">
                                        <?php endif; ?>
                                    </form>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="d-flex justify-content-end">
                                    <select class="form-select form-select-sm w-auto border-0 bg-light me-2" 
                                            onchange="window.location.href='clients.php?sort='+this.value<?= $showHistory ? '&history=' . $showHistory : '' ?><?= $showNewBooking ? '&new_booking=' . $showNewBooking : '' ?>">
                                        <option value="recent" <?= $sort === 'recent' ? 'selected' : '' ?>>Новые</option>
                                        <option value="frequent" <?= $sort === 'frequent' ? 'selected' : '' ?>>Частые</option>
                                        <option value="name" <?= $sort === 'name' ? 'selected' : '' ?>>По имени</option>
                                        <option value="revenue" <?= $sort === 'revenue' ? 'selected' : '' ?>>По сумме</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Список клиентов -->
                <div class="card border-0 shadow-sm">
                    <div class="card-body p-0">
                        <?php if (empty($clients)): ?>
                            <div class="empty-state">
                                <i class="fas fa-user-friends"></i>
                                <h6 class="mt-2 mb-1">Клиенты не найдены</h6>
                                <p class="small text-muted mb-0">Измените параметры поиска</p>
                            </div>
                        <?php else: ?>
                            <div class="px-3 py-2">
                                <?php foreach ($clients as $client): ?>
                                    <div class="client-row <?= $showHistory == $client['client_id'] || $showNewBooking == $client['client_id'] ? 'active' : '' ?>" 
                                         data-client-id="<?= $client['client_id'] ?>">
                                        <div class="client-info">
                                            <div class="client-avatar">
                                                <?= mb_strtoupper(mb_substr($client['fullname'], 0, 1, 'UTF-8'), 'UTF-8') ?>
                                            </div>
                                            <div class="flex-grow-1">
                                                <div class="d-flex justify-content-between align-items-start">
                                                    <div class="flex-grow-1">
                                                        <div class="client-name">
                                                            <?= htmlspecialchars($client['fullname']) ?>
                                                            <span class="text-muted fw-normal ms-1" style="font-size: 0.8rem">#<?= $client['client_id'] ?></span>
                                                            <?php if ($client['creator_id'] == $profileId): ?>
                                                                <span class="creator-badge" title="Создан вами">мой</span>
                                                            <?php endif; ?>
                                                        </div>
                                                        <div class="client-contacts">
                                                            <span class="me-3">
                                                                <i class="fas fa-phone fa-xs me-1"></i>
                                                                <?= htmlspecialchars($client['phone']) ?>
                                                                <span class="contact-badge badge bg-light text-dark border">
                                                                    <?= translateCommunication($client['communication']) ?>
                                                                </span>
                                                            </span>
                                                            <?php if (!empty($client['email'])): ?>
                                                                <span>
                                                                    <i class="fas fa-envelope fa-xs me-1"></i>
                                                                    <?= htmlspecialchars($client['email']) ?>
                                                                </span>
                                                            <?php endif; ?>
                                                        </div>
                                                        <div class="client-stats">
                                                            <span class="client-stat-item">
                                                                <i class="fas fa-calendar-alt me-1"></i>
                                                                <?= $client['visit_count'] ?> визитов
                                                            </span>
                                                            <span class="client-stat-item">
                                                                <i class="fas fa-coins me-1"></i>
                                                                <?= number_format($client['total_spent'], 0) ?> руб
                                                            </span>
                                                            <span class="client-stat-item <?= $client['is_active'] ? 'bg-success text-white' : 'bg-light text-dark border' ?>">
                                                                <i class="fas fa-circle fa-xs me-1"></i>
                                                                <?= $client['is_active'] ? 'Активен' : 'Неактивен' ?>
                                                            </span>
                                                        </div>
                                                    </div>
                                                    <div class="d-flex flex-column align-items-end ms-2">
                                                        <div class="action-buttons">
                                                            <a href="clients.php?new_booking=<?= $client['client_id'] ?><?= $showHistory ? '&history=' . $showHistory : '' ?>" 
                                                               class="btn btn-success btn-sm new-booking-btn"
                                                               title="Создать новую запись">
                                                                <i class="fas fa-plus-circle"></i> Запись
                                                            </a>
                                                            <a href="clients.php?history=<?= $client['client_id'] ?><?= $showNewBooking ? '&new_booking=' . $showNewBooking : '' ?>" 
                                                               class="btn btn-outline-info btn-sm"
                                                               title="Показать историю">
                                                                <i class="fas fa-history"></i>
                                                            </a>
                                                        </div>
                                                        <div class="last-visit">
                                                            <i class="fas fa-clock fa-xs me-1"></i>
                                                            <?= $client['last_visit'] ? date('d.m.Y', strtotime($client['last_visit'])) : 'нет визитов' ?>
                                                        </div>
                                                    </div>
                                                </div>
                                                
                                                <!-- История клиента -->
                                                <?php if ($showHistory == $client['client_id'] && !empty($clientHistory)): ?>
                                                    <div class="history-section show">
                                                        <h6 class="mb-3 fw-bold">
                                                            <i class="fas fa-history me-2"></i>История записей
                                                            <span class="badge bg-primary ms-1"><?= count($clientHistory) ?></span>
                                                        </h6>
                                                        
                                                        <?php foreach ($clientHistory as $booking): ?>
                                                            <div class="booking-item <?= $booking['status'] ?>">
                                                                <div class="d-flex justify-content-between align-items-start">
                                                                    <div class="flex-grow-1">
                                                                        <div class="d-flex align-items-center mb-1">
                                                                            <strong class="me-3"><?= date('d.m.Y H:i', strtotime($booking['schedule'])) ?></strong>
                                                                            <span class="status-badge badge bg-<?= 
                                                                                $booking['status'] == 'completed' ? 'success' : 
                                                                                ($booking['status'] == 'confirmed' ? 'info' : 
                                                                                ($booking['status'] == 'pending' ? 'warning' : 'secondary')) 
                                                                            ?>">
                                                                                <?= translateStatus($booking['status']) ?>
                                                                            </span>
                                                                        </div>
                                                                        <div class="small">
                                                                            <strong class="me-2"><?= htmlspecialchars($booking['service']) ?></strong>
                                                                            <span class="text-muted"><?= number_format($booking['price'], 0) ?> руб</span>
                                                                        </div>
                                                                        <?php if (!empty($booking['description'])): ?>
                                                                            <div class="mt-1">
                                                                                <small class="text-muted"><?= htmlspecialchars($booking['description']) ?></small>
                                                                            </div>
                                                                        <?php endif; ?>
                                                                    </div>
                                                                    <div class="text-end ms-2">
                                                                        <small class="text-muted">
                                                                            создано: <?= date('d.m.Y', strtotime($booking['created'])) ?>
                                                                        </small>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        <?php endforeach; ?>
                                                    </div>
                                                <?php elseif ($showHistory == $client['client_id'] && empty($clientHistory)): ?>
                                                    <div class="history-section show">
                                                        <div class="text-center py-3">
                                                            <i class="fas fa-calendar-times text-muted mb-2" style="font-size: 1.5rem;"></i>
                                                            <p class="mb-0 text-muted small">История записей отсутствует</p>
                                                        </div>
                                                    </div>
                                                <?php endif; ?>
                                                
                                                <!-- Форма новой записи -->
                                                <?php if ($showNewBooking == $client['client_id']): ?>
                                                    <div class="booking-form-section show">
                                                        <h6 class="mb-3 fw-bold">
                                                            <i class="fas fa-plus-circle me-2 text-success"></i>Новая запись для <?= htmlspecialchars($client['fullname']) ?>
                                                        </h6>
                                                        
                                                        <form method="POST" action="" id="bookingForm">
                                                            <input type="hidden" name="client_id" value="<?= $client['client_id'] ?>">
                                                            <input type="hidden" name="create_booking" value="1">
                                                            
                                                            <div class="row g-3">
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
                                                                           value="09:00"
                                                                           required>
                                                                </div>
                                                                
                                                                <div class="col-12">
                                                                    <label class="form-label">Примечание (необязательно)</label>
                                                                    <textarea class="form-control form-control-sm" 
                                                                              name="description" 
                                                                              rows="2" 
                                                                              placeholder="Дополнительная информация..."></textarea>
                                                                </div>
                                                                
                                                                <div class="col-12">
                                                                    <div class="d-flex justify-content-end gap-2">
                                                                        <a href="clients.php<?= $showHistory ? '?history=' . $showHistory : '' ?>" 
                                                                           class="btn btn-outline-secondary btn-sm">
                                                                            Отмена
                                                                        </a>
                                                                        <button type="submit" class="btn btn-success btn-sm">
                                                                            <i class="fas fa-save me-1"></i> Создать запись
                                                                        </button>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </form>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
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
            // Автоотправка формы поиска при наборе (с задержкой)
            var searchInput = document.querySelector('input[name="search"]');
            var searchTimeout;
            
            if (searchInput) {
                searchInput.addEventListener('input', function() {
                    clearTimeout(searchTimeout);
                    searchTimeout = setTimeout(function() {
                        searchInput.closest('form').submit();
                    }, 500);
                });
            }
            
            // Автоматическое установление времени на завтра, если сегодняшний день уже закончился
            var now = new Date();
            var bookingDate = document.getElementById('bookingDate');
            var bookingTime = document.getElementById('bookingTime');
            
            if (bookingDate && bookingTime) {
                // Устанавливаем минимальную дату - сегодня
                var today = new Date();
                var tomorrow = new Date(today);
                tomorrow.setDate(tomorrow.getDate() + 1);
                
                // Форматируем даты для input type="date"
                var todayStr = today.toISOString().split('T')[0];
                var tomorrowStr = tomorrow.toISOString().split('T')[0];
                
                // Если сейчас вечер (после 18:00), предлагаем завтрашний день
                if (now.getHours() >= 18) {
                    bookingDate.value = tomorrowStr;
                } else {
                    bookingDate.value = todayStr;
                }
                
                // Устанавливаем разумное время по умолчанию
                if (now.getHours() < 17) {
                    var nextHour = now.getHours() + 1;
                    bookingTime.value = (nextHour < 10 ? '0' : '') + nextHour + ':00';
                } else {
                    bookingTime.value = '09:00';
                }
            }
            
            // Маска для телефона (если добавим форму нового клиента на этой странице)
            var newClientPhone = document.getElementById('newClientPhone');
            if (newClientPhone) {
                newClientPhone.addEventListener('input', function(e) {
                    let x = e.target.value.replace(/\D/g, '').match(/(\d{0,3})(\d{0,2})(\d{0,3})(\d{0,2})(\d{0,2})/);
                    e.target.value = !x[2] ? x[1] : '+375 (' + x[2] + ') ' + x[3] + (x[4] ? '-' + x[4] : '') + (x[5] ? '-' + x[5] : '');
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
            var toast = document.createElement('div');
            toast.className = 'position-fixed bottom-0 end-0 p-3';
            toast.style.zIndex = '1050';
            
            var bgColor = type === 'success' ? 'bg-success' : 'bg-danger';
            var icon = type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle';
            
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