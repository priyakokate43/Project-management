<?php
/**
 * Activity Logger Helper
 * Usage: require_once 'includes/activity_logger.php';
 *        logActivity($pdo, $performed_by, $admin_id, "Created project X", 'project', $project_id);
 */

function logActivity(PDO $pdo, int $performed_by, int $admin_id, string $title, string $entity_type = 'task', ?int $entity_id = null): void {
    try {
        $stmt = $pdo->prepare(
            "INSERT INTO activities (performed_by, admin_id, title, entity_type, entity_id) VALUES (?, ?, ?, ?, ?)"
        );
        $stmt->execute([$performed_by, $admin_id, $title, $entity_type, $entity_id]);
    } catch (PDOException $e) {
        // Silently fail — never break the main flow for a notification
    }
}

/**
 * Resolve the admin_id for the current user.
 * For admins, admin_id = their own user_id.
 * For members, admin_id = created_by field.
 */
function resolveAdminId(PDO $pdo, int $user_id, string $role): int {
    if ($role === 'admin') return $user_id;
    $s = $pdo->prepare("SELECT created_by FROM users WHERE id = ?");
    $s->execute([$user_id]);
    return (int)($s->fetchColumn() ?: $user_id);
}
?>
