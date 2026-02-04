<?php
require_once 'config/constants.php';
require_once 'autoload.php';

$slug = $_GET['cosmetologist'] ?? '';

if (empty($slug)) {
    header('Location: /');
    exit;
}

$cosmetologistModel = new Cosmetologist();
$cosmetologist = $cosmetologistModel->getBySlug($slug);

if (!$cosmetologist) {
    header('Location: /');
    exit;
}

// Получаем услуги косметолога
$services = $cosmetologistModel->getServices($cosmetologist['id']);

// Проверяем авторизацию пользователя
$session = new Session();
$isLoggedIn = $session->isLoggedIn();
$userRole = $isLoggedIn ? $session->getUserRole() : null;
$isClient = $userRole === 'client';
$clientId = null;

// Получаем ID клиента, если пользователь авторизован как клиент
if ($isLoggedIn && $isClient) {
    $userId = $_SESSION['user_id'] ?? null;
    if ($userId) {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if (!$conn->connect_error) {
            $sql = "SELECT id FROM Clients WHERE user_id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($row = $result->fetch_assoc()) {
                $clientId = $row['id'];
            }
            $conn->close();
        }
    }
}

// Если пользователь нажал "Выбрать услугу", проверяем авторизацию
if (isset($_GET['select_service'])) {
    if (!$isLoggedIn) {
        // Сохраняем данные выбранной услуги в сессии
        $_SESSION['selected_service_data'] = [
            'service_id' => $_GET['select_service'],
            'cosmetologist_slug' => $slug,
            'cosmetologist_id' => $cosmetologist['id'],
            'redirect_url' => $_SERVER['REQUEST_URI']
        ];
        
        // Перенаправляем на страницу входа
        header('Location: /login.php?redirect=' . urlencode('/card.php?cosmetologist=' . $slug . '&booking=true'));
        exit;
    } elseif (!$isClient) {
        // Если пользователь авторизован, но не как клиент
        $_SESSION['error_message'] = 'Записываться на услуги могут только клиенты.';
        header('Location: /card.php?cosmetologist=' . $slug);
        exit;
    } else {
        // Если пользователь авторизован как клиент, сохраняем выбранную услугу
        $_SESSION['selected_service_data'] = [
            'service_id' => $_GET['select_service'],
            'cosmetologist_slug' => $slug,
            'cosmetologist_id' => $cosmetologist['id']
        ];
        
        // Обновляем страницу с параметром booking
        header('Location: /card.php?cosmetologist=' . $slug . '&booking=true');
        exit;
    }
}

// Обработка записи (только для авторизованных клиентов)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['book_service'])) {
    if (!$isLoggedIn) {
        $_SESSION['error_message'] = 'Для записи необходимо авторизоваться';
        header('Location: /login.php?redirect=' . urlencode($_SERVER['REQUEST_URI']));
        exit;
    }
    
    if (!$isClient) {
        $_SESSION['error_message'] = 'Записываться на услуги могут только клиенты.';
        header('Location: /card.php?cosmetologist=' . $slug);
        exit;
    }
    
    if (!$clientId) {
        $_SESSION['error_message'] = 'Не удалось найти данные клиента.';
        header('Location: /card.php?cosmetologist=' . $slug);
        exit;
    }
    
    $bookingModel = new Booking();
    
    $bookingData = [
        'cosmetologist_id' => $cosmetologist['id'],
        'service_id' => $_POST['service_id'],
        'schedule' => $_POST['schedule_time'],
        'client_id' => $clientId,
        'description' => $_POST['description'] ?? ''
    ];
    
    try {
        $bookingModel->create($bookingData);
        
        // Очищаем данные из сессии
        unset($_SESSION['selected_service_data']);
        
        // Перенаправляем БЕЗ параметра booking
        $_SESSION['success_message'] = 'Запись успешно создана! Мы свяжемся с вами для подтверждения.';
        header('Location: /card.php?cosmetologist=' . $slug);
        exit;
        
    } catch (Exception $e) {
        $_SESSION['error_message'] = 'Ошибка при создании записи: ' . $e->getMessage();
        header('Location: /card.php?cosmetologist=' . $slug . '&booking=true');
        exit;
    }
}

