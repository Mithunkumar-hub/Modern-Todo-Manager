<?php
require_once 'config.php';

$method = $_SERVER['REQUEST_METHOD'];

// Require authentication
$currentUser = getCurrentUser();

if ($method === 'GET') {
    getStats();
} else {
    sendResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

function getStats() {
    global $pdo, $currentUser;
    
    // Build base query based on user role
    $baseWhere = '';
    $params = [];
    
    if ($currentUser['role'] === 'user') {
        $baseWhere = 'WHERE (assigned_to = ? OR created_by = ?)';
        $params = [$currentUser['id'], $currentUser['id']];
    }
    
    // Total tasks
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM tasks $baseWhere");
    $stmt->execute($params);
    $totalTasks = $stmt->fetchColumn();
    
    // Completed tasks
    $completedWhere = $baseWhere ? $baseWhere . ' AND status = ?' : 'WHERE status = ?';
    $completedParams = array_merge($params, ['completed']);
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM tasks $completedWhere");
    $stmt->execute($completedParams);
    $completedTasks = $stmt->fetchColumn();
    
    // Pending tasks
    $pendingWhere = $baseWhere ? $baseWhere . ' AND status = ?' : 'WHERE status = ?';
    $pendingParams = array_merge($params, ['pending']);
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM tasks $pendingWhere");
    $stmt->execute($pendingParams);
    $pendingTasks = $stmt->fetchColumn();
    
    // Urgent tasks (high priority and pending)
    $urgentWhere = $baseWhere ? $baseWhere . ' AND priority = ? AND status = ?' : 'WHERE priority = ? AND status = ?';
    $urgentParams = array_merge($params, ['high', 'pending']);
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM tasks $urgentWhere");
    $stmt->execute($urgentParams);
    $urgentTasks = $stmt->fetchColumn();
    
    // Overdue tasks
    $overdueWhere = $baseWhere ? $baseWhere . ' AND deadline < NOW() AND status = ?' : 'WHERE deadline < NOW() AND status = ?';
    $overdueParams = array_merge($params, ['pending']);
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM tasks $overdueWhere");
    $stmt->execute($overdueParams);
    $overdueTasks = $stmt->fetchColumn();
    
    sendResponse([
        'success' => true,
        'stats' => [
            'total' => $totalTasks,
            'completed' => $completedTasks,
            'pending' => $pendingTasks,
            'urgent' => $urgentTasks,
            'overdue' => $overdueTasks
        ]
    ]);
}
?>