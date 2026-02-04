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

// Обработка добавления расписания
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_schedule'])) {
        $beginDateTime = $_POST['begin_date'] . ' ' . $_POST['begin_time'];
        $currentDateTime = date('Y-m-d H:i:s');
        
        if (strtotime($beginDateTime) < strtotime($currentDateTime)) {
            // Сохраняем сообщение об ошибке в сессии
            $_SESSION['error_message'] = 'Время уже прошло.';
            header('Location: schedule.php');
            exit;
        }
        
        // Проверка что время начала раньше времени окончания
        $endDateTime = $_POST['begin_date'] . ' ' . $_POST['end_time'];
        if (strtotime($beginDateTime) >= strtotime($endDateTime)) {
            $_SESSION['error_message'] = 'Время начала должно быть раньше времени окончания!';
            header('Location: schedule.php');
            exit;
        }
        
        // Используем триггер activity_check_schedule для проверки активности
        $sql = "INSERT INTO Schedule (cosmetologist_id, begin_time, end_time) 
                VALUES (?, ?, ?)";
        
        $db->query($sql, [
            $profileId,
            $beginDateTime,
            $endDateTime
        ]);
        
        $_SESSION['success_message'] = 'Расписание успешно добавлено!';
        header('Location: schedule.php');
        exit;
    }
    
    if (isset($_POST['toggle_active'])) {
        $sql = "UPDATE Schedule SET active = ? WHERE id = ?";
        $db->query($sql, [$_POST['active'], $_POST['schedule_id']]);
    }
    
    header('Location: schedule.php');
    exit;
}

// Получаем расписание
$schedule = $db->fetchAll(
    "SELECT * FROM Schedule 
     WHERE cosmetologist_id = ? 
     AND end_time > NOW() 
     ORDER BY begin_time",
    [$profileId]
);

// Используем представление для доступного времени
$availableSlots = $db->fetchAll(
    "SELECT * FROM v_available_time 
     WHERE cosmetologist_id = ? 
     ORDER BY begin_time",
    [$profileId]
);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Расписание - <?= SITE_NAME ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .schedule-day {
            border-left: 4px solid #007bff;
            background-color: #f8f9fa;
        }
        .schedule-busy {
            border-left: 4px solid #dc3545;
            background-color: #fff5f5;
        }
        .time-slot {
            padding: 10px;
            margin-bottom: 5px;
            border-radius: 4px;
        }
    </style>
</head>
<body>
    <?php include '../layouts/header.php'; ?>
    
    <div class="container-fluid">
        <div class="row">
            <?php include '../layouts/sidebar.php'; ?>
            
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 py-4">
                <h1 class="h2 mb-4">Управление расписанием</h1>
                <?php if (isset($_SESSION['success_message'])): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <?= $_SESSION['success_message'] ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                    <?php unset($_SESSION['success_message']); ?>
                <?php endif; ?>
                
                <?php if (isset($_SESSION['error_message'])): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <?= $_SESSION['error_message'] ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                    <?php unset($_SESSION['error_message']); ?>
                <?php endif; ?>
                
                <!-- Форма добавления времени -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="mb-0">Добавить рабочее время</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <input type="hidden" name="add_schedule" value="1">
                            
                            <div class="row">
                                <div class="col-md-3 mb-3">
                                    <label for="begin_date" class="form-label">Дата</label>
                                    <input type="date" class="form-control" id="begin_date" name="begin_date" 
                                           value="<?= date('Y-m-d') ?>" required>
                                </div>
                                
                                <div class="col-md-3 mb-3">
                                    <label for="begin_time" class="form-label">Время начала</label>
                                    <input type="time" class="form-control" id="begin_time" name="begin_time" 
                                           value="09:00" required>
                                </div>
                                
                                <div class="col-md-3 mb-3">
                                    <label for="end_time" class="form-label">Время окончания</label>
                                    <input type="time" class="form-control" id="end_time" name="end_time" 
                                           value="18:00" required>
                                </div>
                            </div>
                            
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-plus"></i> Добавить в расписание
                            </button>
                        </form>
                    </div>
                </div>
                
                <!-- Доступное время для записи -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="mb-0">Доступное время для записи</h5>
                    </div>
                    <div class="card-body">
                        <p class="text-muted">
                            <i class="fas fa-info-circle"></i> 
                            Используется представление v_available_time из БД
                        </p>
                        
                        <?php if (empty($availableSlots)): ?>
                            <div class="alert alert-info">
                                Нет доступного времени для записи. Добавьте рабочее время в расписание.
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Дата</th>
                                            <th>Время</th>
                                            <th>Длительность</th>
                                            <th>Статус</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($availableSlots as $slot): ?>
                                            <tr>
                                                <td><?= date('d.m.Y', strtotime($slot['begin_time'])) ?></td>
                                                <td>
                                                    <?= date('H:i', strtotime($slot['begin_time'])) ?> - 
                                                    <?= date('H:i', strtotime($slot['end_time'])) ?>
                                                </td>
                                                <td><?= $slot['slot_duration_minutes'] ?> минут</td>
                                                <td>
                                                    <span class="badge bg-success">
                                                        <i class="fas fa-check"></i> Доступно
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Полное расписание -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Полное расписание</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($schedule)): ?>
                            <p class="text-muted">Расписание не настроено</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Период</th>
                                            <th>Время</th>
                                            <th>Статус</th>
                                            <th>Действия</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php 
                                        $currentDate = null;
                                        foreach ($schedule as $item): 
                                            $itemDate = date('Y-m-d', strtotime($item['begin_time']));
                                            $isDifferentDay = $currentDate !== $itemDate;
                                            $currentDate = $itemDate;
                                        ?>
                                            <?php if ($isDifferentDay): ?>
                                                <tr class="table-light">
                                                    <td colspan="4" class="fw-bold">
                                                        <?= date('d.m.Y', strtotime($itemDate)) ?>
                                                    </td>
                                                </tr>
                                            <?php endif; ?>
                                            
                                            <tr class="<?= $item['active'] ? 'schedule-day' : 'schedule-busy' ?>">
                                                <td>
                                                    <?= date('H:i', strtotime($item['begin_time'])) ?> - 
                                                    <?= date('H:i', strtotime($item['end_time'])) ?>
                                                </td>
                                                <td>
                                                    <?= floor((strtotime($item['end_time']) - strtotime($item['begin_time'])) / 3600) ?> ч
                                                    <?= ((strtotime($item['end_time']) - strtotime($item['begin_time'])) % 3600) / 60 ?> мин
                                                </td>
                                                <td>
                                                    <?php if ($item['active']): ?>
                                                        <span class="badge bg-success">Доступно</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-danger">Занято</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <form method="POST" style="display:inline;">
                                                        <input type="hidden" name="toggle_active" value="1">
                                                        <input type="hidden" name="schedule_id" value="<?= $item['id'] ?>">
                                                        <input type="hidden" name="active" value="<?= $item['active'] ? '0' : '1' ?>">
                                                        <button type="submit" class="btn btn-sm <?= $item['active'] ? 'btn-warning' : 'btn-success' ?>">
                                                            <?php if ($item['active']): ?>
                                                                <i class="fas fa-times"></i> Сделать занятым
                                                            <?php else: ?>
                                                                <i class="fas fa-check"></i> Сделать доступным
                                                            <?php endif; ?>
                                                        </button>
                                                    </form>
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
        // Автоматическая установка даты окончания равной дате начала
        document.getElementById('begin_date').addEventListener('change', function() {
            document.getElementById('end_date').value = this.value;
        });
    </script>
</body>
</html>