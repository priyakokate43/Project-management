<?php
require_once 'includes/auth_check.php';
require_once 'config/db.php';

$user_id = $_SESSION['user_id'];
$role    = $_SESSION['role'];

// Resolve admin_id (org scope)
$admin_id = $user_id;
if ($role !== 'admin') {
    $s = $pdo->prepare("SELECT created_by FROM users WHERE id = ?");
    $s->execute([$user_id]);
    $admin_id = (int)($s->fetchColumn() ?: $user_id);
}

// Pagination
$page     = max(1, intval($_GET['page'] ?? 1));
$per_page = 20;
$offset   = ($page - 1) * $per_page;

// Total count
$totalCount = 0;
$activities = [];
try {
    $totalCount = (int)$pdo->prepare("SELECT COUNT(*) FROM activities WHERE admin_id = ?")->execute([$admin_id]) ? 0 : 0;
    $cs = $pdo->prepare("SELECT COUNT(*) FROM activities WHERE admin_id = ?");
    $cs->execute([$admin_id]);
    $totalCount = (int)$cs->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT a.*, u.username as performer,
                (SELECT 1 FROM activity_reads ar WHERE ar.activity_id = a.id AND ar.user_id = ?) as is_read
         FROM activities a
         JOIN users u ON a.performed_by = u.id
         WHERE a.admin_id = ?
         ORDER BY a.created_at DESC
         LIMIT ? OFFSET ?"
    );
    $stmt->execute([$user_id, $admin_id, $per_page, $offset]);
    $activities = $stmt->fetchAll();
} catch (PDOException $e) {}

$totalPages = max(1, (int)ceil($totalCount / $per_page));

include 'includes/header.php';
?>

