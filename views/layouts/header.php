<?php
// Загружаем конфигурацию
require_once '../../config/constants.php';

// Проверяем, существует ли сессия
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Получаем данные косметолога
$profile = [];
if (isset($_SESSION['user_id']) && $_SESSION['user_role'] === 'cosmetologist') {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    $stmt = $conn->prepare("SELECT first_name, last_name FROM Cosmetologist WHERE id = ?");
    $stmt->bind_param("i", $_SESSION['profile_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $profile = $result->fetch_assoc();
    $conn->close();
}
?>
<nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold text-primary" href="/">
            <i class="fas fa-spa me-2"></i><?= SITE_NAME ?>
        </a>
        
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto">
                <?php if (isset($_SESSION['user_id']) && $_SESSION['user_role'] === 'cosmetologist'): ?>
                    <li class="nav-item">
                        <span class="nav-link text-dark">
                            <i class="fas fa-user-cog me-1"></i>
                            <?= htmlspecialchars($profile['first_name'] ?? 'Косметолог') ?>
                        </span>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="/logout.php">
                            <i class="fas fa-sign-out-alt me-1"></i>Выход
                        </a>
                    </li>
                <?php else: ?>
                    <li class="nav-item">
                        <a class="nav-link" href="/login.php">
                            <i class="fas fa-sign-in-alt me-1"></i>Вход
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="/register.php">
                            <i class="fas fa-user-plus me-1"></i>Регистрация
                        </a>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>