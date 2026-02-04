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
$materialsModel = new Material();
$procurementsModel = new Procurement();

// Определяем текущую активную вкладку
$activeTab = $_GET['tab'] ?? 'inventory';

// Обработка POST запросов
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_material'])) {
        try {
            // Добавляем материал
            $materialId = $materialsModel->add(
                $_POST['material_name'],
                isset($_POST['is_stock']),
                isset($_POST['is_mutable'])
            );
            
            // Добавляем первую закупку с указанной ценой
            if (isset($_POST['initial_price']) && $_POST['initial_price'] > 0) {
                $procurementsModel->add($materialId, $_POST['initial_price'], $profileId);
            }
            
            $_SESSION['success_message'] = 'Материал успешно добавлен с первой закупкой';
        } catch (Exception $e) {
            $_SESSION['error_message'] = 'Ошибка: ' . $e->getMessage();
        }
        header('Location: material.php?tab=materials');
        exit;
    }
    
    if (isset($_POST['add_procurement'])) {
        try {
            $procurementsModel->add(
                $_POST['material_id'],
                $_POST['price'],
                $profileId
            );
            
            // Обновляем статус наличия материала
            $materialsModel->updateStockStatus($_POST['material_id'], 1);
            
            $_SESSION['success_message'] = 'Закупка успешно добавлена';
        } catch (Exception $e) {
            $_SESSION['error_message'] = 'Ошибка: ' . $e->getMessage();
        }
        header('Location: material.php?tab=procurements');
        exit;
    }
    
    if (isset($_POST['update_stock'])) {
        try {
            $materialsModel->updateStockStatus($_POST['material_id'], $_POST['is_stock']);
            $_SESSION['success_message'] = 'Статус наличия обновлен';
        } catch (Exception $e) {
            $_SESSION['error_message'] = 'Ошибка: ' . $e->getMessage();
        }
        header('Location: material.php?tab=' . $activeTab);
        exit;
    }
    
    if (isset($_POST['delete_material'])) {
        try {
            $materialsModel->delete($_POST['material_id']);
            $_SESSION['success_message'] = 'Материал успешно удален';
        } catch (Exception $e) {
            $_SESSION['error_message'] = 'Ошибка: ' . $e->getMessage();
        }
        header('Location: material.php?tab=materials');
        exit;
    }
    
    if (isset($_POST['delete_procurement'])) {
        try {
            $procurementsModel->delete($_POST['procurement_id'], $profileId);
            $_SESSION['success_message'] = 'Закупка успешно удалена';
        } catch (Exception $e) {
            $_SESSION['error_message'] = 'Ошибка: ' . $e->getMessage();
        }
        header('Location: material.php?tab=procurements');
        exit;
    }
}

