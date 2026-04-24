<?php
/**
 * Authentication Logic
 * Handles session management, login, and logout functionality
 */

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Check if user is logged in
 * @return bool
 */
function isLoggedIn(): bool {
    return isset($_SESSION['loggedin']) && $_SESSION['loggedin'] === true;
}

/**
 * Require user to be logged in
 * Redirects to login page if not authenticated
 */
function requireLogin(): void {
    if (!isLoggedIn()) {
        header('Location: itso-login.php');
        exit;
    }
}

/**
 * Handle logout action
 * Destroys session and redirects to login page
 */
function handleLogout(): void {
    if (isset($_GET['action']) && $_GET['action'] == 'logout') {
        // Unset all session variables
        $_SESSION = array();
        
        // Destroy the session
        session_destroy();
        
        // Redirect to login page
        header('Location: itso-login.php');
        exit;
    }
}

/**
 * Attempt to login with credentials
 * @param string $username
 * @param string $password
 * @return array ['success' => bool, 'message' => string]
 */
function attemptLogin(string $username, string $password): array {
    // Simple validation
    if (empty($username) || empty($password)) {
        return [
            'success' => false,
            'message' => "Please enter both username and password"
        ];
    }
    
    // Check login credentials
    // For demo purposes, we'll use hardcoded credentials
    // In a real application, you should use a users table with hashed passwords
    if ($username === 'admin' && $password === 'qwertyuiop54321') {
        // Login successful
        $_SESSION['loggedin'] = true;
        $_SESSION['username'] = $username;
        
        return [
            'success' => true,
            'message' => "Login successful"
        ];
    } else {
        return [
            'success' => false,
            'message' => "Invalid username or password"
        ];
    }
}

/**
 * Get current logged in username
 * @return string|null
 */
function getCurrentUsername(): ?string {
    return $_SESSION['username'] ?? null;
}

/**
 * Redirect if already logged in
 * @param string $redirectUrl URL to redirect to if logged in
 */
function redirectIfLoggedIn(string $redirectUrl = 'server.php'): void {
    if (isLoggedIn()) {
        header('Location: ' . $redirectUrl);
        exit;
    }
}