// Проверяем сообщения из сессии
$successMessage = $_SESSION['success_message'] ?? null;
$errorMessage = $_SESSION['error_message'] ?? null;

// Очищаем сообщения из сессии
unset($_SESSION['success_message']);
unset($_SESSION['error_message']);

// Проверяем, есть ли сохраненная услуга
$selectedServiceData = $_SESSION['selected_service_data'] ?? null;
$showBookingForm = false;
$selectedService = null;

// Определяем, нужно ли показывать форму бронирования
$hasBookingParam = isset($_GET['booking']);
if ($isLoggedIn && $isClient && $hasBookingParam) {
    if ($selectedServiceData && $selectedServiceData['cosmetologist_id'] == $cosmetologist['id']) {
        $showBookingForm = true;
        // Находим информацию об услуге
        foreach ($services as $service) {
            if ($service['id'] == $selectedServiceData['service_id']) {
                $selectedService = $service;
                break;
            }
        }
    }
}

// Получаем доступные слоты для выбранной услуги через хранимую процедуру
if ($showBookingForm && $selectedService) {
    // Используем хранимую процедуру для получения слотов
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    
    if (!$conn->connect_error) {
        // Вызываем хранимую процедуру
        $serviceId = $selectedService['id'];
        $sql = "CALL sp_available_slots_service(?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $serviceId);
        $stmt->execute();
        
        $result = $stmt->get_result();
        $availableSlots = [];
        
        while ($row = $result->fetch_assoc()) {
            // Пропускаем сообщения об ошибках
            if (!isset($row['error'])) {
                $availableSlots[] = $row;
            }
        }
        
        // Закрываем statement и переходим к следующему результату (если есть)
        $stmt->close();
        while ($conn->more_results()) {
            $conn->next_result();
        }
        
        $conn->close();
    } else {
        $availableSlots = [];
        $errorMessage = 'Ошибка подключения к базе данных';
    }
    
    // Группируем слоты по датам
    $slotsByDate = [];
    foreach ($availableSlots as $slot) {
        if (isset($slot['begin_time'])) {
            $date = date('Y-m-d', strtotime($slot['begin_time']));
            $slotsByDate[$date][] = $slot;
        }
    }
    
    // Сортируем даты по возрастанию
    ksort($slotsByDate);
    
    // Получаем первые 7 дней (или меньше)
    $dates = array_slice(array_keys($slotsByDate), 0, 7);
} else {
    $availableSlots = [];
    $slotsByDate = [];
    $dates = [];
}

