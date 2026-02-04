<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../lib/Database.php';
require_once __DIR__ . '/../lib/Session.php';
require_once __DIR__ . '/../models/Cosmetologist.php';
require_once __DIR__ . '/../models/Booking.php';

class PublicController {
    private $session;
    private $db;
    
    public function __construct() {
        $this->session = new Session();
        $this->db = Database::getInstance();
    }
    
    public function handleRequest() {
        $action = $_GET['action'] ?? 'index';
        
        switch ($action) {
            case 'card':
                $this->card();
                break;
            case 'book':
                $this->book();
                break;
            case 'find':
                $this->findCosmetologists();
                break;
            default:
                $this->index();
                break;
        }
    }
    
    public function index() {
        if ($this->session->isLoggedIn()) {
            $this->redirectByRole();
            return;
        }
        
        require_once __DIR__ . '/../views/public/home.php';
    }
    
    public function card() {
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
        
        // Получаем услуги
        $services = $cosmetologistModel->getServices($cosmetologist['id']);
        
        // Получаем доступные слоты через представление из БД
        $availableSlots = $this->db->fetchAll(
            "SELECT * FROM v_available_time 
             WHERE cosmetologist_id = ? 
             AND DATE(begin_time) >= CURDATE()
             ORDER BY begin_time",
            [$cosmetologist['id']]
        );
        
        // Обработка записи
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['book_service'])) {
            $bookingModel = new Booking();
            
            try {
                // Создаем клиента (гостя)
                $clientId = $this->createGuestClient($_POST);
                
                // Создаем запись (триггер book_insert проверит доступность)
                $this->db->query(
                    "INSERT INTO Books (cosmetologist_id, service_id, schedule, client_id, description) 
                     VALUES (?, ?, ?, ?, ?)",
                    [
                        $cosmetologist['id'],
                        $_POST['service_id'],
                        $_POST['schedule_time'],
                        $clientId,
                        $_POST['description'] ?? ''
                    ]
                );
                
                $this->session->setFlash('success', 'Запись успешно создана! Мы свяжемся с вами для подтверждения.');
                header("Location: /card.php?cosmetologist=$slug");
                exit;
                
            } catch (Exception $e) {
                $this->session->setFlash('error', 'Ошибка при создании записи: ' . $e->getMessage());
            }
        }
        
        require_once __DIR__ . '/../views/public/card.php';
    }
    
    public function book() {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $cosmetologistId = $_POST['cosmetologist_id'] ?? 0;
            $serviceId = $_POST['service_id'] ?? 0;
            $scheduleTime = $_POST['schedule_time'] ?? '';
            
            if (!$cosmetologistId || !$serviceId || !$scheduleTime) {
                $this->session->setFlash('error', 'Недостаточно данных для записи');
                header('Location: /');
                exit;
            }
            
            // Перенаправляем на страницу визитки косметолога
            $cosmetologistModel = new Cosmetologist();
            $cosmetologist = $cosmetologistModel->getById($cosmetologistId);
            
            if ($cosmetologist) {
                $slug = strtolower($cosmetologist['first_name']) . '-' . strtolower($cosmetologist['last_name']);
                header("Location: /card.php?cosmetologist=$slug&service=$serviceId&time=$scheduleTime");
                exit;
            }
        }
        
        header('Location: /');
        exit;
    }
    
    public function findCosmetologists() {
        $search = $_GET['search'] ?? '';
        $page = max(1, intval($_GET['page'] ?? 1));
        $limit = 10;
        $offset = ($page - 1) * $limit;
        
        $cosmetologistModel = new Cosmetologist();
        
        if ($search) {
            $cosmetologists = $this->db->fetchAll(
                "SELECT c.*, u.email 
                 FROM Cosmetologist c 
                 JOIN Users u ON c.user_id = u.id 
                 WHERE CONCAT(c.first_name, ' ', c.last_name) LIKE ? 
                 OR c.service LIKE ?
                 ORDER BY c.rating DESC 
                 LIMIT ? OFFSET ?",
                ["%$search%", "%$search%", $limit, $offset]
            );
            
            $total = $this->db->fetchOne(
                "SELECT COUNT(*) as count 
                 FROM Cosmetologist c 
                 WHERE CONCAT(c.first_name, ' ', c.last_name) LIKE ? 
                 OR c.service LIKE ?",
                ["%$search%", "%$search%"]
            )['count'];
        } else {
            $cosmetologists = $cosmetologistModel->getAll($limit, $offset);
            $total = $this->db->fetchOne("SELECT COUNT(*) as count FROM Cosmetologist")['count'];
        }
        
        $totalPages = ceil($total / $limit);
        
        require_once __DIR__ . '/../views/public/find.php';
    }
    
    private function createGuestClient($data) {
        // Создаем клиента без пользователя
        $this->db->query(
            "INSERT INTO Clients (fullname, phone, communication) 
             VALUES (?, ?, ?)",
            [
                $data['client_name'],
                $data['client_phone'],
                $data['communication'] ?? 'phone'
            ]
        );
        
        return $this->db->lastInsertId();
    }
    
    private function redirectByRole() {
        $role = $this->session->getUserRole();
        
        if ($role === 'cosmetologist') {
            header('Location: /cosmetologist/dashboard.php');
        } elseif ($role === 'client') {
            header('Location: /client/dashboard.php');
        } else {
            header('Location: /');
        }
        exit;
    }
}
?>