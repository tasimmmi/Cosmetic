<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../lib/Database.php';
require_once __DIR__ . '/../lib/Session.php';
require_once __DIR__ . '/../lib/Auth.php';

class AuthController {
    private $auth;
    private $session;
    
    public function __construct() {
        $this->auth = new Auth();
        $this->session = new Session();
    }
    
    public function handleRequest() {
        $action = $_GET['action'] ?? 'index';
        
        switch ($action) {
            case 'register':
                $this->register();
                break;
            case 'login':
                $this->login();
                break;
            case 'logout':
                $this->logout();
                break;
            case 'verify':
                $this->verify();
                break;
            default:
                $this->index();
                break;
        }
    }
    
    public function index() {
        if ($this->session->isLoggedIn()) {
            $this->redirectByRole();
        } else {
            header('Location: /index.php');
            exit;
        }
    }
    
    public function register() {
        if ($this->session->isLoggedIn()) {
            $this->redirectByRole();
            return;
        }
        
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $email = filter_var($_POST['email'], FILTER_SANITIZE_EMAIL);
            $password = $_POST['password'];
            $confirmPassword = $_POST['confirm_password'];
            $role = $_POST['role'];
            
            $errors = [];
            
            if ($password !== $confirmPassword) {
                $errors[] = 'Пароли не совпадают';
            }
            
            if (strlen($password) < 6) {
                $errors[] = 'Пароль должен содержать минимум 6 символов';
            }
            
            if ($role === 'cosmetologist') {
                if (empty($_POST['first_name']) || empty($_POST['last_name'])) {
                    $errors[] = 'Заполните имя и фамилию';
                }
                
                $userData = [
                    'first_name' => $_POST['first_name'],
                    'last_name' => $_POST['last_name'],
                    'phone' => $_POST['phone'],
                    'address' => $_POST['address'] ?? ''
                ];
            } else {
                if (empty($_POST['fullname'])) {
                    $errors[] = 'Заполните ФИО';
                }
                
                $userData = [
                    'fullname' => $_POST['fullname'],
                    'phone' => $_POST['phone']
                ];
            }
            
            if (empty($errors)) {
                $result = $this->auth->register($email, $password, $userData, $role);
                
                if ($result['success']) {
                    $this->session->setFlash('success', 
                        'Регистрация успешна! Проверьте вашу почту для подтверждения email.');
                    header('Location: /login.php');
                    exit;
                } else {
                    $errors[] = 'Ошибка регистрации: ' . $result['error'];
                }
            }
            
            $this->session->setFlash('errors', $errors);
            header('Location: /register.php?role=' . $role);
            exit;
        }
        
        // Отображение формы регистрации
        $role = $_GET['role'] ?? 'client';
        require_once __DIR__ . '/../views/auth/register.php';
    }
    
    public function login() {
        if ($this->session->isLoggedIn()) {
            $this->redirectByRole();
            return;
        }
        
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $email = filter_var($_POST['email'], FILTER_SANITIZE_EMAIL);
            $password = $_POST['password'];
            
            $result = $this->auth->login($email, $password);
            
            if ($result['success']) {
                $this->redirectByRole($result['role']);
            } else {
                $this->session->setFlash('error', 'Ошибка входа: ' . $result['error']);
                header('Location: /login.php');
                exit;
            }
        }
        
        require_once __DIR__ . '/../views/auth/login.php';
    }
    
    public function logout() {
        $this->auth->logout();
        header('Location: /');
        exit;
    }
    
    public function verify() {
        $token = $_GET['token'] ?? '';
        
        if (empty($token)) {
            $this->session->setFlash('error', 'Токен верификации не предоставлен');
            header('Location: /register.php');
            exit;
        }
        
        $result = $this->auth->verifyEmail($token);
        
        if ($result['success']) {
            $this->session->setFlash('success', 'Email успешно подтвержден! Теперь вы можете войти в систему.');
            header('Location: /login.php');
        } else {
            $this->session->setFlash('error', 'Ошибка верификации: ' . $result['error']);
            header('Location: /register.php');
        }
        exit;
    }
    
    private function redirectByRole($role = null) {
        if (!$role) {
            $role = $this->session->getUserRole();
        }
        
        if ($role === 'cosmetologist') {
            header('Location: /cosmetologist/dashboard.php');
        } elseif ($role === 'client') {
            header('Location: /client/dashboard.php');
        } else {
            header('Location: /');
        }
        exit;
    }
}
?>