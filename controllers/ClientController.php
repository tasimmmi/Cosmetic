<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../lib/Database.php';
require_once __DIR__ . '/../lib/Session.php';
require_once __DIR__ . '/../models/Client.php';
require_once __DIR__ . '/../models/Booking.php';

class ClientController {
    private $session;
    private $db;
    private $clientModel;
    private $bookingModel;
    private $profileId;
    
    public function __construct() {
        $this->session = new Session();
        $this->db = Database::getInstance();
        
        if (!$this->session->isLoggedIn() || $this->session->getUserRole() !== 'client') {
            header('Location: /login.php');
            exit;
        }
        
        $this->profileId = $this->session->getProfileId();
        $this->clientModel = new Client();
        $this->bookingModel = new Booking();
    }
    
    public function handleRequest() {
        $action = $_GET['action'] ?? 'dashboard';
        
        switch ($action) {
            case 'dashboard':
                $this->dashboard();
                break;
            case 'bookings':
                $this->bookings();
                break;
            case 'history':
                $this->history();
                break;
            case 'profile':
                $this->profile();
                break;
            default:
                $this->dashboard();
                break;
        }
    }
    
    public function dashboard() {
        $profile = $this->clientModel->getById($this->profileId);
        $bookings = $this->bookingModel->getClientBookings($this->profileId);
        
        require_once __DIR__ . '/../views/client/dashboard.php';
    }
    
    public function bookings() {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (isset($_POST['confirm'])) {
                // Используем хранимую процедуру из БД
                $this->db->query(
                    "CALL sp_confirmation_id(?)",
                    [$_POST['booking_id']]
                );
            }
            
            if (isset($_POST['cancel'])) {
                $this->db->query(
                    "UPDATE Books SET status = 'cancelled', 
                     description = CONCAT(COALESCE(description, ''), '\nПричина отмены: ', ?) 
                     WHERE id = ?",
                    [$_POST['reason'] ?? '', $_POST['booking_id']]
                );
            }
            
            $this->session->setFlash('success', 'Действие выполнено успешно!');
            header('Location: /client/bookings.php');
            exit;
        }
        
        $bookings = $this->bookingModel->getClientBookings($this->profileId);
        require_once __DIR__ . '/../views/client/bookings.php';
    }
    
    public function history() {
        // Используем представление из БД
        $history = $this->db->fetchAll(
            "SELECT * FROM v_client_history 
             WHERE client_id = ? 
             ORDER BY visit_date DESC",
            [$this->profileId]
        );
        
        require_once __DIR__ . '/../views/client/history.php';
    }
    
    public function profile() {
        $profile = $this->clientModel->getById($this->profileId);
        
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $updateData = [
                'fullname' => $_POST['fullname'],
                'phone' => $_POST['phone'],
                'communication' => $_POST['communication']
            ];
            
            $this->clientModel->updateProfile($this->profileId, $updateData);
            
            $this->session->setFlash('success', 'Профиль успешно обновлен!');
            header('Location: /client/profile.php');
            exit;
        }
        
        require_once __DIR__ . '/../views/client/profile.php';
    }
}
?>