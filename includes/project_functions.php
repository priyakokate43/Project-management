<?php
/**
 * Project Helper Functions
 */

/**
 * Checks if all tasks in a project are marked as 'done'.
 * If so, updates the project status to 'completed'.
 */
function checkProjectCompletion(PDO $pdo, int $project_id): void {
    try {
        // Fetch total tasks and count of done tasks
        $stmt = $pdo->prepare("SELECT COUNT(*) as total, SUM(CASE WHEN status = 'done' THEN 1 ELSE 0 END) as done FROM tasks WHERE project_id = ?");
        $stmt->execute([$project_id]);
        $counts = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $total = (int)($counts['total'] ?? 0);
        $done  = (int)($counts['done'] ?? 0);

        // If there's at least one task and all are done
        if ($total > 0 && $total === $done) {
            $update = $pdo->prepare("UPDATE projects SET status = 'completed' WHERE id = ? AND status != 'completed'");
            $update->execute([$project_id]);
        }
    } catch (PDOException $e) {
        // Silently fail or log error
    }
}
?>
