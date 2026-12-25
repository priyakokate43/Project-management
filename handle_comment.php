<?php
// handle_comment.php - AJAX handler for adding/deleting comments
require_once 'config/db.php';
require_once 'includes/activity_logger.php';
session_start();

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

$user_id = $_SESSION['user_id'];
$action = $_POST['action'] ?? '';

if ($action === 'add') {
    $task_id = intval($_POST['task_id'] ?? 0);
    $comment_text = trim($_POST['comment'] ?? '');

    if (!$task_id || empty($comment_text)) {
        echo json_encode(['success' => false, 'error' => 'Missing fields']);
        exit();
    }

    // Security: only assigned users or admins can comment
    if ($_SESSION['role'] !== 'admin') {
        $check = $pdo->prepare("SELECT 1 FROM task_assignments WHERE task_id = ? AND user_id = ?");
        $check->execute([$task_id, $user_id]);
        if (!$check->fetch()) {
            echo json_encode(['success' => false, 'error' => 'Not assigned to this task']);
            exit();
        }
    }

    $stmt = $pdo->prepare("INSERT INTO comments (task_id, user_id, comment) VALUES (?, ?, ?)");
    if ($stmt->execute([$task_id, $user_id, $comment_text])) {
        $comment_id = $pdo->lastInsertId();
        $s = $pdo->prepare("SELECT c.*, u.username FROM comments c JOIN users u ON c.user_id = u.id WHERE c.id = ?");
        $s->execute([$comment_id]);
        $comment = $s->fetch(PDO::FETCH_ASSOC);
        // Log activity — resolve admin_id via task's project
        $adminRes = $pdo->prepare("SELECT p.created_by FROM tasks t JOIN projects p ON t.project_id = p.id WHERE t.id = ?");
        $adminRes->execute([$task_id]);
        $adminId = (int)($adminRes->fetchColumn() ?: $user_id);
        logActivity($pdo, $user_id, $adminId, "{$_SESSION['username']} commented on task", 'comment', $task_id);
        echo json_encode(['success' => true, 'comment' => $comment]);
    } else {
        echo json_encode(['success' => false, 'error' => 'DB error']);
    }

} elseif ($action === 'delete') {
    $comment_id = intval($_POST['comment_id'] ?? 0);

    if (!$comment_id) {
        echo json_encode(['success' => false, 'error' => 'Missing comment_id']);
        exit();
    }

    // Only own comments unless admin
    if ($_SESSION['role'] !== 'admin') {
        $check = $pdo->prepare("SELECT 1 FROM comments WHERE id = ? AND user_id = ?");
        $check->execute([$comment_id, $user_id]);
        if (!$check->fetch()) {
            echo json_encode(['success' => false, 'error' => 'Not your comment']);
            exit();
        }
    }

    $stmt = $pdo->prepare("DELETE FROM comments WHERE id = ?");
    if ($stmt->execute([$comment_id])) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'error' => 'DB error']);
    }
} else {
    echo json_encode(['success' => false, 'error' => 'Unknown action']);
}
?>