// Получение данных с передачей profileId
$inventoryStatistics = $materialsModel->getInventoryStatistics($profileId);
$outOfStockMaterials = $materialsModel->getOutOfStock($profileId);
$allMaterials = $materialsModel->getAll($profileId);
$allProcurements = $procurementsModel->getAll($profileId);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Материалы и закупки - <?= SITE_NAME ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .in-stock { border-left: 4px solid #28a745; background-color: #f8fff9; }
        .out-of-stock { border-left: 4px solid #dc3545; background-color: #fff5f5; }
        .mutable { background-color: #fff3cd; }
        .tab-pane { padding-top: 20px; }
        .price-up { color: #dc3545; }
        .price-down { color: #28a745; }
        .stat-card { border: none; border-radius: 10px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
    </style>
</head>
<body>
   <?php include '../layouts/header.php'; ?>
    
    <div class="container-fluid">
        <div class="row">
            <?php include '../layouts/sidebar.php'; ?>
            
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 py-4">
                <h1 class="h2 mb-4">Материалы и закупки</h1>
                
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
                
                <!-- Навигационные вкладки -->
                <nav>
                    <div class="nav nav-tabs" id="nav-tab" role="tablist">
                        <button class="nav-link <?= $activeTab === 'inventory' ? 'active' : '' ?>" 
                                id="nav-inventory-tab" data-bs-toggle="tab" 
                                data-bs-target="#nav-inventory" type="button" role="tab">
                            <i class="fas fa-boxes"></i> Статистика инвентаря
                        </button>
                        <button class="nav-link <?= $activeTab === 'outofstock' ? 'active' : '' ?>" 
                                id="nav-outofstock-tab" data-bs-toggle="tab" 
                                data-bs-target="#nav-outofstock" type="button" role="tab">
                            <i class="fas fa-exclamation-triangle"></i> Отсутствующие материалы
                            <?php if (!empty($outOfStockMaterials)): ?>
                                <span class="badge bg-danger"><?= count($outOfStockMaterials) ?></span>
                            <?php endif; ?>
                        </button>
                        <button class="nav-link <?= $activeTab === 'materials' ? 'active' : '' ?>" 
                                id="nav-materials-tab" data-bs-toggle="tab" 
                                data-bs-target="#nav-materials" type="button" role="tab">
                            <i class="fas fa-list"></i> Все материалы
                        </button>
                        <button class="nav-link <?= $activeTab === 'procurements' ? 'active' : '' ?>" 
                                id="nav-procurements-tab" data-bs-toggle="tab" 
                                data-bs-target="#nav-procurements" type="button" role="tab">
                            <i class="fas fa-shopping-cart"></i> Закупки
                        </button>
                    </div>
                </nav>
                
                <div class="tab-content" id="nav-tabContent">
                    
                    <!-- Вкладка 1: Статистика инвентаря -->
                    <div class="tab-pane fade <?= $activeTab === 'inventory' ? 'show active' : '' ?>" 
                         id="nav-inventory" role="tabpanel">

                        <div class="row">
                            <div class="col-md-6">
                                <div class="card stat-card mb-4">
                                    <div class="card-body">
                                        <h6 class="card-title text-muted">Материалов всего</h6>
                                        <h2 class="display-6"><?= count($inventoryStatistics) ?></h2>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="card stat-card mb-4">
                                    <div class="card-body">
                                        <h6 class="card-title text-muted">В наличии</h6>
                                        <h2 class="display-6 text-success">
                                            <?= count(array_filter($inventoryStatistics, fn($item) => $item['is_stock'] === 'В наличии')) ?>
                                        </h2>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="card mb-4">
                            <div class="card-header">
                                <h5 class="mb-0">
                                    <i class="fas fa-chart-bar"></i> Статистика материалов
                                    <small class="text-muted">(Представление v_inventory_statictic)</small>
                                </h5>
                            </div>
                            <div class="card-body">
                                <?php if (empty($inventoryStatistics)): ?>
                                    <div class="alert alert-info">
                                        Нет данных о материалах
                                    </div>
                                <?php else: ?>
                                    <div class="table-responsive">
                                        <table class="table table-hover table-striped">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Материал</th>
                                                    <th>Наличие</th>
                                                    <th>Последняя закупка</th>
                                                    <th>Последняя цена</th>
                                                    <th>Средняя цена</th>
                                                    <th>Максимальная цена</th>
                                                    <th>Кол-во закупок</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($inventoryStatistics as $item): ?>
                                                    <tr class="<?= $item['is_stock'] === 'В наличии' ? 'in-stock' : 'out-of-stock' ?>">
                                                        <td><strong><?= htmlspecialchars($item['material']) ?></strong></td>
                                                        <td>
                                                            <span class="badge <?= $item['is_stock'] === 'В наличии' ? 'bg-success' : 'bg-danger' ?>">
                                                                <?= $item['is_stock'] ?>
                                                            </span>
                                                        </td>
                                                        <td><?= $item['last_procurement'] ?: 'Нет данных' ?></td>
                                                        <td><?= $item['last_price'] ?></td>
                                                        <td><?= $item['average_price'] ?></td>
                                                        <td><?= $item['max_price'] ?></td>
                                                        <td>
                                                            <span class="badge bg-info"><?= $item['procurements_count'] ?></span>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Вкладка 2: Отсутствующие материалы -->
                    <div class="tab-pane fade <?= $activeTab === 'outofstock' ? 'show active' : '' ?>" 
                         id="nav-outofstock" role="tabpanel">
                        
                        <div class="card mb-4">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h5 class="mb-0">
                                    <i class="fas fa-exclamation-circle"></i> Материалы, которых нет в наличии
                                    <small class="text-muted">(Представление v_material_out_of_stock)</small>
                                </h5>
                                <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#addMaterialModal">
                                    <i class="fas fa-plus"></i> Добавить материал
                                </button>
                            </div>
                            <div class="card-body">
                                <?php if (empty($outOfStockMaterials)): ?>
                                    <div class="alert alert-success">
                                        <i class="fas fa-check-circle"></i> Все материалы в наличии!
                                    </div>
                                <?php else: ?>
                                    <div class="alert alert-warning">
                                        <i class="fas fa-exclamation-triangle"></i> 
                                        Найдено <?= count($outOfStockMaterials) ?> материалов, которых нет в наличии
                                    </div>
                                    
                                    <div class="table-responsive">
                                        <table class="table table-hover">
                                            <thead>
                                                <tr>
                                                    <th>Материал</th>
                                                    <th>Общий</th>
                                                    <th>Действия</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($outOfStockMaterials as $material): ?>
                                                    <tr class="out-of-stock <?= $material['is_mutable'] ? 'mutable' : '' ?>">
                                                        <td>
                                                            <strong><?= htmlspecialchars($material['material_name']) ?></strong>
                                                        </td>
                                                        <td>
                                                            <?php if ($material['is_mutable']): ?>
                                                                <span class="badge bg-warning">Общий</span>
                                                            <?php else: ?>
                                                                <span class="badge bg-secondary">Личный</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td>
                                                            <button class="btn btn-sm btn-success update-stock-btn" 
                                                                    data-material-id="<?= $material['material_id'] ?>"
                                                                    data-material-name="<?= htmlspecialchars($material['material_name']) ?>">
                                                                <i class="fas fa-check"></i> Отметить в наличии
                                                            </button>
                                                            <button class="btn btn-sm btn-outline-primary" 
                                                                    data-bs-toggle="modal" 
                                                                    data-bs-target="#addProcurementModal"
                                                                    data-material-id="<?= $material['material_id'] ?>"
                                                                    data-material-name="<?= htmlspecialchars($material['material_name']) ?>">
                                                                <i class="fas fa-shopping-cart"></i> Добавить закупку
                                                            </button>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Вкладка 3: Все материалы -->
                    <div class="tab-pane fade <?= $activeTab === 'materials' ? 'show active' : '' ?>" 
                         id="nav-materials" role="tabpanel">
                        
                        <div class="card mb-4">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h5 class="mb-0">
                                    <i class="fas fa-list"></i> Все материалы
                                </h5>
                                <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#addMaterialModal">
                                    <i class="fas fa-plus"></i> Добавить материал
                                </button>
                            </div>
                            <div class="card-body">
                                <?php if (empty($allMaterials)): ?>
                                    <div class="alert alert-info">
                                        Нет материалов. Добавьте первый материал.
                                    </div>
                                <?php else: ?>
                                    <div class="table-responsive">
                                        <table class="table table-hover">
                                            <thead>
                                                <tr>
                                                    <th>Материал</th>
                                                    <th>Наличие</th>
                                                    <th>Общий</th>
                                                    <th>Последняя цена</th>
                                                    <th>Кол-во закупок</th>
                                                    <th>Действия</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($allMaterials as $material): 
                                                    // Получаем последнюю цену
                                                    $lastPrice = $procurementsModel->getLastPrice($material['id'], $profileId);
                                                    // Получаем количество закупок
                                                    $procurementCount = count($procurementsModel->getByMaterial($material['id'], $profileId));
                                                ?>
                                                    <tr class="<?= $material['is_stock'] ? 'in-stock' : 'out-of-stock' ?>">
                                                        <td>
                                                            <strong><?= htmlspecialchars($material['material']) ?></strong>
                                                        </td>
                                                        <td>
                                                            <form method="POST" class="d-inline">
                                                                <input type="hidden" name="update_stock" value="1">
                                                                <input type="hidden" name="material_id" value="<?= $material['id'] ?>">
                                                                <input type="hidden" name="is_stock" value="<?= $material['is_stock'] ? 0 : 1 ?>">
                                                                <button type="submit" class="btn btn-sm <?= $material['is_stock'] ? 'btn-success' : 'btn-danger' ?>">
                                                                    <?= $material['is_stock'] ? 'В наличии' : 'Отсутствует' ?>
                                                                </button>
                                                            </form>
                                                        </td>
                                                        <td>
                                                            <?php if ($material['is_mutable']): ?>
                                                                <span class="badge bg-info">Да</span>
                                                            <?php else: ?>
                                                                <span class="badge bg-secondary">Нет</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td>
                                                            <?php if ($lastPrice > 0): ?>
                                                                <span class="badge bg-success"><?= number_format($lastPrice, 2) ?> BYN</span>
                                                            <?php else: ?>
                                                                <span class="badge bg-warning">Нет закупок</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td>
                                                            <span class="badge bg-info"><?= $procurementCount ?></span>
                                                        </td>
                                                        <td>
                                                            <div class="btn-group btn-group-sm" role="group">
                                                                <?php if ($procurementCount == 0): ?>
                                                                    <button class="btn btn-outline-warning" 
                                                                            data-bs-toggle="modal" 
                                                                            data-bs-target="#addFirstProcurementModal"
                                                                            data-material-id="<?= $material['id'] ?>"
                                                                            data-material-name="<?= htmlspecialchars($material['material']) ?>">
                                                                        <i class="fas fa-money-bill-wave"></i> Добавить первую цену
                                                                    </button>
                                                                <?php else: ?>
                                                                    <button class="btn btn-outline-primary" 
                                                                            data-bs-toggle="modal" 
                                                                            data-bs-target="#addProcurementModal"
                                                                            data-material-id="<?= $material['id'] ?>"
                                                                            data-material-name="<?= htmlspecialchars($material['material']) ?>">
                                                                        <i class="fas fa-shopping-cart"></i> Новая закупка
                                                                    </button>
                                                                <?php endif; ?>
                                                                <button class="btn btn-outline-warning"
                                                                        data-bs-toggle="modal"
                                                                        data-bs-target="#editMaterialModal"
                                                                        data-material-id="<?= $material['id'] ?>"
                                                                        data-material-name="<?= htmlspecialchars($material['material']) ?>"
                                                                        data-is-stock="<?= $material['is_stock'] ?>"
                                                                        data-is-mutable="<?= $material['is_mutable'] ?>">
                                                                    <i class="fas fa-edit"></i>
                                                                </button>
                                                                <form method="POST" class="d-inline" onsubmit="return confirm('Удалить материал?')">
                                                                    <input type="hidden" name="delete_material" value="1">
                                                                    <input type="hidden" name="material_id" value="<?= $material['id'] ?>">
                                                                    <button type="submit" class="btn btn-outline-danger">
                                                                        <i class="fas fa-trash"></i>
                                                                    </button>
                                                                </form>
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
                    </div>
                    
                    <!-- Вкладка 4: Закупки -->
                    <div class="tab-pane fade <?= $activeTab === 'procurements' ? 'show active' : '' ?>" 
                         id="nav-procurements" role="tabpanel">
                        
                        <!-- Фильтр по датам -->
                        <div class="card mb-4">
                            <div class="card-header">
                                <h6 class="mb-0">Фильтр закупок по дате</h6>
                            </div>
                            <div class="card-body">
                                <form method="GET" class="row g-3">
                                    <input type="hidden" name="tab" value="procurements">
                                    
                                    <div class="col-md-4">
                                        <label for="start_date" class="form-label">Начальная дата</label>
                                        <input type="date" class="form-control" id="start_date" name="start_date" 
                                               value="<?= $_GET['start_date'] ?? date('Y-m-01') ?>">
                                    </div>
                                    
                                    <div class="col-md-4">
                                        <label for="end_date" class="form-label">Конечная дата</label>
                                        <input type="date" class="form-control" id="end_date" name="end_date" 
                                               value="<?= $_GET['end_date'] ?? date('Y-m-d') ?>">
                                    </div>
                                    
                                    <div class="col-md-4 d-flex align-items-end">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fas fa-filter"></i> Применить фильтр
                                        </button>
                                    </div>
                                </form>
                                
                                <?php if (isset($_GET['start_date']) && isset($_GET['end_date'])): 
                                    $filteredProcurements = $procurementsModel->getTotalByPeriod($_GET['start_date'], $_GET['end_date'], $profileId);
                                ?>
                                    <?php if (!empty($filteredProcurements)): ?>
                                        <div class="mt-4">
                                            <h6>Результаты фильтрации:</h6>
                                            <div class="table-responsive">
                                                <table class="table table-sm">
                                                    <thead>
                                                        <tr>
                                                            <th>Месяц</th>
                                                            <th>Материал</th>
                                                            <th>Кол-во закупок</th>
                                                            <th>Сумма</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php foreach ($filteredProcurements as $item): ?>
                                                            <tr>
                                                                <td><?= $item['month'] ?></td>
                                                                <td><?= $item['material'] ?: 'Не указан' ?></td>
                                                                <td><?= $item['total_count'] ?></td>
                                                                <td><?= number_format($item['total_amount'], 2) ?> BYN</td>
                                                            </tr>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <div class="card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h5 class="mb-0">
                                    <i class="fas fa-shopping-cart"></i> История закупок
                                </h5>
                                <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#addProcurementModal">
                                    <i class="fas fa-plus"></i> Добавить закупку
                                </button>
                            </div>
                            <div class="card-body">
                                <?php if (empty($allProcurements)): ?>
                                    <div class="alert alert-info">
                                        Нет данных о закупках. Добавьте первую закупку.
                                    </div>
                                <?php else: ?>
                                    <div class="table-responsive">
                                        <table class="table table-hover">
                                            <thead>
                                                <tr>
                                                    <th>Дата</th>
                                                    <th>Материал</th>
                                                    <th>Цена</th>
                                                    <th>Действия</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($allProcurements as $procurement): 
                                                    $lastPrice = $procurementsModel->getLastPrice($procurement['material_id'], $profileId);
                                                    $priceDiff = $lastPrice - $procurement['price'];
                                                ?>
                                                    <tr>
                                                        <td>
                                                            <?= date('d.m.Y', strtotime($procurement['date'])) ?><br>
                                                            <small class="text-muted"><?= date('H:i', strtotime($procurement['date'])) ?></small>
                                                        </td>
                                                        <td>
                                                            <?php if ($procurement['material']): ?>
                                                                <strong><?= htmlspecialchars($procurement['material']) ?></strong>
                                                            <?php else: ?>
                                                                <span class="text-muted">Материал удален</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td>
                                                            <span class="h6"><?= number_format($procurement['price'], 2) ?> BYN</span><br>
                                                            <?php if ($priceDiff > 0): ?>
                                                                <small class="text-success">
                                                                    <i class="fas fa-arrow-up"></i> +<?= number_format($priceDiff, 2) ?> BYN
                                                                </small>
                                                            <?php elseif ($priceDiff < 0): ?>
                                                                <small class="text-danger">
                                                                    <i class="fas fa-arrow-down"></i> <?= number_format($priceDiff, 2) ?> BYN
                                                                </small>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td>
                                                            <form method="POST" class="d-inline" onsubmit="return confirm('Удалить запись о закупке?')">
                                                                <input type="hidden" name="delete_procurement" value="1">
                                                                <input type="hidden" name="procurement_id" value="<?= $procurement['id'] ?>">
                                                                <button type="submit" class="btn btn-sm btn-outline-danger">
                                                                    <i class="fas fa-trash"></i>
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
                    </div>
                    
                </div>
            </main>
        </div>
    </div>

    <!-- Модальное окно: Добавить материал с ценой -->
    <div class="modal fade" id="addMaterialModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Добавить новый материал</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="add_material" value="1">
                        
                        <div class="mb-3">
                            <label for="material_name" class="form-label">Название материала <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="material_name" name="material_name" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="initial_price" class="form-label">Начальная цена (BYN) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="number" class="form-control" id="initial_price" name="initial_price" 
                                       step="0.01" min="0.01" value="0.00" required>
                                <span class="input-group-text">BYN</span>
                            </div>
                            <div class="form-text">Цена первой закупки материала</div>
                        </div>
                        
                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="is_stock" name="is_stock" value="1" checked>
                                <label class="form-check-label" for="is_stock">
                                    В наличии
                                </label>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="is_mutable" name="is_mutable" value="1">
                                <label class="form-check-label" for="is_mutable">
                                    Общий (доступен всем косметологам)
                                </label>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Отмена</button>
                        <button type="submit" class="btn btn-primary">Добавить материал</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Модальное окно: Добавить первую закупку для существующего материала -->
    <div class="modal fade" id="addFirstProcurementModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Добавить первую закупку</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" id="addFirstProcurementForm">
                    <div class="modal-body">
                        <input type="hidden" name="add_procurement" value="1">
                        <input type="hidden" name="material_id" id="first_procurement_material_id">
                        
                        <div class="mb-3">
                            <label class="form-label">Материал</label>
                            <input type="text" class="form-control" id="first_procurement_material_name" readonly>
                        </div>
                        
                        <div class="mb-3">
                            <label for="first_procurement_price" class="form-label">Цена закупки (BYN) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="number" class="form-control" id="first_procurement_price" name="price" 
                                       step="0.01" min="0.01" required>
                                <span class="input-group-text">BYN</span>
                            </div>
                            <div class="form-text">Первая закупка материала</div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Отмена</button>
                        <button type="submit" class="btn btn-primary">Добавить закупку</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Модальное окно: Добавить закупку -->
    <div class="modal fade" id="addProcurementModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Добавить закупку</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="add_procurement" value="1">
                        
                        <div class="mb-3">
                            <label for="modal_material_id" class="form-label">Материал <span class="text-danger">*</span></label>
                            <select class="form-control" id="modal_material_id" name="material_id" required>
                                <option value="">Выберите материал</option>
                                <?php foreach ($allMaterials as $material): ?>
                                    <option value="<?= $material['id'] ?>"><?= htmlspecialchars($material['material']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label for="price" class="form-label">Цена (BYN) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="number" class="form-control" id="price" name="price" 
                                       step="0.01" min="0.01" required>
                                <span class="input-group-text">BYN</span>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Отмена</button>
                        <button type="submit" class="btn btn-primary">Добавить закупку</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Модальное окно: Редактировать материал -->
    <div class="modal fade" id="editMaterialModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Редактировать материал</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" id="editMaterialForm">
                    <div class="modal-body">
                        <input type="hidden" name="edit_material" value="1">
                        <input type="hidden" name="material_id" id="edit_material_id">
                        
                        <div class="mb-3">
                            <label for="edit_material_name" class="form-label">Название материала</label>
                            <input type="text" class="form-control" id="edit_material_name" name="material_name" required>
                        </div>
                        
                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="edit_is_stock" name="is_stock" value="1">
                                <label class="form-check-label" for="edit_is_stock">
                                    В наличии
                                </label>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="edit_is_mutable" name="is_mutable" value="1">
                                <label class="form-check-label" for="edit_is_mutable">
                                    Общий
                                </label>
                            </div>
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

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Обработка модальных окон
        document.addEventListener('DOMContentLoaded', function() {
            // Обработка кнопок для добавления закупки
            const addProcurementModal = document.getElementById('addProcurementModal');
            if (addProcurementModal) {
                addProcurementModal.addEventListener('show.bs.modal', function(event) {
                    const button = event.relatedTarget;
                    const materialId = button.getAttribute('data-material-id');
                    const materialName = button.getAttribute('data-material-name');
                    
                    if (materialId) {
                        const materialSelect = document.getElementById('modal_material_id');
                        materialSelect.value = materialId;
                    }
                });
            }
            
            // Обработка кнопок для добавления первой закупки
            const addFirstProcurementModal = document.getElementById('addFirstProcurementModal');
            if (addFirstProcurementModal) {
                addFirstProcurementModal.addEventListener('show.bs.modal', function(event) {
                    const button = event.relatedTarget;
                    const materialId = button.getAttribute('data-material-id');
                    const materialName = button.getAttribute('data-material-name');
                    
                    document.getElementById('first_procurement_material_id').value = materialId;
                    document.getElementById('first_procurement_material_name').value = materialName;
                });
            }
            
            // Обработка кнопок для редактирования материала
            const editMaterialModal = document.getElementById('editMaterialModal');
            if (editMaterialModal) {
                editMaterialModal.addEventListener('show.bs.modal', function(event) {
                    const button = event.relatedTarget;
                    const materialId = button.getAttribute('data-material-id');
                    const materialName = button.getAttribute('data-material-name');
                    const isStock = button.getAttribute('data-is-stock') === '1';
                    const isMutable = button.getAttribute('data-is-mutable') === '1';
                    
                    document.getElementById('edit_material_id').value = materialId;
                    document.getElementById('edit_material_name').value = materialName;
                    document.getElementById('edit_is_stock').checked = isStock;
                    document.getElementById('edit_is_mutable').checked = isMutable;
                });
            }
            
            // Обработка кнопок обновления статуса наличия
            const updateStockButtons = document.querySelectorAll('.update-stock-btn');
            updateStockButtons.forEach(button => {
                button.addEventListener('click', function() {
                    const materialId = this.getAttribute('data-material-id');
                    const materialName = this.getAttribute('data-material-name');
                    
                    if (confirm(`Отметить материал "${materialName}" как "В наличии"?`)) {
                        // Создаем скрытую форму для отправки
                        const form = document.createElement('form');
                        form.method = 'POST';
                        form.style.display = 'none';
                        
                        const input1 = document.createElement('input');
                        input1.type = 'hidden';
                        input1.name = 'update_stock';
                        input1.value = '1';
                        
                        const input2 = document.createElement('input');
                        input2.type = 'hidden';
                        input2.name = 'material_id';
                        input2.value = materialId;
                        
                        const input3 = document.createElement('input');
                        input3.type = 'hidden';
                        input3.name = 'is_stock';
                        input3.value = '1';
                        
                        form.appendChild(input1);
                        form.appendChild(input2);
                        form.appendChild(input3);
                        document.body.appendChild(form);
                        form.submit();
                    }
                });
            });
            
            // Подсветка активной вкладки в URL
            const urlParams = new URLSearchParams(window.location.search);
            const activeTab = urlParams.get('tab') || 'inventory';
            const tabButton = document.querySelector(`[data-bs-target="#nav-${activeTab}"]`);
            if (tabButton) {
                tabButton.classList.add('active');
            }
            
            // Фокус на поле цены при открытии модального окна добавления материала
            const addMaterialModal = document.getElementById('addMaterialModal');
            if (addMaterialModal) {
                addMaterialModal.addEventListener('shown.bs.modal', function() {
                    document.getElementById('initial_price').focus();
                });
            }
        });
    </script>
</body>
</html>