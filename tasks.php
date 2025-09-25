<?php
require_once 'config.php';

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true);

// Require authentication for all task operations
$currentUser = getCurrentUser();

switch ($method) {
    case 'GET':
        getTasks();
        break;
    case 'POST':
        createTask($input);
        break;
    case 'PUT':
        $taskId = $_GET['id'] ?? null;
        updateTask($taskId, $input);
        break;
    case 'DELETE':
        $taskId = $_GET['id'] ?? null;
        deleteTask($taskId);
        break;
    default:
        sendResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

function getTasks() {
    global $pdo, $currentUser;
    
    $filter = $_GET['filter'] ?? 'all';
    
    // Base query
    $sql = "SELECT t.*, u1.username as assigned_username, u2.username as creator_username 
            FROM tasks t 
            JOIN users u1 ON t.assigned_to = u1.id 
            JOIN users u2 ON t.created_by = u2.id";
    
    $params = [];
    
    // Apply role-based filtering
    if ($currentUser['role'] === 'user') {
        $sql .= " WHERE (t.assigned_to = ? OR t.created_by = ?)";
        $params = [$currentUser['id'], $currentUser['id']];
    } else {
        $sql .= " WHERE 1=1";
    }
    
    // Apply status filter
    switch ($filter) {
        case 'pending':
            $sql .= " AND t.status = 'pending'";
            break;
        case 'completed':
            $sql .= " AND t.status = 'completed'";
            break;
        case 'urgent':
            $sql .= " AND t.priority = 'high' AND t.status = 'pending'";
            break;
    }
    
    $sql .= " ORDER BY t.deadline ASC, t.priority DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $tasks = $stmt->fetchAll();
    
    sendResponse(['success' => true, 'tasks' => $tasks]);
}

function createTask($data) {
    global $pdo, $currentUser;
    
    // Only admins can create tasks
    if ($currentUser['role'] !== 'admin') {
        sendResponse(['success' => false, 'message' => 'Only admins can create tasks'], 403);
    }
    
    validateRequired($data, ['title', 'deadline', 'assigned_to']);
    
    $title = trim($data['title']);
    $description = trim($data['description'] ?? '');
    $deadline = $data['deadline'];
    $priority = $data['priority'] ?? 'medium';
    $assigned_to = $data['assigned_to'];
    
    // Validate deadline format
    $deadlineObj = DateTime::createFromFormat('Y-m-d\TH:i', $deadline);
    if (!$deadlineObj) {
        sendResponse(['success' => false, 'message' => 'Invalid deadline format'], 400);
    }
    
    // Check if assigned user exists
    $stmt = $pdo->prepare("SELECT id FROM users WHERE id = ?");
    $stmt->execute([$assigned_to]);
    if (!$stmt->fetch()) {
        sendResponse(['success' => false, 'message' => 'Assigned user not found'], 404);
    }
    
    // Insert task
    $sql = "INSERT INTO tasks (title, description, deadline, priority, assigned_to, created_by) VALUES (?, ?, ?, ?, ?, ?)";
    $stmt = $pdo->prepare($sql);
    
    try {
        $stmt->execute([$title, $description, $deadline, $priority, $assigned_to, $currentUser['id']]);
        $taskId = $pdo->lastInsertId();
        
        // Get the created task with user details
        $stmt = $pdo->prepare("SELECT t.*, u1.username as assigned_username, u2.username as creator_username 
                              FROM tasks t 
                              JOIN users u1 ON t.assigned_to = u1.id 
                              JOIN users u2 ON t.created_by = u2.id 
                              WHERE t.id = ?");
        $stmt->execute([$taskId]);
        $task = $stmt->fetch();
        
        sendResponse([
            'success' => true, 
            'message' => 'Task created successfully',
            'task' => $task
        ]);
    } catch (PDOException $e) {
        sendResponse(['success' => false, 'message' => 'Failed to create task'], 500);
    }
}

function updateTask($taskId, $data) {
    global $pdo, $currentUser;
    
    if (!$taskId) {
        sendResponse(['success' => false, 'message' => 'Task ID required'], 400);
    }
    
    // Get existing task
    $stmt = $pdo->prepare("SELECT * FROM tasks WHERE id = ?");
    $stmt->execute([$taskId]);
    $task = $stmt->fetch();
    
    if (!$task) {
        sendResponse(['success' => false, 'message' => 'Task not found'], 404);
    }
    
    // Check permissions
    $canEdit = false;
    if ($currentUser['role'] === 'admin') {
        $canEdit = true;
    } elseif ($currentUser['role'] === 'user') {
        // Users can only mark their assigned tasks as completed
        if ($task['assigned_to'] == $currentUser['id'] && 
            isset($data['status']) && $data['status'] === 'completed') {
            $canEdit = true;
        }
    }
    
    if (!$canEdit) {
        sendResponse(['success' => false, 'message' => 'Permission denied'], 403);
    }
    
    // Prepare update data
    $updateFields = [];
    $updateParams = [];
    
    // For users, only allow status updates to completed
    if ($currentUser['role'] === 'user') {
        if (isset($data['status']) && $data['status'] === 'completed') {
            $updateFields[] = "status = ?";
            $updateParams[] = 'completed';
            $updateFields[] = "completed_at = ?";
            $updateParams[] = date('Y-m-d H:i:s');
        }
    } else {
        // Admin can update all fields
        $allowedFields = ['title', 'description', 'deadline', 'priority', 'assigned_to', 'status'];
        
        foreach ($allowedFields as $field) {
            if (isset($data[$field])) {
                $updateFields[] = "$field = ?";
                $updateParams[] = $data[$field];
            }
        }
        
        // If marking as completed, set completed_at
        if (isset($data['status']) && $data['status'] === 'completed') {
            $updateFields[] = "completed_at = ?";
            $updateParams[] = date('Y-m-d H:i:s');
        }
    }
    
    if (empty($updateFields)) {
        sendResponse(['success' => false, 'message' => 'No valid fields to update'], 400);
    }
    
    $updateFields[] = "updated_at = ?";
    $updateParams[] = date('Y-m-d H:i:s');
    $updateParams[] = $taskId;
    
    $sql = "UPDATE tasks SET " . implode(', ', $updateFields) . " WHERE id = ?";
    $stmt = $pdo->prepare($sql);
    
    try {
        $stmt->execute($updateParams);
        
        // Get updated task
        $stmt = $pdo->prepare("SELECT t.*, u1.username as assigned_username, u2.username as creator_username 
                              FROM tasks t 
                              JOIN users u1 ON t.assigned_to = u1.id 
                              JOIN users u2 ON t.created_by = u2.id 
                              WHERE t.id = ?");
        $stmt->execute([$taskId]);
        $updatedTask = $stmt->fetch();
        
        sendResponse([
            'success' => true, 
            'message' => 'Task updated successfully',
            'task' => $updatedTask
        ]);
    } catch (PDOException $e) {
        sendResponse(['success' => false, 'message' => 'Failed to update task'], 500);
    }
}

function deleteTask($taskId) {
    global $pdo, $currentUser;
    
    // Only admins can delete tasks
    if ($currentUser['role'] !== 'admin') {
        sendResponse(['success' => false, 'message' => 'Only admins can delete tasks'], 403);
    }
    
    if (!$taskId) {
        sendResponse(['success' => false, 'message' => 'Task ID required'], 400);
    }
    
    $stmt = $pdo->prepare("DELETE FROM tasks WHERE id = ?");
    
    try {
        $stmt->execute([$taskId]);
        
        if ($stmt->rowCount() === 0) {
            sendResponse(['success' => false, 'message' => 'Task not found'], 404);
        }
        
        sendResponse(['success' => true, 'message' => 'Task deleted successfully']);
    } catch (PDOException $e) {
        sendResponse(['success' => false, 'message' => 'Failed to delete task'], 500);
    }
}
?>