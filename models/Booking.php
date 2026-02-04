<?php
class Booking {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    public function create($data) {
        // Используем триггер book_insert из БД
        $sql = "INSERT INTO Books (cosmetologist_id, service_id, schedule, client_id, description) 
                VALUES (?, ?, ?, ?, ?)";
        
        return $this->db->query($sql, [
            $data['cosmetologist_id'],
            $data['service_id'],
            $data['schedule'],
            $data['client_id'],
            $data['description'] ?? ''
        ]);
    }
    
    public function createForGuest($data) {
        // Создаем клиента без пользователя
        $sql = "INSERT INTO Clients (fullname, phone, communication) VALUES (?, ?, ?)";
        $this->db->query($sql, [
            $data['client_name'],
            $data['client_phone'],
            $data['communication'] ?? 'phone'
        ]);
        
        $clientId = $this->db->lastInsertId();
        return $this->create([
            'cosmetologist_id' => $data['cosmetologist_id'],
            'service_id' => $data['service_id'],
            'schedule' => $data['schedule'],
            'client_id' => $clientId,
            'description' => $data['description'] ?? ''
        ]);
    }
    
    public function confirm($bookingId) {
        $sql = "CALL sp_confirmation_id(?)";
        return $this->db->query($sql, [$bookingId]);
    }
    public function cancel($bookingId) {
        $sql = "UPDATE Books SET status = 'cancelled' WHERE id = ?";
        return $this->db->query($sql, [$bookingId]);
    }
    public function complete($bookingId) {
        $sql = "UPDATE Books SET status = 'completed' WHERE id = ?";
        return $this->db->query($sql, [$bookingId]);
    }
    
    public function getClientBookings($clientId) {
        $sql = "SELECT b.*, s.service, s.price, 
                CONCAT(c.first_name, ' ', c.last_name) as cosmetologist_name,
                CONCAT(c.first_name, '-', c.last_name) as cosmetologist_slug,
                c.phone as cosmetologist_phone
                FROM Books b
                JOIN Services s ON b.service_id = s.id
                JOIN Cosmetologist c ON b.cosmetologist_id = c.id
                WHERE b.client_id = ? 
                ORDER BY b.schedule DESC";
        
        return $this->db->fetchAll($sql, [$clientId]);
    }
    
    public function getHistory($clientId) {
        // Используем представление из БД
        $sql = "SELECT * FROM v_client_history WHERE client_id = ? ORDER BY visit_date DESC";
        return $this->db->fetchAll($sql, [$clientId]);
    }

    public function getTodayCosmetologistBookings($cosmetologisId, $status='all'){
        $sql = "SELECT * FROM v_today_booking_details 
            WHERE cosmetologist_id = ? 
            " . ($status !== 'all' ? "AND booking_status = ?" : "") . "
            ORDER BY booking_date DESC, booking_time DESC";
        return $this->db->fetchAll($sql, $status !== 'all' ? [$cosmetologisId, $status] : [$cosmetologisId]);
    }

    public function getTodayCosmetologistStatistic($cosmetologisId){
        $sql = "SELECT 
            COUNT(CASE WHEN booking_status = 'pending' THEN 1 END) as pending,
            COUNT(CASE WHEN booking_status = 'confirmed' THEN 1 END) as confirmed,
            COUNT(CASE WHEN booking_status = 'completed' THEN 1 END) as completed,
            COUNT(CASE WHEN booking_status = 'cancelled' THEN 1 END) as cancelled
            FROM v_today_booking_details WHERE cosmetologist_id = ?";
        return $this->db->fetchAll($sql, [$cosmetologisId]);
    }
    public function getClientBookingHistory($clientId, $cosmetologistId) {
        $sql = "SELECT 
                    b.id,
                    b.schedule,
                    b.status,
                    b.description,
                    b.created,
                    s.service,
                    s.price
                FROM Books b
                JOIN Services s ON b.service_id = s.id
                WHERE b.client_id = ?
                AND b.cosmetologist_id = ?
                ORDER BY b.schedule DESC";
        
        return $this->db->fetchAll($sql, [$clientId, $cosmetologistId]);
    }
    public function getBookings($cosmetologisId, $status='all'){
        $sql = "SELECT * FROM v_full_booking_details 
        WHERE cosmetologist_id = ? 
        " . ($status !== 'all' ? "AND booking_status = ?" : "") . "
        ORDER BY booking_date DESC, booking_time DESC";
        return $this->db->fetchAll($sql, $status !== 'all' ? [$cosmetologisId, $status] : [$cosmetologisId]);
    }
}
?>