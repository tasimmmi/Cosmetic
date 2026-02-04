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
$serviceModel = new Service();

$services = $cosmetologistModel->getServices($profileId);

// Обработка форм
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add':
                $serviceModel->create($profileId, [
                    'service' => $_POST['service'],
                    'duration' => $_POST['duration'],
                    'break_time' => $_POST['break_time'] ?? '00:00:00',
                    'price' => $_POST['price'],
                    'description' => $_POST['description'] ?? ''
                ]);
                break;
                
            case 'edit':
                $serviceModel->update($_POST['id'], [
                    'service' => $_POST['service'],
                    'duration' => $_POST['duration'],
                    'break_time' => $_POST['break_time'] ?? '00:00:00',
                    'price' => $_POST['price'],
                    'description' => $_POST['description'] ?? ''
                ]);
                break;
                
            case 'delete':
                $serviceModel->delete($_POST['id']);
                break;
                
            case 'update_prices':
                $serviceModel->updatePrices($profileId, $_POST['percentage']);
                $success = "Цены успешно обновлены на {$_POST['percentage']}%";
                break;
        }
        header('Location: services.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Услуги - <?= SITE_NAME ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <?php include '../layouts/header.php'; ?>
    
    <div class="container-fluid">
        <div class="row">
            <?php include '../layouts/sidebar.php'; ?>
            
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 py-4">
                <h1 class="h2 mb-4">Управление услугами</h1>
                
                <!-- Форма добавления услуги -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="mb-0">Добавить новую услугу</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <input type="hidden" name="action" value="add">
                            
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="service" class="form-label">Название услуги *</label>
                                    <input type="text" class="form-control" id="service" name="service" required>
                                </div>
                                
                                <div class="col-md-3 mb-3">
                                    <label for="duration" class="form-label">Длительность *</label>
                                    <select class="form-select" id="duration" name="duration" required>
                                        <option value="00:30:00">10 минут</option>
                                        <option value="00:30:00">20 минут</option>
                                        <option value="00:30:00">30 минут</option>
                                        <option value="01:00:00">1 час</option>
                                        <option value="01:30:00">1.5 часа</option>
                                        <option value="02:00:00">2 часа</option>
                                        <option value="02:30:00">2.5 часа</option>
                                        <option value="03:00:00">3 часа</option>
                                    </select>
                                </div>
                                
                                <div class="col-md-3 mb-3">
                                    <label for="break_time" class="form-label">Перерыв</label>
                                    <select class="form-select" id="break_time" name="break_time">
                                        <option value="00:00:00">Нет перерыва</option>
                                        <option value="00:15:00">5 минут</option>
                                        <option value="00:30:00">10 минут</option>
                                        <option value="00:45:00">30 минут</option>
                                        <option value="01:00:00">1 час</option>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="price" class="form-label">Цена (BYN) *</label>
                                    <input type="number" step="0.01" min="0" class="form-control" 
                                           id="price" name="price" required>
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label for="description" class="form-label">Описание</label>
                                    <textarea class="form-control" id="description" name="description" rows="1"></textarea>
                                </div>
                            </div>
                            
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-plus"></i> Добавить услугу
                            </button>
                        </form>
                    </div>
                </div>
                
                <!-- Массовое изменение цен -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="mb-0">Массовое изменение цен</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" onsubmit="return confirm('Изменить цены на всех услугах?')">
                            <input type="hidden" name="action" value="update_prices">
                            
                            <div class="row align-items-end">
                                <div class="col-md-4">
                                    <label for="percentage" class="form-label">Изменение цен (%)</label>
                                    <div class="input-group">
                                        <select class="form-select" name="percentage" required>
                                            <option value="5">+5%</option>
                                            <option value="10">+10%</option>
                                            <option value="15">+15%</option>
                                            <option value="20">+20%</option>
                                            <option value="-5">-5%</option>
                                            <option value="-10">-10%</option>
                                            <option value="-15">-15%</option>
                                            <option value="-20">-20%</option>
                                        </select>
                                        <button type="submit" class="btn btn-warning">
                                            <i class="fas fa-sync-alt"></i> Обновить
                                        </button>
                                    </div>
                                </div>
                                <div class="col-md-8">
                                    <p class="text-muted mb-0">
                                        <small>
                                            Используется хранимая процедура sp_update_prices() для массового обновления цен
                                        </small>
                                    </p>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Список услуг -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Список услуг</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($services)): ?>
                            <p class="text-muted">У вас пока нет услуг</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Услуга</th>
                                            <th>Длительность</th>
                                            <th>Перерыв</th>
                                            <th>Цена</th>
                                            <th>Описание</th>
                                            <th>Действия</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($services as $service): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($service['service']) ?></td>
                                                <td><?= $service['duration'] ?></td>
                                                <td><?= $service['break_time'] ?: '—' ?></td>
                                                <td><?= number_format($service['price'], 2) ?> BYN</td>
                                                <td><?= htmlspecialchars($service['description'] ?? '') ?></td>
                                                <td>
                                                    <button type="button" class="btn btn-sm btn-outline-primary" 
                                                            data-bs-toggle="modal" 
                                                            data-bs-target="#editModal<?= $service['id'] ?>">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <form method="POST" style="display:inline;" 
                                                          onsubmit="return confirm('Удалить услугу?')">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="id" value="<?= $service['id'] ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </form>
                                                    
                                                    <!-- Модальное окно редактирования -->
                                                    <div class="modal fade" id="editModal<?= $service['id'] ?>" tabindex="-1">
                                                        <div class="modal-dialog">
                                                            <div class="modal-content">
                                                                <div class="modal-header">
                                                                    <h5 class="modal-title">Редактирование услуги</h5>
                                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                                </div>
                                                                <form method="POST">
                                                                    <input type="hidden" name="action" value="edit">
                                                                    <input type="hidden" name="id" value="<?= $service['id'] ?>">
                                                                    
                                                                    <div class="modal-body">
                                                                        <div class="mb-3">
                                                                            <label class="form-label">Название услуги</label>
                                                                            <input type="text" class="form-control" 
                                                                                   name="service" value="<?= htmlspecialchars($service['service']) ?>" required>
                                                                        </div>
                                                                        
                                                                        <div class="row mb-3">
                                                                            <div class="col-md-6">
                                                                                <label class="form-label">Длительность</label>
                                                                                <select class="form-select" name="duration" required>
                                                                                    <option value="00:30:00" <?= $service['duration'] === '00:30:00' ? 'selected' : '' ?>>30 минут</option>
                                                                                    <option value="01:00:00" <?= $service['duration'] === '01:00:00' ? 'selected' : '' ?>>1 час</option>
                                                                                    <option value="01:30:00" <?= $service['duration'] === '01:30:00' ? 'selected' : '' ?>>1.5 часа</option>
                                                                                    <option value="02:00:00" <?= $service['duration'] === '02:00:00' ? 'selected' : '' ?>>2 часа</option>
                                                                                </select>
                                                                            </div>
                                                                            <div class="col-md-6">
                                                                                <label class="form-label">Перерыв</label>
                                                                                <select class="form-select" name="break_time">
                                                                                    <option value="00:00:00" <?= (!$service['break_time'] || $service['break_time'] === '00:00:00') ? 'selected' : '' ?>>Нет перерыва</option>
                                                                                    <option value="00:15:00" <?= $service['break_time'] === '00:15:00' ? 'selected' : '' ?>>15 минут</option>
                                                                                    <option value="00:30:00" <?= $service['break_time'] === '00:30:00' ? 'selected' : '' ?>>30 минут</option>
                                                                                </select>
                                                                            </div>
                                                                        </div>
                                                                        
                                                                        <div class="mb-3">
                                                                            <label class="form-label">Цена (BYN)</label>
                                                                            <input type="number" step="0.01" min="0" 
                                                                                   class="form-control" name="price" 
                                                                                   value="<?= $service['price'] ?>" required>
                                                                        </div>
                                                                        
                                                                        <div class="mb-3">
                                                                            <label class="form-label">Описание</label>
                                                                            <textarea class="form-control" name="description" rows="3"><?= htmlspecialchars($service['description'] ?? '') ?></textarea>
                                                                        </div>
                                                                    </div>
                                                                    
                                                                    <div class="modal-footer">
                                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Отмена</button>
                                                                        <button type="submit" class="btn btn-primary">Сохранить</button>
                                                                    </div>
                                                                </form>
                                                            </div>
                                                        </div>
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