// Получаем данные клиента для автозаполнения формы
$clientData = null;
if ($isLoggedIn && $isClient && $clientId) {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    if (!$conn->connect_error) {
        $sql = "SELECT fullname, phone FROM Clients WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $clientId);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $clientData = $row;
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
    <title><?= htmlspecialchars($cosmetologist['first_name'] . ' ' . $cosmetologist['last_name']) ?> - Косметолог</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .hero-profile {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 60px 0;
            margin-bottom: 40px;
        }
        .profile-avatar {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            border: 5px solid white;
            background: #f8f9fa;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
        }
        .service-card {
            transition: transform 0.3s;
            border: none;
            box-shadow: 0 3px 10px rgba(0,0,0,0.1);
            cursor: pointer;
        }
        .service-card:hover {
            transform: translateY(-5px);
        }
        .service-card.selected {
            border: 2px solid #007bff;
            box-shadow: 0 5px 15px rgba(0,123,255,0.3);
        }
        .slot-time {
            cursor: pointer;
            transition: all 0.3s;
            border: 1px solid #dee2e6;
            background: white;
            color: #333;
        }
        .slot-time:hover {
            background-color: #f8f9fa;
            border-color: #007bff;
        }
        .slot-time.selected {
            background-color: #007bff;
            color: white;
            border-color: #007bff;
        }
        .slot-time.disabled {
            opacity: 0.5;
            cursor: not-allowed;
            background-color: #f8f9fa;
        }
        .date-tab {
            cursor: pointer;
            transition: all 0.3s;
            border: 1px solid #dee2e6;
            border-radius: 5px;
            padding: 8px 15px;
            margin: 0 5px 10px 5px;
            text-align: center;
            background: white;
        }
        .date-tab:hover {
            border-color: #007bff;
            background-color: #f8f9fa;
        }
        .date-tab.active {
            background-color: #007bff;
            color: white;
            border-color: #007bff;
        }
        .date-tab .day-name {
            font-size: 0.8rem;
            color: #6c757d;
        }
        .date-tab.active .day-name {
            color: rgba(255,255,255,0.8);
        }
        .social-icons a {
            font-size: 1.5rem;
            margin: 0 10px;
            transition: opacity 0.3s;
        }
        .social-icons a:hover {
            opacity: 0.8;
        }
        .role-badge {
            font-size: 0.8rem;
            padding: 2px 8px;
        }
        .no-slots-message {
            text-align: center;
            padding: 20px;
            color: #6c757d;
        }
        .fade-in {
            animation: fadeIn 0.5s ease-in;
        }
        .slot-duration {
            font-size: 0.75rem;
            color: #6c757d;
            margin-top: 3px;
        }
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        .profile-avatar-container {
            width: 200px;
            height: 200px;
            margin: 0 auto 20px;
            position: relative;
        }
        .profile-avatar-circle {
            width: 180px;
            height: 180px;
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
    <nav class="navbar navbar-light bg-white shadow-sm">
        <div class="container">
            <a class="navbar-brand" href="/"><?= SITE_NAME ?></a>
            <div class="d-flex align-items-center">
                <?php if ($isLoggedIn): ?>
                    <?php 
                    $dashboardLink = $userRole === 'cosmetologist' ? '/views/cosmetologist/dashboard.php' : '/views/client/dashboard.php';
                    $userEmail = $_SESSION['user_email'] ?? '';
                    ?>
                    <span class="me-3">
                        <?= htmlspecialchars($userEmail) ?>
                        <span class="badge <?= $userRole === 'cosmetologist' ? 'bg-warning' : 'bg-success' ?> role-badge">
                            <?= $userRole === 'cosmetologist' ? 'Косметолог' : 'Клиент' ?>
                        </span>
                    </span>
                    <a href="<?= $dashboardLink ?>" class="btn btn-outline-primary btn-sm me-2">
                        <i class="fas fa-tachometer-alt"></i> Личный кабинет
                    </a>
                    <a href="/logout.php" class="btn btn-outline-danger btn-sm">
                        <i class="fas fa-sign-out-alt"></i> Выйти
                    </a>
                <?php else: ?>
                    <a href="/login.php" class="btn btn-outline-primary btn-sm me-2">
                        <i class="fas fa-sign-in-alt"></i> Войти
                    </a>
                    <a href="/register.php" class="btn btn-primary btn-sm">
                        <i class="fas fa-user-plus"></i> Регистрация
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </nav>

    <section class="hero-profile text-center">
        <div class="container">
            <div class="profile-avatar-container">
                                    <div class="profile-avatar-circle">
                                        <?php if (!empty($cosmetologist['avatar'])): ?>
                                            <img src="data:image/jpeg;base64,<?= base64_encode($cosmetologist['avatar']) ?>" 
                                                 alt="<?= htmlspecialchars($cosmetologist['first_name'] . ' ' . $cosmetologist['last_name']) ?>"
                                                 class="avatar-image">
                                        <?php else: ?>
                                            <div class="default-avatar">
                                                <i class="fas fa-user"></i>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
            <h1 class="display-5 fw-bold mb-3">
                <?= htmlspecialchars($cosmetologist['first_name'] . ' ' . $cosmetologist['last_name']) ?>
            </h1>
            <p class="lead mb-4">Профессиональный косметолог</p>
            
            
            <div class="row justify-content-center">
                <div class="col-md-8">
                    <div class="card">
                        <div class="card-body">
                            <div class="row text-dark">
                                <div class="col-md-4 mb-3">
                                    <i class="fas fa-phone text-primary me-2"></i>
                                    <strong>Телефон:</strong><br>
                                    <?= htmlspecialchars($cosmetologist['phone']) ?>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <i class="fas fa-map-marker-alt text-primary me-2"></i>
                                    <strong>Адрес:</strong><br>
                                    <?= htmlspecialchars($cosmetologist['address'] ?? 'Уточняйте при записи') ?>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <i class="fas fa-star text-primary me-2"></i>
                                    <strong>Рейтинг:</strong><br>
                                    <?= $cosmetologist['rating'] ? $cosmetologist['rating'] . ' ★' : 'Новый специалист' ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <div class="container">
        <?php if ($successMessage): ?>
            <div class="alert alert-success alert-dismissible fade show text-center fade-in" role="alert">
                <h4><i class="fas fa-check-circle"></i> Запись успешно создана!</h4>
                <p><?= htmlspecialchars($successMessage) ?></p>
                <div class="mt-3">
                    <a href="/views/client/bookings.php" class="btn btn-success me-2">
                        <i class="fas fa-calendar-check"></i> Перейти к моим записям
                    </a>
                    <button type="button" class="btn btn-outline-secondary" onclick="location.reload()">
                        <i class="fas fa-redo"></i> Обновить страницу
                    </button>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if ($errorMessage): ?>
            <div class="alert alert-danger alert-dismissible fade show"><?= htmlspecialchars($errorMessage) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <div class="row">
            <!-- Услуги -->
            <div class="col-lg-8">
                <h2 class="mb-4">Услуги и цены</h2>
                
                <div class="row">
                    <?php foreach ($services as $service): 
                        $isSelected = $selectedService && $selectedService['id'] == $service['id'];
                        $canSelect = !$isLoggedIn || ($isLoggedIn && $isClient);
                    ?>
                        <div class="col-md-6 mb-4">
                            <?php if ($canSelect): ?>
                                <a href="?cosmetologist=<?= $slug ?>&select_service=<?= $service['id'] ?>" 
                                   class="text-decoration-none">
                            <?php endif; ?>
                                <div class="card service-card h-100 <?= $isSelected ? 'selected' : '' ?> <?= !$canSelect ? 'opacity-50' : '' ?>">
                                    <div class="card-body">
                                        <h5 class="card-title"><?= htmlspecialchars($service['service']) ?></h5>
                                        <p class="card-text text-muted"><?= htmlspecialchars($service['description'] ?? '') ?></p>
                                        <div class="d-flex justify-content-between align-items-center">
                                            <span class="badge bg-light text-dark">
                                                <i class="fas fa-clock"></i> <?= $service['duration'] ?>
                                            </span>
                                            <span class="h5 mb-0 text-primary">
                                                <?= number_format($service['price'], 2) ?> BYN
                                            </span>
                                        </div>
                                        <?php if ($isLoggedIn && !$isClient): ?>
                                            <div class="mt-2">
                                                <small class="text-danger">
                                                    <i class="fas fa-info-circle"></i> Только для клиентов
                                                </small>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php if ($canSelect): ?>
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <!-- Форма записи -->
                <?php if ($showBookingForm && $selectedService): ?>
                    <div class="card mt-4 fade-in" id="booking-form">
                        <div class="card-header bg-primary text-white">
                            <h4 class="mb-0">Запись на процедуру</h4>
                        </div>
                        <div class="card-body">
                            <form method="POST" id="bookingForm">
                                <input type="hidden" name="service_id" value="<?= $selectedService['id'] ?>">
                                <input type="hidden" name="schedule_time" id="selected_schedule_time">
                                
                                <div class="mb-3">
                                    <h5><?= htmlspecialchars($selectedService['service']) ?></h5>
                                    <div class="text-muted">
                                        <i class="fas fa-clock"></i> 
                                        <?= $selectedService['duration'] ?>
                                        • 
                                        <strong><?= number_format($selectedService['price'], 2) ?> BYN</strong>
                                    </div>
                                </div>
                                
                                <!-- Выбор даты и времени -->
                                <div class="mb-4">
                                    <h6>Выберите удобную дату и время:</h6>
                                    
                                    <!-- Вкладки с датами -->
                                    <?php if (!empty($dates)): ?>
                                        <div class="d-flex flex-wrap mb-3" id="date-tabs">
                                            <?php foreach ($dates as $index => $date): 
                                                $dayName = date('D', strtotime($date));
                                                $dayNumber = date('d', strtotime($date));
                                                $monthName = date('M', strtotime($date));
                                                
                                                $dayNamesRu = [
                                                    'Mon' => 'Пн',
                                                    'Tue' => 'Вт',
                                                    'Wed' => 'Ср',
                                                    'Thu' => 'Чт',
                                                    'Fri' => 'Пт',
                                                    'Sat' => 'Сб',
                                                    'Sun' => 'Вс'
                                                ];
                                                
                                                $monthNamesRu = [
                                                    'Jan' => 'янв',
                                                    'Feb' => 'фев',
                                                    'Mar' => 'мар',
                                                    'Apr' => 'апр',
                                                    'May' => 'мая',
                                                    'Jun' => 'июн',
                                                    'Jul' => 'июл',
                                                    'Aug' => 'авг',
                                                    'Sep' => 'сен',
                                                    'Oct' => 'окт',
                                                    'Nov' => 'ноя',
                                                    'Dec' => 'дек'
                                                ];
                                            ?>
                                                <div class="date-tab <?= $index === 0 ? 'active' : '' ?>" 
                                                     data-date="<?= $date ?>"
                                                     onclick="selectDateTab(this)">
                                                    <div class="day-name"><?= $dayNamesRu[$dayName] ?? $dayName ?></div>
                                                    <div class="day-number fw-bold"><?= $dayNumber ?></div>
                                                    <div class="month-name small"><?= $monthNamesRu[$monthName] ?? $monthName ?></div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                        
                                        <!-- Отображение слотов времени для выбранной даты -->
                                        <div id="time-slots-container">
                                            <?php foreach ($dates as $index => $date): ?>
                                                <div class="time-slots-date <?= $index === 0 ? 'active' : '' ?>" 
                                                     data-date="<?= $date ?>">
                                                    <?php if (isset($slotsByDate[$date]) && !empty($slotsByDate[$date])): ?>
                                                        <div class="row">
                                                            <?php foreach ($slotsByDate[$date] as $slot): ?>
                                                                <div class="col-md-3 mb-2">
                                                                    <div class="slot-time p-3 border rounded text-center"
                                                                         data-time="<?= htmlspecialchars($slot['begin_time']) ?>"
                                                                         onclick="selectTimeSlot(this)">
                                                                        <div><?= date('H:i', strtotime($slot['begin_time'])) ?></div>
                                                                    </div>
                                                                </div>
                                                            <?php endforeach; ?>
                                                        </div>
                                                    <?php else: ?>
                                                        <div class="no-slots-message">
                                                            <i class="fas fa-calendar-times fa-2x mb-2"></i>
                                                            <p>На эту дату нет доступных слотов для данной процедуры</p>
                                                            <small class="text-muted">
                                                                Требуемая длительность: <?= $selectedService['duration'] ?>
                                                            </small>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php else: ?>
                                        <div class="alert alert-warning">
                                            <i class="fas fa-calendar-times"></i>
                                            На данный момент нет доступных дат для записи на эту процедуру.
                                            <div class="mt-2">
                                                <small class="text-muted">
                                                    Требуемая длительность: <?= $selectedService['duration'] ?>
                                                </small>
                                            </div>
                                            <p class="mt-2 mb-0">Свяжитесь с косметологом для уточнения расписания.</p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <!-- Информация о клиенте -->
                                <div class="alert alert-info">
                                    <h6><i class="fas fa-user"></i> Ваши данные:</h6>
                                    <p class="mb-0">
                                        <?php if ($clientData): ?>
                                            <strong><?= htmlspecialchars($clientData['fullname']) ?></strong><br>
                                            Телефон: <?= htmlspecialchars($clientData['phone']) ?>
                                        <?php else: ?>
                                            Ваши данные будут взяты из профиля клиента
                                        <?php endif; ?>
                                    </p>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="description" class="form-label">Комментарий (необязательно)</label>
                                    <textarea class="form-control" id="description" name="description" rows="3" 
                                              placeholder="Укажите дополнительные пожелания или информацию..."></textarea>
                                </div>
                                
                                <button type="submit" name="book_service" class="btn btn-primary btn-lg w-100">
                                    <i class="fas fa-calendar-check"></i> Подтвердить запись
                                </button>
                                
                                <div class="mt-3 text-center">
                                    <small class="text-muted">
                                        Нажимая кнопку, вы соглашаетесь на обработку ваших персональных данных
                                    </small>
                                </div>
                            </form>
                        </div>
                    </div>
                    
                    <!-- Кнопка для закрытия формы бронирования -->
                    <div class="text-center mt-3">
                        <a href="?cosmetologist=<?= $slug ?>" class="btn btn-outline-secondary">
                            <i class="fas fa-times"></i> Отменить выбор услуги
                        </a>
                    </div>
                <?php elseif ($isLoggedIn && $isClient && isset($_GET['booking']) && !$showBookingForm): ?>
                    <div class="alert alert-warning">
                        <h5><i class="fas fa-exclamation-triangle"></i> Выберите услугу для записи</h5>
                        <p>Пожалуйста, выберите услугу из списка выше, чтобы продолжить запись.</p>
                        <a href="?cosmetologist=<?= $slug ?>" class="btn btn-outline-primary btn-sm mt-2">
                            <i class="fas fa-arrow-left"></i> Вернуться назад
                        </a>
                    </div>
                <?php elseif ($isLoggedIn && !$isClient && isset($_GET['booking'])): ?>
                    <div class="alert alert-danger">
                        <h5><i class="fas fa-ban"></i> Доступ запрещен</h5>
                        <p>Записываться на услуги могут только клиенты. Вы вошли как косметолог.</p>
                        <a href="/logout.php" class="btn btn-outline-danger btn-sm">Выйти и войти как клиент</a>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- Информация -->
            <div class="col-lg-4">
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="mb-0">Как записаться?</h5>
                    </div>
                    <div class="card-body">
                        <ol class="list-unstyled">
                            <li class="mb-3">
                                <span class="badge bg-primary me-2">1</span>
                                Выберите услугу
                            </li>
                            <li class="mb-3">
                                <span class="badge bg-primary me-2">2</span>
                                <?php if (!$isLoggedIn): ?>
                                    Авторизуйтесь как клиент
                                <?php elseif (!$isClient): ?>
                                    <span class="text-danger">✗ Вы вошли как косметолог</span>
                                <?php else: ?>
                                    <span class="text-success">✓ Вы авторизованы как клиент</span>
                                <?php endif; ?>
                            </li>
                            <li class="mb-3">
                                <span class="badge bg-primary me-2">3</span>
                                Выберите удобную дату и время
                            </li>
                            <li class="mb-3">
                                <span class="badge bg-primary me-2">4</span>
                                Подтвердите запись
                            </li>
                        </ol>
                        
                        <?php if (!$isLoggedIn): ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle"></i>
                                Для записи на услугу необходимо 
                                <a href="/login.php" class="alert-link">авторизоваться как клиент</a>
                            </div>
                        <?php elseif (!$isClient): ?>
                            <div class="alert alert-danger">
                                <i class="fas fa-exclamation-circle"></i>
                                Записываться на услуги могут только клиенты. 
                                <a href="/logout.php" class="alert-link">Выйти</a> и войти под учетной записью клиента.
                            </div>
                        <?php elseif (!$showBookingForm): ?>
                            <div class="alert alert-success">
                                <i class="fas fa-check-circle"></i>
                                Вы авторизованы как клиент. Выберите услугу для записи.
                            </div>
                        <?php else: ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle"></i>
                                Заполните форму бронирования
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Контакты</h5>
                    </div>
                    <div class="card-body">
                        <p><i class="fas fa-phone text-primary me-2"></i> 
                           <?= htmlspecialchars($cosmetologist['phone']) ?></p>
                        
                        <?php if (!empty($cosmetologist['address'])): ?>
                            <p><i class="fas fa-map-marker-alt text-primary me-2"></i> 
                               <?= htmlspecialchars($cosmetologist['address']) ?></p>
                        <?php endif; ?>
                        
                        <?php if (!empty($cosmetologist['email'])): ?>
                            <p><i class="fas fa-envelope text-primary me-2"></i> 
                               <?= htmlspecialchars($cosmetologist['email']) ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <footer class="bg-light mt-5 py-4">
        <div class="container text-center">
            <p>&copy; <?= date('Y') ?> <?= SITE_NAME ?>. Все права защищены.</p>
        </div>
    </footer>

    <script>
        // Функция для выбора даты
        function selectDateTab(element) {
            // Убираем активный класс со всех вкладок
            document.querySelectorAll('.date-tab').forEach(tab => {
                tab.classList.remove('active');
            });
            
            // Добавляем активный класс выбранной вкладке
            element.classList.add('active');
            
            // Получаем выбранную дату
            const selectedDate = element.dataset.date;
            
            // Показываем слоты времени для выбранной даты
            document.querySelectorAll('.time-slots-date').forEach(timeSlots => {
                if (timeSlots.dataset.date === selectedDate) {
                    timeSlots.classList.add('active');
                    timeSlots.style.display = 'block';
                } else {
                    timeSlots.classList.remove('active');
                    timeSlots.style.display = 'none';
                }
            });
            
            // Сбрасываем выбранное время при смене даты
            document.getElementById('selected_schedule_time').value = '';
            document.querySelectorAll('.slot-time').forEach(slot => {
                slot.classList.remove('selected', 'bg-primary', 'text-white');
            });
        }
        
        // Функция для выбора времени
        function selectTimeSlot(element) {
            // Проверяем, не является ли слот отключенным
            if (element.classList.contains('disabled')) {
                return;
            }
            
            // Убираем выделение со всех слотов времени
            document.querySelectorAll('.slot-time').forEach(slot => {
                slot.classList.remove('selected', 'bg-primary', 'text-white');
            });
            
            // Добавляем выделение выбранному слоту
            element.classList.add('selected', 'bg-primary', 'text-white');
            
            // Сохраняем выбранное время
            const selectedTime = element.dataset.time;
            document.getElementById('selected_schedule_time').value = selectedTime;
        }
        
        // Валидация формы
        <?php if ($showBookingForm): ?>
        document.getElementById('bookingForm').addEventListener('submit', function(e) {
            const selectedTime = document.getElementById('selected_schedule_time').value;
            
            if (!selectedTime) {
                e.preventDefault();
                alert('Пожалуйста, выберите дату и время');
                return false;
            }
            
            const selectedDate = new Date(selectedTime);
            const now = new Date();
            
            // Проверка, что выбрано будущее время
            if (selectedDate <= now) {
                e.preventDefault();
                alert('Пожалуйста, выберите будущую дату и время');
                return false;
            }
            
            if (!confirm('Подтвердить запись на выбранную дату и время?')) {
                e.preventDefault();
                return false;
            }
        });
        
        // Автоматическая прокрутка к форме при загрузке
        document.addEventListener('DOMContentLoaded', function() {
            const bookingForm = document.getElementById('booking-form');
            if (bookingForm) {
                bookingForm.scrollIntoView({ behavior: 'smooth' });
                
                // Скрываем все контейнеры времени, кроме первого
                document.querySelectorAll('.time-slots-date').forEach((container, index) => {
                    if (index !== 0) {
                        container.style.display = 'none';
                    }
                });
            }
            
            // Автоматическое закрытие уведомлений через 5 секунд
            setTimeout(() => {
                const alerts = document.querySelectorAll('.alert');
                alerts.forEach(alert => {
                    const bsAlert = new bootstrap.Alert(alert);
                    bsAlert.close();
                });
            }, 5000);
        });
        <?php endif; ?>
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>