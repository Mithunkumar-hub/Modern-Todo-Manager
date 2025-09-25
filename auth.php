<?php
require_once 'config.php';

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true);

switch ($method) {
    case 'POST':
        $action = $_GET['action'] ?? '';
        
        switch ($action) {
            case 'login':
                login($input);
                break;
            case 'register':
                register($input);
                break;
            case 'logout':
                logout();
                break;
            default:
                sendResponse(['success' => false, 'message' => 'Invalid action'], 400);
        }
        break;
        
    case 'GET':
        checkSession();
        break;
        
    default:
        sendResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

function login($data) {
    global $pdo;
    
    validateRequired($data, ['username', 'password']);
    
    $username = trim($data['username']);
    $password = $data['password'];
    
    // Get user from database
    $stmt = $pdo->prepare("SELECT id, username, email, password, role FROM users WHERE username = ?");
    $stmt->execute([$username]);
    $user = $stmt->fetch();
    
    if (!$user || !password_verify($password, $user['password'])) {
        sendResponse(['success' => false, 'message' => 'Invalid username or password'], 401);
    }
    
    // Set session
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['role'] = $user['role'];
    
    // Remove password from response
    unset($user['password']);
    
    sendResponse([
        'success' => true, 
        'message' => 'Login successful',
        'user' => $user
    ]);
}

function register($data) {
    global $pdo;
    
    validateRequired($data, ['username', 'email', 'password']);
    
    $username = trim($data['username']);
    $email = trim($data['email']);
    $password = $data['password'];
    $role = $data['role'] ?? 'user';
    
    // Validate email format
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        sendResponse(['success' => false, 'message' => 'Invalid email format'], 400);
    }
    
    // Only allow admins to create admin accounts
    if ($role === 'admin') {
        if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
            $role = 'user'; // Force user role for non-admin registration
        }
    }
    
    // Check if username or email already exists
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = ? OR email = ?");
    $stmt->execute([$username, $email]);
    
    if ($stmt->fetchColumn() > 0) {
        sendResponse(['success' => false, 'message' => 'Username or email already exists'], 409);
    }
    
    // Hash password
    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
    
    // Insert user
    $stmt = $pdo->prepare("INSERT INTO users (username, email, password, role) VALUES (?, ?, ?, ?)");
    
    try {
        $stmt->execute([$username, $email, $hashedPassword, $role]);
        
        sendResponse([
            'success' => true, 
            'message' => 'Registration successful',
            'user_id' => $pdo->lastInsertId()
        ]);
    } catch (PDOException $e) {
        sendResponse(['success' => false, 'message' => 'Registration failed'], 500);
    }
}

function logout() {
    session_destroy();
    sendResponse(['success' => true, 'message' => 'Logged out successfully']);
}

function checkSession() {
    if (isset($_SESSION['user_id'])) {
        global $pdo;
        $stmt = $pdo->prepare("SELECT id, username, email, role FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch();
        
        if ($user) {
            sendResponse(['success' => true, 'user' => $user, 'authenticated' => true]);
        }
    }
    
    sendResponse(['success' => true, 'authenticated' => false]);
}
?>