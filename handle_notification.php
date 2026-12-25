<?php
// handle_notification.php — AJAX: mark one or all activities as read
require_once 'includes/auth_check.php';
require_once 'config/db.php';

header('Content-Type: application/json');

$user_id = $_SESSION['user_id'];
$action  = $_POST['action'] ?? '';

if ($action === 'mark_read') {
    $activity_id = intval($_POST['activity_id'] ?? 0);
    if (!$activity_id) { echo json_encode(['success' => false, 'error' => 'Missing id']); exit(); }

    try {
        $pdo->prepare(
            "INSERT IGNORE INTO activity_reads (activity_id, user_id) VALUES (?, ?)"
        )->execute([$activity_id, $user_id]);
        echo json_encode(['success' => true]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }

} elseif ($action === 'mark_all_read') {
    $role     = $_SESSION['role'];
    $admin_id = $role === 'admin' ? $user_id : null;

    if ($role !== 'admin') {
        $s = $pdo->prepare("SELECT created_by FROM users WHERE id = ?");
        $s->execute([$user_id]);
        $admin_id = (int)$s->fetchColumn();
    }

    try {
        // Insert read record for every unread activity in this org
        $pdo->prepare(
            "INSERT IGNORE INTO activity_reads (activity_id, user_id)
             SELECT a.id, ? FROM activities a
             WHERE a.admin_id = ?
               AND a.id NOT IN (SELECT activity_id FROM activity_reads WHERE user_id = ?)"
        )->execute([$user_id, $admin_id, $user_id]);
        echo json_encode(['success' => true]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }

} else {
    echo json_encode(['success' => false, 'error' => 'Unknown action']);
}
?>
