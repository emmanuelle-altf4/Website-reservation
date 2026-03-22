<?php
require_once __DIR__ . '/../config/database.php';

/**
 * Check if user is logged in
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

/**
 * Get current user data
 */
function getCurrentUser() {
    global $pdo;
    
    if (!isset($_SESSION['user_id'])) {
        return null;
    }
    
    try {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch();
        
        return $user ? $user : null;
    } catch (Exception $e) {
        error_log("Error getting current user: " . $e->getMessage());
        return null;
    }
}

/**
 * Redirect if not logged in
 */
function redirectIfNotLoggedIn() {
    if (!isLoggedIn()) {
        header('Location: ' . BASE_URL . '/login.php');
        exit;
    }
}

/**
 * Redirect if not admin/manager
 */
function redirectIfNotManager() {
    $user = getCurrentUser();
    if (!$user || !isset($user['role']) || $user['role'] !== 'manager') {
        header('Location: ' . BASE_URL . '/index.php');
        exit;
    }
}

/**
 * Redirect if not staff or manager
 */
function redirectIfNotStaff() {
    $user = getCurrentUser();
    if (!$user || !isset($user['role']) || !in_array($user['role'], ['staff', 'manager'])) {
        header('Location: ' . BASE_URL . '/index.php');
        exit;
    }
}

/**
 * Check if user has role
 */
function hasRole($role) {
    $user = getCurrentUser();
    return $user && isset($user['role']) && $user['role'] === $role;
}

/**
 * Hash password
 */
function hashPassword($password) {
    return password_hash($password, PASSWORD_DEFAULT);
}

/**
 * Verify password
 */
function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}
?>