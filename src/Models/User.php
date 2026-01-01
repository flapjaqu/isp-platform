<?php

namespace ISP\Models;

use PDO;
use PDOException;

class User {
    private $db;
    
    // User properties
    public $id;
    public $email;
    public $password_hash;
    public $first_name;
    public $last_name;
    public $phone;
    public $role;
    public $status;
    public $created_at;
    public $updated_at;
    public $last_login;

    public function __construct($db) {
        $this->db = $db;
    }

    /**
     * Create a new user
     */
    public function create() {
        $query = 'INSERT INTO users 
                 (email, password_hash, first_name, last_name, phone, role, status)
                 VALUES (:email, :password_hash, :first_name, :last_name, :phone, :role, :status)';
        
        $stmt = $this->db->prepare($query);
        
        // Sanitize data
        $this->email = htmlspecialchars(strip_tags($this->email));
        $this->first_name = htmlspecialchars(strip_tags($this->first_name));
        $this->last_name = htmlspecialchars(strip_tags($this->last_name));
        $this->phone = htmlspecialchars(strip_tags($this->phone));
        $this->role = htmlspecialchars(strip_tags($this->role));
        $this->status = htmlspecialchars(strip_tags($this->status));
        
        // Bind data
        $stmt->bindParam(':email', $this->email);
        $stmt->bindParam(':password_hash', $this->password_hash);
        $stmt->bindParam(':first_name', $this->first_name);
        $stmt->bindParam(':last_name', $this->last_name);
        $stmt->bindParam(':phone', $this->phone);
        $stmt->bindParam(':role', $this->role);
        $stmt->bindParam(':status', $this->status);
        
        // Execute query
        if($stmt->execute()) {
            $this->id = $this->db->lastInsertId();
            return true;
        }
        
        // Print error if something goes wrong
        printf("Error: %s.\n", $stmt->error);
        return false;
    }

    /**
     * Get user by email
     */
    public function getByEmail($email) {
        $query = 'SELECT * FROM users WHERE email = :email LIMIT 1';
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':email', $email);
        $stmt->execute();
        
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if($row) {
            $this->id = $row['id'];
            $this->email = $row['email'];
            $this->password_hash = $row['password_hash'];
            $this->first_name = $row['first_name'];
            $this->last_name = $row['last_name'];
            $this->phone = $row['phone'];
            $this->role = $row['role'];
            $this->status = $row['status'];
            $this->created_at = $row['created_at'];
            $this->updated_at = $row['updated_at'];
            $this->last_login = $row['last_login'];
            
            return $this;
        }
        
        return null;
    }
    
    /**
     * Update last login timestamp
     */
    public function updateLastLogin() {
        $query = 'UPDATE users SET last_login = NOW() WHERE id = :id';
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':id', $this->id);
        
        return $stmt->execute();
    }
    
    /**
     * Verify password
     */
    public function verifyPassword($password) {
        return password_verify($password, $this->password_hash);
    }
    
    /**
     * Set password
     */
    public function setPassword($password) {
        $this->password_hash = password_hash($password, PASSWORD_BCRYPT);
    }
    
    /**
     * Check if user has a specific role
     */
    public function hasRole($role) {
        return $this->role === $role;
    }
    
    /**
     * Check if user is active
     */
    public function isActive() {
        return $this->status === 'active';
    }
}
