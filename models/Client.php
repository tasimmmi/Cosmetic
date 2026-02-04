<?php
class Client {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    public function getById($id) {
        $sql = "SELECT c.*, u.email FROM Clients c 
                JOIN Users u ON c.user_id = u.id 
                WHERE c.id = ?";
        return $this->db->fetchOne($sql, [$id]);
    }
    
    public function getByUserId($userId) {
        $sql = "SELECT * FROM Clients WHERE user_id = ?";
        return $this->db->fetchOne($sql, [$userId]);
    }
    
    public function updateProfile($id, $data) {
        $sql = "UPDATE Clients SET 
                fullname = ?, 
                phone = ?, 
                communication = ? 
                WHERE id = ?";
        
        return $this->db->query($sql, [
            $data['fullname'],
            $data['phone'],
            $data['communication'],
            $id
        ]);
    }
    
    public function create($data) {
        $sql = "INSERT INTO Clients (creator_id, fullname, phone, communication) 
                VALUES (?, ?, ?, ?)";
        
        $result = $this->db->query($sql, [
            $data['creator_id'],
            $data['fullname'],
            $data['phone'],
            $data['communication']
        ]);
        
        if ($result) {
            return $this->db->getLastInsertId();
        }
        
        return false;
    }
    public function getCosmetologistClients($cosmetologistId, $search = '', $sort = 'recent') {
        $sql = "SELECT 
                    c.id as client_id,
                    c.fullname,
                    c.phone,
                    c.communication,
                    c.creator_id,
                    u.email,
                    COUNT(b.id) as visit_count,
                    COALESCE(SUM(CASE WHEN b.status = 'completed' THEN s.price ELSE 0 END), 0) as total_spent,
                    MAX(b.schedule) as last_visit,
                    CASE 
                        WHEN MAX(b.schedule) >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1
                        ELSE 0
                    END as is_active
                FROM Clients c
                LEFT JOIN Users u ON c.user_id = u.id
                LEFT JOIN Books b ON c.id = b.client_id AND b.cosmetologist_id = ?
                LEFT JOIN Services s ON b.service_id = s.id
                WHERE c.creator_id = ? OR EXISTS (
                    SELECT 1 FROM Books b2 
                    WHERE b2.client_id = c.id 
                    AND b2.cosmetologist_id = ?
                )";
        
        $params = [$cosmetologistId, $cosmetologistId, $cosmetologistId];
        
        if (!empty($search)) {
            $sql .= " AND (c.fullname LIKE ? OR c.phone LIKE ?)";
            $searchTerm = "%{$search}%";
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }
        
        $sql .= " GROUP BY c.id, c.fullname, c.phone, c.communication, c.creator_id, u.email";
        
        switch ($sort) {
            case 'frequent':
                $sql .= " ORDER BY visit_count DESC";
                break;
            case 'name':
                $sql .= " ORDER BY c.fullname ASC";
                break;
            case 'revenue':
                $sql .= " ORDER BY total_spent DESC";
                break;
            case 'recent':
            default:
                $sql .= " ORDER BY 
                          CASE WHEN last_visit IS NULL THEN 1 ELSE 0 END, 
                          last_visit DESC";
                break;
        }
        
        return $this->db->fetchAll($sql, $params);
    }
    
    /**
     * Получить историю записей клиента у конкретного косметолога
     */
    public function getClientHistory($clientId, $cosmetologistId)
    {
        $query = "
            SELECT 
                b.id as booking_id,
                b.schedule,
                s.service,
                s.price,
                b.status,
                b.description,
                DATE(b.schedule) as visit_date,
                TIME(b.schedule) as visit_time
            FROM Books b
            INNER JOIN Services s ON b.service_id = s.id
            WHERE b.client_id = ? AND b.cosmetologist_id = ?
            ORDER BY b.schedule DESC
        ";
        
        return $this->db->fetchAll($query, [$clientId, $cosmetologistId]);
    }
    
    /**
     * Получить статистику по клиенту
     */
    public function getClientStatistics($cosmetologistId) {
        $sql = "SELECT 
                    COUNT(DISTINCT c.id) as total_clients,
                    COALESCE(AVG(stats.visit_count), 0) as avg_visits,
                    COALESCE(AVG(stats.total_spent), 0) as avg_revenue
                FROM Clients c
                LEFT JOIN (
                    SELECT 
                        client_id,
                        COUNT(*) as visit_count,
                        SUM(s.price) as total_spent
                    FROM Books b
                    JOIN Services s ON b.service_id = s.id
                    WHERE b.cosmetologist_id = ? 
                    AND b.status = 'completed'
                    GROUP BY client_id
                ) stats ON c.id = stats.client_id
                WHERE c.creator_id = ? OR EXISTS (
                    SELECT 1 FROM Books b2 
                    WHERE b2.client_id = c.id 
                    AND b2.cosmetologist_id = ?
                )";
        
        return $this->db->fetchOne($sql, [$cosmetologistId, $cosmetologistId, $cosmetologistId]);
    }
    public function getClientDetails($clientId, $cosmetologistId = null) {
        $sql = "SELECT 
                    c.*,
                    u.email,
                    COUNT(b.id) as total_bookings,
                    SUM(CASE WHEN b.status = 'completed' THEN s.price ELSE 0 END) as total_spent
                FROM Clients c
                LEFT JOIN Users u ON c.user_id = u.id
                LEFT JOIN Books b ON c.id = b.client_id";
        
        if ($cosmetologistId) {
            $sql .= " AND b.cosmetologist_id = ?";
        }
        
        $sql .= " LEFT JOIN Services s ON b.service_id = s.id
                WHERE c.id = ?";
        
        if ($cosmetologistId) {
            $sql .= " AND (c.creator_id = ? OR b.cosmetologist_id = ?)";
            return $this->db->fetchOne($sql, [$clientId, $cosmetologistId, $cosmetologistId]);
        }
        
        return $this->db->fetchOne($sql, [$clientId]);
    }
}
?>