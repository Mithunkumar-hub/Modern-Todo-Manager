<?php
require_once 'config.php';

$method = $_SERVER['REQUEST_METHOD'];

// Require authentication
$currentUser = getCurrentUser();

if ($method === 'GET') {
    checkDeadlines();
} else {
    sendResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

function checkDeadlines() {
    global $pdo, $currentUser;
    
    $reminders = [];
    
    // Get user's tasks based on role
    if ($currentUser['role'] === 'admin') {
        $sql = "SELECT * FROM tasks WHERE status = 'pending'";
        $params = [];
    } else {
        $sql = "SELECT * FROM tasks WHERE status = 'pending' AND (assigned_to = ? OR created_by = ?)";
        $params = [$currentUser['id'], $currentUser['id']];
    }
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $tasks = $stmt->fetchAll();
    
    $now = new DateTime();
    $tasksToUpdate = [];
    
    foreach ($tasks as $task) {
        $deadline = new DateTime($task['deadline']);
        $timeDiff = $deadline->getTimestamp() - $now->getTimestamp();
        $hoursDiff = $timeDiff / 3600; // Convert to hours
        
        $reminder = null;
        $updateReminder = false;
        
        // 4 hours before deadline
        if ($hoursDiff <= 4 && $hoursDiff > 2 && !$task['reminder_4h']) {
            $reminder = [
                'type' => 'warning',
                'message' => "Task '{$task['title']}' deadline in " . ceil($hoursDiff) . " hours!",
                'task_id' => $task['id']
            ];
            $tasksToUpdate[] = ['id' => $task['id'], 'field' => 'reminder_4h', 'value' => 1];
        }
        
        // 2 hours before deadline
        if ($hoursDiff <= 2 && $hoursDiff > 0 && !$task['reminder_2h']) {
            $reminder = [
                'type' => 'danger',
                'message' => "Task '{$task['title']}' deadline in " . ceil($hoursDiff) . " hours!",
                'task_id' => $task['id']
            ];
            $tasksToUpdate[] = ['id' => $task['id'], 'field' => 'reminder_2h', 'value' => 1];
        }
        
        // Overdue
        if ($hoursDiff <= 0 && !$task['overdue_notified']) {
            $reminder = [
                'type' => 'danger',
                'message' => "Task '{$task['title']}' is overdue!",
                'task_id' => $task['id']
            ];
            $tasksToUpdate[] = ['id' => $task['id'], 'field' => 'overdue_notified', 'value' => 1];
        }
        
        if ($reminder) {
            $reminders[] = $reminder;
        }
    }
    
    // Update reminder flags in database
    foreach ($tasksToUpdate as $update) {
        $stmt = $pdo->prepare("UPDATE tasks SET {$update['field']} = ? WHERE id = ?");
        $stmt->execute([$update['value'], $update['id']]);
    }
    
    sendResponse([
        'success' => true,
        'reminders' => $reminders
    ]);
}
?>