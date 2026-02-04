<?php
require_once 'Mailer.php';

class Auth {
    private $db;
    private $session;
    
    public function __construct() {
        $this->db = Database::getInstance();
        $this->session = new Session();
    }
    
    public function register($email, $password, $userData, $role = 'client') {
        // Проверяем email
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => 'Invalid email format'];
        }
        
        // Проверяем, существует ли email
        $sql = "SELECT id FROM Users WHERE email = ?";
        $existing = $this->db->fetchOne($sql, [$email]);
        if ($existing) {
            return ['success' => false, 'error' => 'Email already exists'];
        }
        
        // Генерируем соль и хэшируем пароль
        $salt = bin2hex(random_bytes(16));
        $hashedPassword = hash('sha256', $password . $salt);
        
        // Начинаем транзакцию
        $this->db->beginTransaction();
        
        try {
            // Создаем пользователя
            $sql = "INSERT INTO Users (email, password, salt) VALUES (?, ?, ?)";
            $this->db->query($sql, [$email, $hashedPassword, $salt]);
            $userId = $this->db->lastInsertId();
            
            // Создаем запись в соответствующей таблице
            if ($role === 'cosmetologist') {
                $sql = "INSERT INTO Cosmetologist (user_id, first_name, last_name, phone, address) 
                        VALUES (?, ?, ?, ?, ?)";
                $this->db->query($sql, [
                    $userId,
                    $userData['first_name'],
                    $userData['last_name'],
                    $userData['phone'],
                    $userData['address'] ?? ''
                ]);
                
                $profileId = $this->db->lastInsertId();
                
                // Создаем запись для социальных сетей
                $sql = "INSERT INTO cosmetologist_social (cosmetologist_id) VALUES (?)";
                $this->db->query($sql, [$profileId]);
            } else {
                $sql = "INSERT INTO Clients (user_id, fullname, phone) VALUES (?, ?, ?)";
                $this->db->query($sql, [
                    $userId,
                    $userData['fullname'],
                    $userData['phone']
                ]);
                $profileId = $this->db->lastInsertId();
            }
            
            // Генерируем токен верификации
            $token = bin2hex(random_bytes(32));
            $expires = date('Y-m-d H:i:s', strtotime('+24 hours'));
            
            $sql = "INSERT INTO verification_tokens (user_id, token, expires_at) VALUES (?, ?, ?)";
            $this->db->query($sql, [$userId, $token, $expires]);
            
            $this->db->commit();
            
            // Отправляем email с ссылкой верификации
            $verificationLink = SITE_URL . "/verify.php?token=" . $token;
            
            $mailer = new Mailer();
            $mailResult = $mailer->sendVerificationEmail($email, $verificationLink);
            
            if (!$mailResult) {
                error_log("Failed to send verification email to: $email");
            }
            
            return ['success' => true, 'user_id' => $userId, 'profile_id' => $profileId];
            
        } catch (Exception $e) {
            $this->db->rollback();
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
    
    public function login($email, $password) {
        $sql = "SELECT id, email, password, salt FROM Users WHERE email = ?";
        $user = $this->db->fetchOne($sql, [$email]);
        
        if (!$user) {
            return ['success' => false, 'error' => 'User not found'];
        }
        
        $hashedPassword = hash('sha256', $password . $user['salt']);
        
        if ($hashedPassword !== $user['password']) {
            return ['success' => false, 'error' => 'Invalid password'];
        }
        
        // Проверяем роль пользователя
        $cosmetologist = $this->db->fetchOne(
            "SELECT id FROM Cosmetologist WHERE user_id = ?",
            [$user['id']]
        );
        
        $client = $this->db->fetchOne(
            "SELECT id FROM Clients WHERE user_id = ?",
            [$user['id']]
        );
        
        if ($cosmetologist) {
            $role = 'cosmetologist';
            $profileId = $cosmetologist['id'];
        } elseif ($client) {
            $role = 'client';
            $profileId = $client['id'];
        } else {
            return ['success' => false, 'error' => 'Profile not found'];
        }
        
        // Устанавливаем сессию
        $this->session->set('user_id', $user['id']);
        $this->session->set('user_email', $user['email']);
        $this->session->set('user_role', $role);
        $this->session->set('profile_id', $profileId);
        
        return ['success' => true, 'role' => $role];
    }
    
    public function logout() {
        $this->session->destroy();
    }
    
    public function verifyEmail($token) {
        $sql = "SELECT user_id, expires_at FROM verification_tokens 
                WHERE token = ? AND used = 0";
        $tokenData = $this->db->fetchOne($sql, [$token]);
        
        if (!$tokenData) {
            return ['success' => false, 'error' => 'Invalid token'];
        }
        
        if (strtotime($tokenData['expires_at']) < time()) {
            return ['success' => false, 'error' => 'Token expired'];
        }
        
        // Помечаем токен как использованный
        $sql = "UPDATE verification_tokens SET used = 1 WHERE token = ?";
        $this->db->query($sql, [$token]);
        
        return ['success' => true, 'user_id' => $tokenData['user_id']];
    }
}
?>