<?php
class Schedule {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    public function add($cosmetologistId, $beginTime, $endTime) {
        $sql = "INSERT INTO Schedule (cosmetologist_id, begin_time, end_time) 
                VALUES (?, ?, ?)";
        
        return $this->db->query($sql, [$cosmetologistId, $beginTime, $endTime]);
    }
    
    public function updateActivity($scheduleId, $active) {
        $sql = "UPDATE Schedule SET active = ? WHERE id = ?";
        return $this->db->query($sql, [$active, $scheduleId]);
    }
    
    public function getByCosmetologist($cosmetologistId, $date = null) {
        $sql = "SELECT * FROM Schedule 
                WHERE cosmetologist_id = ? ";
        
        if ($date) {
            $sql .= "AND DATE(begin_time) = ? ";
            $sql .= "ORDER BY begin_time";
            return $this->db->fetchAll($sql, [$cosmetologistId, $date]);
        } else {
            $sql .= "AND end_time > NOW() ORDER BY begin_time";
            return $this->db->fetchAll($sql, [$cosmetologistId]);
        }
    }
    
    public function getAvailableSlots($cosmetologistId) {
        // Используем представление из БД
        $sql = "SELECT * FROM v_available_time 
                WHERE cosmetologist_id = ? 
                ORDER BY begin_time";
        
        return $this->db->fetchAll($sql, [$cosmetologistId]);
    }
    
}
?>