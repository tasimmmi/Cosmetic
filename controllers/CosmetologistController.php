<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../lib/Database.php';
require_once __DIR__ . '/../lib/Session.php';
require_once __DIR__ . '/../models/Cosmetologist.php';
require_once __DIR__ . '/../models/Service.php';
require_once __DIR__ . '/../models/Booking.php';
require_once __DIR__ . '/../models/Schedule.php';

class CosmetologistController {
    private $session;
    private $db;
    private $cosmetologistModel;
    private $serviceModel;
    private $bookingModel;
    private $scheduleModel;
    private $profileId;
    
    public function __construct() {
        $this->session = new Session();
        $this->db = Database::getInstance();
        
        if (!$this->session->isLoggedIn() || $this->session->getUserRole() !== 'cosmetologist') {
            header('Location: /login.php');
            exit;
        }
        
        $this->profileId = $this->session->getProfileId();
        $this->cosmetologistModel = new Cosmetologist();
        $this->serviceModel = new Service();
        $this->bookingModel = new Booking();
        $this->scheduleModel = new Schedule();
    }
    
    public function handleRequest() {
        $action = $_GET['action'] ?? 'dashboard';
        
        switch ($action) {
            case 'dashboard':
                $this->dashboard();
                break;
            case 'services':
                $this->services();
                break;
            case 'schedule':
                $this->schedule();
                break;
            case 'bookings':
                $this->bookings();
                break;
            case 'reports':
                $this->reports();
                break;
            case 'card':
                $this->card();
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
        $profile = $this->cosmetologistModel->getById($this->profileId);
        
        // Используем представления из БД
        $todayBookings = $this->db->fetchAll(
            "SELECT * FROM v_today_booking_details WHERE cosmetologist_id = ?",
            [$this->profileId]
        );
        
        $pendingCount = $this->db->fetchOne(
            "SELECT COUNT(*) as count FROM Books 
             WHERE cosmetologist_id = ? AND status = 'pending'",
            [$this->profileId]
        )['count'];
        
        $cardUrl = $this->cosmetologistModel->getCardUrl($this->profileId);
        
        require_once __DIR__ . '/../views/cosmetologist/dashboard.php';
    }
    
    public function services() {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (isset($_POST['action'])) {
                switch ($_POST['action']) {
                    case 'add':
                        $this->serviceModel->create($this->profileId, [
                            'service' => $_POST['service'],
                            'duration' => $_POST['duration'],
                            'break_time' => $_POST['break_time'] ?? '00:00:00',
                            'price' => $_POST['price'],
                            'description' => $_POST['description'] ?? ''
                        ]);
                        break;
                        
                    case 'edit':
                        $this->serviceModel->update($_POST['id'], [
                            'service' => $_POST['service'],
                            'duration' => $_POST['duration'],
                            'break_time' => $_POST['break_time'] ?? '00:00:00',
                            'price' => $_POST['price'],
                            'description' => $_POST['description'] ?? ''
                        ]);
                        break;
                        
                    case 'delete':
                        $this->serviceModel->delete($_POST['id']);
                        break;
                        
                    case 'update_prices':
                        // Используем хранимую процедуру из БД
                        $this->db->query(
                            "CALL sp_update_prices(?, ?)",
                            [$this->profileId, $_POST['percentage']]
                        );
                        $this->session->setFlash('success', "Цены успешно обновлены на {$_POST['percentage']}%");
                        break;
                }
                
                header('Location: /cosmetologist/services.php');
                exit;
            }
        }
        
        $services = $this->cosmetologistModel->getServices($this->profileId);
        require_once __DIR__ . '/../views/cosmetologist/services.php';
    }
    
    public function schedule() {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (isset($_POST['add_schedule'])) {
                // Триггер activity_check_schedule проверит активность
                $this->db->query(
                    "INSERT INTO Schedule (cosmetologist_id, begin_time, end_time) 
                     VALUES (?, ?, ?)",
                    [
                        $this->profileId,
                        $_POST['begin_date'] . ' ' . $_POST['begin_time'],
                        $_POST['end_date'] . ' ' . $_POST['end_time']
                    ]
                );
            }
            
            if (isset($_POST['toggle_active'])) {
                $this->db->query(
                    "UPDATE Schedule SET active = ? WHERE id = ?",
                    [$_POST['active'], $_POST['schedule_id']]
                );
            }
            
            header('Location: /cosmetologist/schedule.php');
            exit;
        }
        
        // Получаем расписание
        $schedule = $this->db->fetchAll(
            "SELECT * FROM Schedule 
             WHERE cosmetologist_id = ? 
             AND end_time > NOW() 
             ORDER BY begin_time",
            [$this->profileId]
        );
        
