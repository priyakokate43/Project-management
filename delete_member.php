<?php
require_once 'includes/auth_check.php';
require_once 'config/db.php';

// Only admins can delete members
if ($_SESSION['role'] !== 'admin') {
    header("Location: dashboard.php");
    exit();
}

$user_id_to_delete = $_GET['id'] ?? null;
$admin_id = $_SESSION['user_id'];

if ($user_id_to_delete) {
    try {
        // Ensure the admin only deletes users they created
        $stmt = $pdo->prepare("DELETE FROM users WHERE id = ? AND created_by = ? AND role = 'member'");
        $stmt->execute([$user_id_to_delete, $admin_id]);
        
        if ($stmt->rowCount() > 0) {
            header("Location: manage_team.php?msg=Member deleted successfully&type=success");
        } else {
            header("Location: manage_team.php?msg=Error: Member not found or access denied&type=danger");
        }
    } catch (PDOException $e) {
        header("Location: manage_team.php?msg=Error deleting member: " . urlencode($e->getMessage()) . "&type=danger");
    }
} else {
    header("Location: manage_team.php");
}
exit();
