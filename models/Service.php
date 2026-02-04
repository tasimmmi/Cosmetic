<?php
class Service {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    public function create($cosmetologistId, $data) {
        $sql = "INSERT INTO Services (cosmetologist_id, service, duration, break_time, price, description) 
                VALUES (?, ?, ?, ?, ?, ?)";
        
        return $this->db->query($sql, [
            $cosmetologistId,
            $data['service'],
            $data['duration'],
            $data['break_time'] ?? '00:00:00',
            $data['price'],
            $data['description'] ?? ''
        ]);
    }
    
    public function update($id, $data) {
        $sql = "UPDATE Services SET 
                service = ?, 
                duration = ?, 
                break_time = ?, 
                price = ?, 
                description = ? 
                WHERE id = ?";
        
        return $this->db->query($sql, [
            $data['service'],
            $data['duration'],
            $data['break_time'] ?? '00:00:00',
            $data['price'],
            $data['description'] ?? '',
            $id
        ]);
    }
    
    public function delete($id) {
        $sql = "DELETE FROM Services WHERE id = ?";
        return $this->db->query($sql, [$id]);
    }
    
    public function getById($id) {
        $sql = "SELECT s.*, CONCAT(c.first_name, ' ', c.last_name) as cosmetologist_name 
                FROM Services s 
                JOIN Cosmetologist c ON s.cosmetologist_id = c.id 
                WHERE s.id = ?";
        return $this->db->fetchOne($sql, [$id]);
    }

    public function updatePrices($cosmetologistId, $percentageChange) {
        try {
            $sql = "CALL sp_update_prices(?, ?)";
            $result = $this->db->query($sql, [
                (int)$cosmetologistId,
                (float)$percentageChange
            ]);
            
            return [
                'success' => true,
                'message' => 'Цены успешно обновлены',
            ];
            
        } catch (Exception $e) {
            error_log("Ошибка при обновлении цен: " . $e->getMessage());
            
            return [
                'success' => false,
                'message' => 'Ошибка при обновлении цен: ' . $e->getMessage(),
                'error' => $e->getMessage()
            ];
        }
    }
    public function getCosmetologistServices($cosmetologistId)
    {
        $query = "
            SELECT 
                id,
                service,
                duration,
                price,
                description
            FROM Services 
            WHERE cosmetologist_id = ?
            ORDER BY service
        ";
        
        return $this->db->fetchAll($query, [$cosmetologistId]);
    }
}
?>