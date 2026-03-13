<?php
// config.php
session_start();

$host = 'localhost';
$dbname = 'citywaste_db';
$username = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}

// Site URL
define('SITE_URL', 'http://localhost/GRC/user/');

// Function to redirect with message
function redirect($url, $message = null, $type = 'error') {
    if ($message) {
        $_SESSION['flash_message'] = $message;
        $_SESSION['flash_type'] = $type;
    }
    header("Location: " . SITE_URL . $url);
    exit;
}

// Function to display flash messages
function displayFlashMessage() {
    if (isset($_SESSION['flash_message'])) {
        $message = $_SESSION['flash_message'];
        $type = $_SESSION['flash_type'] ?? 'error';
        unset($_SESSION['flash_message'], $_SESSION['flash_type']);
        
        $alertClass = $type === 'success' ? 'alert-success' : 'alert-danger';
        return "<div class='alert $alertClass'>$message</div>";
    }
    return '';
}

// Function to check if user is logged in
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

// Function to check user role
function hasRole($role) {
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === $role;
}

// Function to require login
function requireLogin() {
    if (!isLoggedIn()) {
        redirect('login.php', 'Please login to continue', 'error');
    }
}

// Function to require specific role
function requireRole($role) {
    requireLogin();
    if (!hasRole($role)) {
        redirect('dashboard.php', 'Access denied. Insufficient privileges.', 'error');
    }
}
?>