        // Используем представление из БД
        $availableSlots = $this->db->fetchAll(
            "SELECT * FROM v_available_time 
             WHERE cosmetologist_id = ? 
             ORDER BY begin_time",
            [$this->profileId]
        );
        
        require_once __DIR__ . '/../views/cosmetologist/schedule.php';
    }
    
    public function bookings() {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (isset($_POST['confirm_booking'])) {
                // Используем хранимую процедуру из БД
                $this->db->query(
                    "CALL sp_confirmation_id(?)",
                    [$_POST['booking_id']]
                );
            }
            
            if (isset($_POST['cancel_booking'])) {
                $this->db->query(
                    "UPDATE Books SET status = 'cancelled' WHERE id = ?",
                    [$_POST['booking_id']]
                );
            }
            
            if (isset($_POST['complete_booking'])) {
                $this->db->query(
                    "UPDATE Books SET status = 'completed' WHERE id = ?",
                    [$_POST['booking_id']]
                );
            }
            
            if (isset($_POST['reschedule'])) {
                // Используем хранимую процедуру из БД
                $this->db->query(
                    "CALL sp_reschedule_booking(?, ?)",
                    [$_POST['booking_id'], $_POST['new_time']]
                );
            }
            
            $status = $_GET['status'] ?? 'all';
            header('Location: /cosmetologist/bookings.php' . ($status !== 'all' ? "?status=$status" : ''));
            exit;
        }
        
        $status = $_GET['status'] ?? 'all';
        
        // Используем представление из БД
        $bookings = $this->db->fetchAll(
            "SELECT * FROM v_full_booking_details 
             WHERE cosmetologist_id = ? 
             " . ($status !== 'all' ? "AND booking_status = ?" : "") . "
             ORDER BY booking_date DESC, booking_time DESC",
            $status !== 'all' ? [$this->profileId, $status] : [$this->profileId]
        );
        
        // Статистика
        $stats = $this->db->fetchOne(
            "SELECT 
                COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending,
                COUNT(CASE WHEN status = 'confirmed' THEN 1 END) as confirmed,
                COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed,
                COUNT(CASE WHEN status = 'cancelled' THEN 1 END) as cancelled
             FROM Books WHERE cosmetologist_id = ?",
            [$this->profileId]
        );
        
        require_once __DIR__ . '/../views/cosmetologist/bookings.php';
    }
    
    public function reports() {
        $startDate = $_GET['start_date'] ?? date('Y-m-01');
        $endDate = $_GET['end_date'] ?? date('Y-m-t');
        
        // Используем хранимую процедуру из БД
        $financialReport = $this->db->fetchAll(
            "CALL sp_get_financial_report(?, ?)",
            [$startDate, $endDate]
        );
        
        // Используем представления из БД
        $lastMonthProfit = $this->db->fetchAll("SELECT * FROM v_last_month_profit");
        $inventoryStats = $this->db->fetchAll("SELECT * FROM v_inventory_statictic");
        $outOfStock = $this->db->fetchAll("SELECT * FROM v_material_out_of_stock");
        
        // Завтрашние записи через представление
        $tomorrowBookings = $this->db->fetchAll(
            "SELECT * FROM v_pending_tommorow_booking WHERE cosmetologist_id = ?",
            [$this->profileId]
        );
        
        require_once __DIR__ . '/../views/cosmetologist/reports.php';
    }
    
    public function card() {
        $profile = $this->cosmetologistModel->getById($this->profileId);
        
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $socialData = [
                'instagram_url' => $_POST['instagram_url'] ?? '',
                'telegram_url' => $_POST['telegram_url'] ?? '',
                'whatsapp_url' => $_POST['whatsapp_url'] ?? ''
            ];
            
            $this->cosmetologistModel->updateSocial($this->profileId, $socialData);
            $profile = $this->cosmetologistModel->getById($this->profileId);
            
            $this->session->setFlash('success', 'Данные успешно сохранены!');
            header('Location: /cosmetologist/card.php');
            exit;
        }
        
        $cardUrl = $this->cosmetologistModel->getCardUrl($this->profileId);
        require_once __DIR__ . '/../views/cosmetologist/card.php';
    }
    
    public function profile() {
        $profile = $this->cosmetologistModel->getById($this->profileId);
        
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $updateData = [
                'first_name' => $_POST['first_name'],
                'last_name' => $_POST['last_name'],
                'phone' => $_POST['phone'],
                'address' => $_POST['address'] ?? ''
            ];
            
            $this->cosmetologistModel->updateProfile($this->profileId, $updateData);
            
            $this->session->setFlash('success', 'Профиль успешно обновлен!');
            header('Location: /cosmetologist/profile.php');
            exit;
        }
        
        require_once __DIR__ . '/../views/cosmetologist/profile.php';
    }
}
?>