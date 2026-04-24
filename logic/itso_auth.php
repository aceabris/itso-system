<?php
/**
 * Authentication Logic
 * Handles session management, login, and logout functionality with database integration
 */

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include database connection
require_once __DIR__ . '/../database.php';

/**
 * Check if user is logged in
 */
function isLoggedIn(): bool {
    return isset($_SESSION['loggedin']) && $_SESSION['loggedin'] === true;
}

/**
 * Redirect if already logged in
 */
function redirectIfLoggedIn(string $redirectUrl = 'dashboard.php'): void {
    if (isLoggedIn()) {
        header('Location: ' . $redirectUrl);
        exit;
    }
}

/**
 * Get current logged in username
 */
function getCurrentUsername(): ?string {
    return $_SESSION['username'] ?? null;
}

/**
 * Get current user's full name
 */
function getCurrentFullName(): ?string {
    return $_SESSION['full_name'] ?? null;
}

/**
 * Get current user's role
 */
function getCurrentUserRole(): string {
    return $_SESSION['user_role'] ?? 'viewer';
}

/**
 * Get current user's ID
 */
function getCurrentUserId(): ?int {
    return $_SESSION['user_id'] ?? null;
}

/**
 * Handle logout action
 */
function handleLogout(): void {
    if (isset($_GET['action']) && $_GET['action'] == 'logout') {
        // Unset all session variables
        $_SESSION = array();
        
        // Destroy the session
        session_destroy();
        
        // Clear remember me cookie if it exists
        if (isset($_COOKIE['remember_user'])) {
            setcookie('remember_user', '', time() - 3600, '/');
        }
        
        // Redirect to login page
        header('Location: itso-login.php');
        exit;
    }
}

/**
 * Attempt to login with credentials from users table
 */
/**
 * Attempt to login with credentials from users table only
 */
function attemptLogin(string $username, string $password): array {
    global $conn;
    
    // Check if database connection exists
    if (!$conn) {
        error_log("Database connection failed in attemptLogin");
        return [
            'success' => false,
            'message' => "System error: Database connection failed"
        ];
    }
    
    // Simple validation
    if (empty($username) || empty($password)) {
        return [
            'success' => false,
            'message' => "Please enter both username and password"
        ];
    }
    
    // Query the users table - only active users can login
    $sql = "SELECT user_id, username, password, role, full_name, status 
            FROM users 
            WHERE username = ? AND status = 'active'";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result === false) {
        error_log("Database query failed: " . $conn->error);
        return [
            'success' => false,
            'message' => "System error: Unable to process login"
        ];
    }
    
    if ($result->num_rows > 0) {
        $user = $result->fetch_assoc();
        
        // Debug log - remove in production
        error_log("User found: " . $user['username'] . ", Role: " . $user['role']);
        
        // Direct password comparison (since passwords are stored as plain text)
        if ($password === $user['password']) {
            // Login successful - set ALL session variables
            $_SESSION['loggedin'] = true;
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['user_role'] = $user['role'];
            $_SESSION['full_name'] = $user['full_name'];
            
            // Regenerate session ID for security
            session_regenerate_id(true);
            
            error_log("Login successful for user: " . $user['username']);
            
            return [
                'success' => true,
                'message' => "Login successful",
                'user' => [
                    'user_id' => $user['user_id'],
                    'username' => $user['username'],
                    'role' => $user['role'],
                    'full_name' => $user['full_name']
                ]
            ];
        } else {
            error_log("Password mismatch for user: " . $user['username']);
            return [
                'success' => false,
                'message' => "Invalid username or password"
            ];
        }
    } else {
        error_log("No active user found with username: " . $username);
        return [
            'success' => false,
            'message' => "Invalid username or password"
        ];
    }

    
    if ($result->num_rows > 0) {
        $user = $result->fetch_assoc();
        
        // Debug log - remove in production
        error_log("User found: " . $user['username'] . ", Role: " . $user['role']);
        
        // Direct password comparison (since passwords are stored as plain text)
        if ($password === $user['password']) {
            // Login successful - set ALL session variables
            $_SESSION['loggedin'] = true;
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['user_role'] = $user['role'];
            $_SESSION['full_name'] = $user['full_name'];
            
            // Regenerate session ID for security
            session_regenerate_id(true);
            
            error_log("Login successful for user: " . $user['username']);
            
            return [
                'success' => true,
                'message' => "Login successful",
                'user' => [
                    'user_id' => $user['user_id'],
                    'username' => $user['username'],
                    'role' => $user['role'],
                    'full_name' => $user['full_name']
                ]
            ];
        } else {
            error_log("Password mismatch for user: " . $user['username']);
            return [
                'success' => false,
                'message' => "Invalid username or password"
            ];
        }
    } else {
        error_log("No active user found with username: " . $username);
        return [
            'success' => false,
            'message' => "Invalid username or password"
        ];
    }
}

