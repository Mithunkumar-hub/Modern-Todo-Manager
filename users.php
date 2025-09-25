<?php
require_once 'config.php';

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true);

// Require admin authentication for all user management operations
$currentUser = requireAdmin();

switch ($method) {
    case 'GET':
        getUsers();
        break;
    case 'POST':
        createUser($input);
        break;
    case 'PUT':
        $userId = $_GET['id'] ?? null;
        updateUser($userId, $input);
        break;
    case 'DELETE':
        $userId = $_GET['id'] ?? null;
        deleteUser($userId);
        break;
    default:
        sendResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

function getUsers() {
    global $pdo;
    
    $stmt = $pdo->prepare("SELECT id, username, email, role, created_at FROM users ORDER BY created_at DESC");
    $stmt->execute();
    $users = $stmt->fetchAll();
    
    sendResponse(['success' => true, 'users' => $users]);
}

function createUser($data) {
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
        $userId = $pdo->lastInsertId();
        
        // Get the created user (without password)
        $stmt = $pdo->prepare("SELECT id, username, email, role, created_at FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $user = $stmt->fetch();
        
        sendResponse([
            'success' => true, 
            'message' => 'User created successfully',
            'user' => $user
        ]);
    } catch (PDOException $e) {
        sendResponse(['success' => false, 'message' => 'Failed to create user'], 500);
    }
}

function updateUser($userId, $data) {
    global $pdo, $currentUser;
    
    if (!$userId) {
        sendResponse(['success' => false, 'message' => 'User ID required'], 400);
    }
    
    // Prevent self-deletion/demotion scenarios
    if ($userId == $currentUser['id']) {
        if (isset($data['role']) && $data['role'] !== 'admin') {
            sendResponse(['success' => false, 'message' => 'Cannot change your own admin role'], 403);
        }
    }
    
    // Get existing user
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    
    if (!$user) {
        sendResponse(['success' => false, 'message' => 'User not found'], 404);
    }
    
    // Prepare update data
    $updateFields = [];
    $updateParams = [];
    
    $allowedFields = ['username', 'email', 'role'];
    
    foreach ($allowedFields as $field) {
        if (isset($data[$field]) && $data[$field] !== $user[$field]) {
            if ($field === 'username' || $field === 'email') {
                // Check for duplicates
                $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE $field = ? AND id != ?");
                $checkStmt->execute([$data[$field], $userId]);
                if ($checkStmt->fetchColumn() > 0) {
                    sendResponse(['success' => false, 'message' => ucfirst($field) . ' already exists'], 409);
                }
            }
            
            $updateFields[] = "$field = ?";
            $updateParams[] = $data[$field];
        }
    }
    
    // Handle password update
    if (isset($data['password']) && !empty($data['password'])) {
        $updateFields[] = "password = ?";
        $updateParams[] = password_hash($data['password'], PASSWORD_DEFAULT);
    }
    
    if (empty($updateFields)) {
        sendResponse(['success' => false, 'message' => 'No changes to update'], 400);
    }
    
    $updateParams[] = $userId;
    
    $sql = "UPDATE users SET " . implode(', ', $updateFields) . " WHERE id = ?";
    $stmt = $pdo->prepare($sql);
    
    try {
        $stmt->execute($updateParams);
        
        // Get updated user (without password)
        $stmt = $pdo->prepare("SELECT id, username, email, role, created_at FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $updatedUser = $stmt->fetch();
        
        sendResponse([
            'success' => true, 
            'message' => 'User updated successfully',
            'user' => $updatedUser
        ]);
    } catch (PDOException $e) {
        sendResponse(['success' => false, 'message' => 'Failed to update user'], 500);
    }
}

function deleteUser($userId) {
    global $pdo, $currentUser;
    
    if (!$userId) {
        sendResponse(['success' => false, 'message' => 'User ID required'], 400);
    }
    
    // Prevent self-deletion
    if ($userId == $currentUser['id']) {
        sendResponse(['success' => false, 'message' => 'Cannot delete your own account'], 403);
    }
    
    // Check if user exists
    $stmt = $pdo->prepare("SELECT username FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    
    if (!$user) {
        sendResponse(['success' => false, 'message' => 'User not found'], 404);
    }
    
    try {
        // Start transaction
        $pdo->beginTransaction();
        
        // Delete user's tasks (CASCADE should handle this, but being explicit)
        $stmt = $pdo->prepare("DELETE FROM tasks WHERE assigned_to = ? OR created_by = ?");
        $stmt->execute([$userId, $userId]);
        
        // Delete user
        $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        
        $pdo->commit();
        
        sendResponse([
            'success' => true, 
            'message' => "User '{$user['username']}' and associated tasks deleted successfully"
        ]);
    } catch (PDOException $e) {
        $pdo->rollBack();
        sendResponse(['success' => false, 'message' => 'Failed to delete user'], 500);
    }
}
?>