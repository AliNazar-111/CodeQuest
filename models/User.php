<?php
require_once 'config/database.php';

class User {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
    }
    
    public function register($username, $email, $password, $fullName) {
        // Check if user already exists
        if ($this->userExists($username, $email)) {
            return ['success' => false, 'message' => 'Username or email already exists'];
        }
        
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        
        try {
            $stmt = $this->db->prepare("
                INSERT INTO users (username, email, password, full_name) 
                VALUES (?, ?, ?, ?)
            ");
            
            $stmt->execute([$username, $email, $hashedPassword, $fullName]);
            
            $userId = $this->db->lastInsertId();
            $this->initializeUserProgress($userId);
            
            return ['success' => true, 'message' => 'Registration successful', 'user_id' => $userId];
            
        } catch (PDOException $e) {
            return ['success' => false, 'message' => 'Registration failed: ' . $e->getMessage()];
        }
    }
    
    public function login($username, $password) {
        try {
            $stmt = $this->db->prepare("
                SELECT id, username, email, password, full_name, role, xp_points, level, streak_days 
                FROM users 
                WHERE (username = ? OR email = ?) AND is_active = 1
            ");
            
            $stmt->execute([$username, $username]);
            $user = $stmt->fetch();
            
            if ($user && password_verify($password, $user['password'])) {
                // Update last activity
                $this->updateLastActivity($user['id']);
                
                // Remove password from returned data
                unset($user['password']);
                
                return ['success' => true, 'user' => $user];
            }
            
            return ['success' => false, 'message' => 'Invalid credentials'];
            
        } catch (PDOException $e) {
            return ['success' => false, 'message' => 'Login failed: ' . $e->getMessage()];
        }
    }
    
    public function getUserById($id) {
        try {
            $stmt = $this->db->prepare("
                SELECT id, username, email, full_name, avatar_url, role, xp_points, level, streak_days, last_activity
                FROM users 
                WHERE id = ? AND is_active = 1
            ");
            
            $stmt->execute([$id]);
            return $stmt->fetch();
            
        } catch (PDOException $e) {
            return false;
        }
    }
    
    private function userExists($username, $email) {
        $stmt = $this->db->prepare("
            SELECT COUNT(*) FROM users 
            WHERE username = ? OR email = ?
        ");
        $stmt->execute([$username, $email]);
        return $stmt->fetchColumn() > 0;
    }
    
    private function initializeUserProgress($userId) {
        $stmt = $this->db->prepare("SELECT id FROM languages WHERE is_active = 1");
        $stmt->execute();
        $languages = $stmt->fetchAll();
        
        foreach ($languages as $language) {
            $stmt = $this->db->prepare("
                INSERT INTO user_progress (user_id, language_id) 
                VALUES (?, ?)
            ");
            $stmt->execute([$userId, $language['id']]);
        }
    }
    
    private function updateLastActivity($userId) {
        $stmt = $this->db->prepare("
            UPDATE users 
            SET last_activity = CURDATE() 
            WHERE id = ?
        ");
        $stmt->execute([$userId]);
    }
}
?>
