<?php
class Cosmetologist {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    public function getById($id) {
        $sql = "SELECT c.*, u.email
                FROM Cosmetologist c 
                JOIN Users u ON c.user_id = u.id 
                WHERE c.id = ?";
        return $this->db->fetchOne($sql, [$id]);
    }
    
    public function getBySlug($slug) {
        $sql = "SELECT c.*, u.email
                FROM Cosmetologist c 
                JOIN Users u ON c.user_id = u.id 
                WHERE CONCAT(LOWER(c.first_name), '-', LOWER(c.last_name)) = ?";
        return $this->db->fetchOne($sql, [$slug]);
    }
    
    public function getByUserId($userId) {
        $sql = "SELECT * FROM Cosmetologist WHERE user_id = ?";
        return $this->db->fetchOne($sql, [$userId]);
    }
    
    public function updateProfile($id, $data) {
        $sql = "UPDATE Cosmetologist SET 
                first_name = ?, 
                last_name = ?, 
                phone = ?, 
                address = ? 
                WHERE id = ?";
        return $this->db->query($sql, [
            $data['first_name'],
            $data['last_name'],
            $data['phone'],
            $data['address']
        ]);
    }
    
    public function updateSocial($cosmetologistId, $data) {
        $sql = "INSERT INTO cosmetologist_social (cosmetologist_id, instagram_url, telegram_url, whatsapp_url) 
                VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE 
                instagram_url = VALUES(instagram_url),
                telegram_url = VALUES(telegram_url),
                whatsapp_url = VALUES(whatsapp_url)";
        
        return $this->db->query($sql, [
            $cosmetologistId,
            $data['instagram_url'] ?? null,
            $data['telegram_url'] ?? null,
            $data['whatsapp_url'] ?? null
        ]);
    }
    
    public function getServices($cosmetologistId) {
        $sql = "SELECT * FROM Services WHERE cosmetologist_id = ? ORDER BY service";
        return $this->db->fetchAll($sql, [$cosmetologistId]);
    }
    
    public function getAvailableSlots($cosmetologistId, $date = null) {
        if (!$date) {
            $date = date('Y-m-d');
        }
        
        // Используем представление из БД
        $sql = "SELECT * FROM v_available_time 
                WHERE cosmetologist_id = ? 
                AND DATE(begin_time) = ? 
                ORDER BY begin_time";
        
        return $this->db->fetchAll($sql, [$cosmetologistId, $date]);
    }
    
    public function getCardUrl($cosmetologistId) {
        $cosmetologist = $this->getById($cosmetologistId);
        if ($cosmetologist) {
            $slug = strtolower($cosmetologist['first_name']) . '-' . strtolower($cosmetologist['last_name']);
            return SITE_URL . "/card.php?cosmetologist=" . $slug;
        }
        return null;
    }
}
?>