/**
 * Check if user has specific role
 * @param string|array $roles
 */
function hasRole($roles): bool {
    $userRole = getCurrentUserRole();
    
    if (is_array($roles)) {
        return in_array($userRole, $roles);
    }
    
    return $userRole === $roles;
}

/**
 * Check if current user is admin
 */
function isAdmin(): bool {
    return getCurrentUserRole() === 'admin';
}

/**
 * Check if current user is officer
 */
function isOfficer(): bool {
    return getCurrentUserRole() === 'officer';
}

/**
 * Check if current user is student/viewer
 */
function isStudent(): bool {
    return getCurrentUserRole() === 'viewer';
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
 * Get user by ID
 */
function getUserById(int $userId): ?array {
    global $conn;
    
    $userId = (int)$userId;
    $sql = "SELECT user_id, username, full_name, role, status, id as student_id, created_at 
            FROM users WHERE user_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result && $result->num_rows > 0) {
        return $result->fetch_assoc();
    }
    
    return null;
}

/**
 * Get all users with optional filters
 */
function getUsers($role = null, $status = null): array {
    global $conn;
    
    $sql = "SELECT user_id, username, full_name, role, status, id as student_id, created_at FROM users WHERE 1=1";
    
    if ($role) {
        $role = mysqli_real_escape_string($conn, $role);
        $sql .= " AND role = '$role'";
    }
    
    if ($status) {
        $status = mysqli_real_escape_string($conn, $status);
        $sql .= " AND status = '$status'";
    }
    
    $sql .= " ORDER BY created_at DESC";
    
    $result = $conn->query($sql);
    $users = [];
    
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $users[] = $row;
        }
    }
    
    return $users;
}

/**
 * Get user statistics
 */
function getUserStats(): array {
    global $conn;
    
    $stats = [
        'total' => 0,
        'admin' => 0,
        'officer' => 0,
        'student' => 0,
        'active' => 0,
        'disabled' => 0
    ];
    
    $sql = "SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN role = 'admin' THEN 1 ELSE 0 END) as admin_count,
                SUM(CASE WHEN role = 'officer' THEN 1 ELSE 0 END) as officer_count,
                SUM(CASE WHEN role = 'viewer' THEN 1 ELSE 0 END) as student_count,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_count,
                SUM(CASE WHEN status = 'disabled' THEN 1 ELSE 0 END) as disabled_count
            FROM users";
    
    $result = $conn->query($sql);
    
    if ($result && $row = $result->fetch_assoc()) {
        $stats['total'] = $row['total'];
        $stats['admin'] = $row['admin_count'];
        $stats['officer'] = $row['officer_count'];
        $stats['student'] = $row['student_count'];
        $stats['active'] = $row['active_count'];
        $stats['disabled'] = $row['disabled_count'];
    }
    
    return $stats;
}

/**
 * Check if user has permission to access a module
 */
function hasPermission(string $module): bool {
    $role = getCurrentUserRole();
    
    // Define permissions for each role
    $permissions = [
        'admin' => [
            'student_registration' => true,
            'student_management' => true,
            'scan_report' => true,
            'user_management' => true,
            'system_settings' => true,
            'fines_management' => true
        ],
        'officer' => [
            'student_registration' => true,
            'student_management' => true,
            'scan_report' => true,
            'user_management' => false,
            'system_settings' => false,
            'fines_management' => true
        ],
        'viewer' => [
            'student_registration' => false,
            'student_management' => false,
            'scan_report' => true,
            'user_management' => false,
            'system_settings' => false,
            'fines_management' => true // View only
        ]
    ];
    
    return $permissions[$role][$module] ?? false;
}
?>
