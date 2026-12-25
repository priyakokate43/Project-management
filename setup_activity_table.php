<?php
require_once 'config/db.php';

try {
    // ACTIVITIES Table
    // - performed_by: user who did the action
    // - admin_id: the "org" scope (admin who owns the workspace)
    // - entity_type: 'project' | 'task' | 'comment'
    // - entity_id: the ID of the related entity (for linking)
    $pdo->exec("CREATE TABLE IF NOT EXISTS activities (
        id           INT AUTO_INCREMENT PRIMARY KEY,
        performed_by INT NOT NULL,
        admin_id     INT NOT NULL,
        title        VARCHAR(255) NOT NULL,
        entity_type  ENUM('project','task','comment','member','status') NOT NULL DEFAULT 'task',
        entity_id    INT NULL,
        created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (performed_by) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (admin_id)     REFERENCES users(id) ON DELETE CASCADE,
        INDEX idx_admin_id (admin_id),
        INDEX idx_created_at (created_at)
    )");
    echo "✅ <strong>activities</strong> table created successfully.<br>";

    // ACTIVITY_READS Table — per-user read tracking
    // UNIQUE(activity_id, user_id) ensures one read record per user per activity
    $pdo->exec("CREATE TABLE IF NOT EXISTS activity_reads (
        id          INT AUTO_INCREMENT PRIMARY KEY,
        activity_id INT NOT NULL,
        user_id     INT NOT NULL,
        read_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY unique_read (activity_id, user_id),
        FOREIGN KEY (activity_id) REFERENCES activities(id) ON DELETE CASCADE,
        FOREIGN KEY (user_id)     REFERENCES users(id)      ON DELETE CASCADE
    )");
    echo "✅ <strong>activity_reads</strong> table created successfully.<br>";

    echo "<br><strong>All done!</strong> You can now use the notification system.";

} catch (PDOException $e) {
    echo "❌ Error: " . $e->getMessage();
}
?>
