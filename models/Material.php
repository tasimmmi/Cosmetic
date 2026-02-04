<?php
class Material {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    /**
     * Получить все материалы
     */
    public function getAll($cosmetologID) {
        $sql = "SELECT * FROM Materials WHERE cosmetologist_id=? OR is_mutable = TRUE ORDER BY material";
        return $this->db->fetchAll($sql, [$cosmetologID]);
    }
    
    /**
     * Получить статистику по инвентарю
     */
    public function getInventoryStatistics($cosmetologID) {
        $sql = "SELECT * FROM v_inventory_statictic WHERE cosmetologist_id=? OR is_mutable = TRUE";
        return $this->db->fetchAll($sql, [$cosmetologID]);
    }
    
    /**
     * Получить материалы которых нет в наличии
     */
    public function getOutOfStock($cosmetologID) {
        $sql = "SELECT * FROM v_material_out_of_stock WHERE cosmetologist_id=? OR is_mutable = TRUE";
        return $this->db->fetchAll($sql, [$cosmetologID]);
    }
    
    /**
     * Добавить новый материал
     */
    public function add($material, $isStock = false, $isMutable = true) {
        $sql = "INSERT INTO Materials (material, is_stock, is_mutable) 
                VALUES (?, ?, ?)";
        $this->db->query($sql, [$material, $isStock ? 1 : 0, $isMutable ? 1 : 0]);
        
        // Возвращаем ID созданного материала
        return $this->db->lastInsertId();
    }
    
    /**
     * Обновить статус наличия материала
     */
    public function updateStockStatus($materialId, $isStock) {
        $sql = "UPDATE Materials SET is_stock = ? WHERE id = ?";
        return $this->db->query($sql, [$isStock ? 1 : 0, $materialId]);
    }
    
    /**
     * Получить материал по ID
     */
    public function getById($id) {
        $sql = "SELECT * FROM Materials WHERE id = ?";
        return $this->db->fetchOne($sql, [$id]);
    }
    
    /**
     * Обновить материал
     */
    public function update($id, $material, $isStock, $isMutable) {
        $sql = "UPDATE Materials SET material = ?, is_stock = ?, is_mutable = ? 
                WHERE id = ?";
        return $this->db->query($sql, [$material, $isStock ? 1 : 0, $isMutable ? 1 : 0, $id]);
    }
    
    /**
     * Удалить материал
     */
    public function delete($id) {
        // Сначала проверяем, есть ли связанные закупки
        $checkSql = "SELECT COUNT(*) as count FROM Procurements WHERE material_id = ?";
        $result = $this->db->fetchOne($checkSql, [$id]);
        
        if ($result && $result['count'] > 0) {
            throw new Exception("Нельзя удалить материал, так как есть связанные закупки");
        }
        
        $sql = "DELETE FROM Materials WHERE id = ?";
        return $this->db->query($sql, [$id]);
    }
}
?>