<style>
.notif-item { border-left: 3px solid transparent; transition: border-color .15s, background .15s; }
.notif-item.unread { border-left-color: #0d6efd; background: rgba(13,110,253,.04); }
.notif-item:hover { background: #f8f9fa; }
.entity-icon { width: 34px; height: 34px; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: .9rem; flex-shrink: 0; }
.mark-read-btn { opacity: 0; transition: opacity .15s; }
.notif-item:hover .mark-read-btn { opacity: 1; }
</style>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h2 class="fw-bold mb-0"><i class="bi bi-bell-fill text-primary me-2"></i>Notifications</h2>
        <p class="text-muted mb-0">All activity in your workspace</p>
    </div>
    <button class="btn btn-outline-secondary btn-sm" id="markAllReadBtn">
        <i class="bi bi-check2-all me-1"></i>Mark all as read
    </button>
</div>

<div class="card shadow-sm border">
    <?php if ($activities): ?>
        <div id="activity-list">
        <?php foreach ($activities as $a):
            $isUnread  = !$a['is_read'];
            $iconMap   = ['project' => ['bi-grid-3x3-gap-fill','bg-primary text-white'], 'task' => ['bi-check2-square','bg-info text-white'], 'comment' => ['bi-chat-left-text-fill','bg-success text-white'], 'member' => ['bi-person-fill','bg-warning text-dark'], 'status' => ['bi-arrow-repeat','bg-secondary text-white']];
            [$ico, $icoClass] = $iconMap[$a['entity_type']] ?? ['bi-activity','bg-secondary text-white'];

            // Build entity link
            $link = '#';
            if ($a['entity_type'] === 'project' && $a['entity_id']) $link = "view_project.php?id={$a['entity_id']}";
            elseif (in_array($a['entity_type'], ['task','comment','status']) && $a['entity_id']) $link = "view_task.php?id={$a['entity_id']}";

            // Avatar color
            $aColors = ['primary','success','danger','warning','info'];
            $aC = $aColors[ord(strtolower($a['performer'][0])) % count($aColors)];
        ?>
        <div class="notif-item d-flex align-items-start gap-3 p-3 border-bottom <?php echo $isUnread ? 'unread' : ''; ?>" id="notif-<?php echo $a['id']; ?>">

            <div class="entity-icon <?php echo $icoClass; ?>">
                <i class="bi <?php echo $ico; ?>"></i>
            </div>

            <div class="flex-grow-1 overflow-hidden">
                <?php if ($link !== '#'): ?>
                    <a href="<?php echo $link; ?>" class="text-decoration-none text-dark fw-medium" style="font-size:.9rem;">
                        <?php echo htmlspecialchars($a['title']); ?>
                    </a>
                <?php else: ?>
                    <span class="fw-medium" style="font-size:.9rem;"><?php echo htmlspecialchars($a['title']); ?></span>
                <?php endif; ?>
                <div class="d-flex align-items-center gap-2 mt-1">
                    <span class="badge rounded-pill bg-light text-dark border" style="font-size:.72rem;">
                        <i class="bi bi-person me-1"></i><?php echo htmlspecialchars($a['performer']); ?>
                    </span>
                    <small class="text-muted"><?php echo date('M d, Y \a\t H:i', strtotime($a['created_at'])); ?></small>
                    <?php if ($isUnread): ?>
                        <span class="badge bg-primary ms-1" style="font-size:.65rem;">New</span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="d-flex align-items-center gap-1 flex-shrink-0">
                <?php if ($isUnread): ?>
                <button class="btn btn-sm btn-link text-primary mark-read-btn p-0 px-1" data-id="<?php echo $a['id']; ?>" title="Mark as read">
                    <i class="bi bi-check2"></i>
                </button>
                <?php else: ?>
                <span class="text-muted p-1" title="Read"><i class="bi bi-check2-all" style="font-size:.8rem;"></i></span>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
        </div>

        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
        <div class="d-flex justify-content-between align-items-center p-3">
            <small class="text-muted">Showing <?php echo min($offset+1, $totalCount); ?>–<?php echo min($offset+$per_page, $totalCount); ?> of <?php echo $totalCount; ?></small>
            <nav>
                <ul class="pagination pagination-sm mb-0">
                    <?php if ($page > 1): ?>
                    <li class="page-item"><a class="page-link" href="?page=<?php echo $page-1; ?>">‹ Prev</a></li>
                    <?php endif; ?>
                    <?php for ($i = max(1,$page-2); $i <= min($totalPages,$page+2); $i++): ?>
                    <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                        <a class="page-link" href="?page=<?php echo $i; ?>"><?php echo $i; ?></a>
                    </li>
                    <?php endfor; ?>
                    <?php if ($page < $totalPages): ?>
                    <li class="page-item"><a class="page-link" href="?page=<?php echo $page+1; ?>">Next ›</a></li>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>
        <?php endif; ?>

    <?php else: ?>
        <div class="text-center py-5 text-muted">
            <i class="bi bi-bell-slash display-4"></i>
            <p class="mt-3">No activity yet in this workspace.</p>
        </div>
    <?php endif; ?>
</div>

<script>
// Mark single read
document.addEventListener('click', function(e) {
    const btn = e.target.closest('.mark-read-btn');
    if (!btn) return;
    const id = btn.dataset.id;
    fetch('handle_notification.php', {
        method: 'POST',
        body: new URLSearchParams({ action: 'mark_read', activity_id: id })
    }).then(r => r.json()).then(d => {
        if (d.success) {
            const row = document.getElementById('notif-' + id);
            row?.classList.remove('unread');
            btn.replaceWith(Object.assign(document.createElement('span'), {
                className: 'text-muted p-1',
                title: 'Read',
                innerHTML: '<i class="bi bi-check2-all" style="font-size:.8rem;"></i>'
            }));
            row.querySelector('.badge.bg-primary')?.remove();
        }
    });
});

// Mark all read
document.getElementById('markAllReadBtn')?.addEventListener('click', function() {
    fetch('handle_notification.php', {
        method: 'POST',
        body: new URLSearchParams({ action: 'mark_all_read' })
    }).then(r => r.json()).then(d => {
        if (d.success) location.reload();
    });
});
</script>

<?php include 'includes/footer.php'; ?>
