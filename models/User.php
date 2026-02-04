<?php
class User {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    public function getById($id) {
        $sql = "SELECT * FROM Users WHERE id = ?";
        return $this->db->fetchOne($sql, [$id]);
    }
    
    public function getByEmail($email) {
        $sql = "SELECT * FROM Users WHERE email = ?";
        return $this->db->fetchOne($sql, [$email]);
    }
}
?>