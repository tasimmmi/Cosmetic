<?php
class Procurement {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    /**
     * Получить все закупки с информацией о материале
     */
    public function getAll($cosmetologist = null) {
        $sql = "SELECT p.*, m.material 
                FROM Procurements p 
                LEFT JOIN Materials m ON p.material_id = m.id 
                WHERE m.cosmetologist_id = ? OR m.is_mutable = TRUE
                ORDER BY p.date DESC";
        return $this->db->fetchAll($sql, [$cosmetologist]);
    }
    
    /**
     * Получить закупки по материалу
     */
    public function getByMaterial($materialId, $cosmetologist = null) {
        $sql = "SELECT p.*, m.material 
                FROM Procurements p 
                LEFT JOIN Materials m ON p.material_id = m.id 
                WHERE p.material_id = ? AND (m.cosmetologist_id = ? OR m.is_mutable = TRUE)
                ORDER BY p.date DESC";
        return $this->db->fetchAll($sql, [$materialId, $cosmetologist]);
    }
    
    /**
     * Добавить новую закупку
     */
    public function add($materialId, $price, $cosmetologist = null) {
        // Проверяем доступ к материалу перед добавлением
        $checkSql = "SELECT id FROM Materials 
                    WHERE id = ? AND (cosmetologist_id = ? OR is_mutable = TRUE)";
        $material = $this->db->fetchOne($checkSql, [$materialId, $cosmetologist]);
        
        if (!$material) {
            return false; // Нет доступа к материалу
        }
        
        $sql = "INSERT INTO Procurements (material_id, price) 
                VALUES (?, ?)";
        
        return $this->db->query($sql, [$materialId, $price]);
    }
    
    /**
     * Получить статистику по цене материала
     */
    public function getPriceStatistics($materialId, $cosmetologist = null) {
        $sql = "SELECT 
                    MIN(p.price) as min_price,
                    MAX(p.price) as max_price,
                    AVG(p.price) as avg_price,
                    COUNT(*) as total_purchases,
                    DATE_FORMAT(MIN(p.date), '%d.%m.%Y') as first_purchase,
                    DATE_FORMAT(MAX(p.date), '%d.%m.%Y') as last_purchase
                FROM Procurements p
                LEFT JOIN Materials m ON p.material_id = m.id
                WHERE p.material_id = ? AND (m.cosmetologist_id = ? OR m.is_mutable = TRUE)";
        return $this->db->fetchOne($sql, [$materialId, $cosmetologist]);
    }
    
    /**
     * Получить последнюю цену материала
     */
    public function getLastPrice($materialId, $cosmetologist = null) {
        $sql = "SELECT p.price FROM Procurements p
                LEFT JOIN Materials m ON p.material_id = m.id
                WHERE p.material_id = ? AND (m.cosmetologist_id = ? OR m.is_mutable = TRUE)
                ORDER BY p.date DESC 
                LIMIT 1";
        $result = $this->db->fetchOne($sql, [$materialId, $cosmetologist]);
        return $result ? $result['price'] : 0;
    }
    
    /**
     * Обновить закупку
     */
    public function update($id, $materialId, $price, $date, $cosmetologist = null) {
        // Проверяем доступ к материалу перед обновлением
        $checkSql = "SELECT id FROM Materials 
                    WHERE id = ? AND (cosmetologist_id = ? OR is_mutable = TRUE)";
        $material = $this->db->fetchOne($checkSql, [$materialId, $cosmetologist]);
        
        if (!$material) {
            return false; // Нет доступа к материалу
        }
        
        $sql = "UPDATE Procurements p
                LEFT JOIN Materials m ON p.material_id = m.id
                SET p.material_id = ?, p.price = ?, p.date = ? 
                WHERE p.id = ? AND (m.cosmetologist_id = ? OR m.is_mutable = TRUE)";
        return $this->db->query($sql, [$materialId, $price, $date, $id, $cosmetologist]);
    }
    
    /**
     * Удалить закупку
     */
    public function delete($id, $cosmetologist = null) {
        $sql = "DELETE p FROM Procurements p
                LEFT JOIN Materials m ON p.material_id = m.id
                WHERE p.id = ? AND (m.cosmetologist_id = ? OR m.is_mutable = TRUE)";
        return $this->db->query($sql, [$id, $cosmetologist]);
    }
    
    /**
     * Получить общую стоимость закупок за период
     */
    public function getTotalByPeriod($startDate, $endDate, $cosmetologist = null) {
        $sql = "SELECT 
                    SUM(p.price) as total_amount,
                    COUNT(*) as total_count,
                    DATE_FORMAT(p.date, '%Y-%m') as month,
                    m.material
                FROM Procurements p
                LEFT JOIN Materials m ON p.material_id = m.id
                WHERE p.date BETWEEN ? AND ? AND (m.cosmetologist_id = ? OR m.is_mutable = TRUE)
                GROUP BY MONTH(p.date), YEAR(p.date), m.material
                ORDER BY p.date DESC";
        return $this->db->fetchAll($sql, [$startDate, $endDate, $cosmetologist]);
    }
}
?>