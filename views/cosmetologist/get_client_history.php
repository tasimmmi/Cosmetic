<?php
require_once '../../config/constants.php';
require_once '../../autoload.php';

header('Content-Type: application/json');

$session = new Session();
if (!$session->isLoggedIn() || $session->getUserRole() !== 'cosmetologist') {
    echo json_encode(['success' => false, 'message' => 'Доступ запрещен']);
    exit;
}

$profileId = $session->getProfileId();

// Проверяем параметры
if (!isset($_GET['client_id']) || !is_numeric($_GET['client_id'])) {
    echo json_encode(['success' => false, 'message' => 'Неверный ID клиента']);
    exit;
}

$clientId = (int)$_GET['client_id'];

try {
    $clientModel = new Client();
    $clientDetails = $clientModel->getById($clientId);
    
    if (!$clientDetails) {
        echo json_encode(['success' => false, 'message' => 'Клиент не найден']);
        exit;
    }
    
    $clientHistory = $clientModel->getClientHistory($clientId, $profileId);
    $clientStats = $clientModel->getClientStats($clientId, $profileId);
    
    echo json_encode([
        'success' => true,
        'client' => $clientDetails,
        'history' => $clientHistory,
        'stats' => $clientStats
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Ошибка сервера: ' . $e->getMessage()
    ]);
}