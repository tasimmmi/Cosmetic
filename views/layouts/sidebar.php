<?php
$currentPage = basename($_SERVER['PHP_SELF']);
?>
<nav class="col-md-2 d-md-block bg-light sidebar">
    <div class="position-sticky pt-3">
        <ul class="nav flex-column">
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'dashboard.php' ? 'active' : '' ?>" href="dashboard.php">
                    <i class="fas fa-tachometer-alt me-2"></i>Главная
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'bookings.php' ? 'active' : '' ?>" href="bookings.php">
                    <i class="fas fa-calendar-check me-2"></i>Записи
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'schedule.php' ? 'active' : '' ?>" href="schedule.php">
                    <i class="fas fa-calendar-alt me-2"></i>Расписание
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'services.php' ? 'active' : '' ?>" href="services.php">
                    <i class="fas fa-spa me-2"></i>Услуги
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'clients.php' ? 'active' : '' ?>" href="clients.php">
                    <i class="fas fa-users me-2"></i>Клиенты
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'material.php' ? 'active' : '' ?>" href="material.php">
                    <i class="fas fa-box-open me-2"></i>Материалы
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'profile.php' ? 'active' : '' ?>" href="profile.php">
                    <i class="fas fa-user-cog me-2"></i>Профиль
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'reports.php' ? 'active' : '' ?>" href="reports.php">
                    <i class="fas fa-chart-bar me-2"></i>Отчеты
                </a>
            </li>
        </ul>
    
    </div>
</nav>