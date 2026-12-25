<?php
require_once 'includes/auth_check.php';
require_once 'config/db.php';
include 'includes/header.php';

$user_id  = $_SESSION['user_id'];
$role     = $_SESSION['role'];
$username = $_SESSION['username'];

// ─── Determine the "owner" admin ─────────────────────────────────────
$admin_id = $user_id; // admins own themselves
if ($role !== 'admin') {
    $s = $pdo->prepare("SELECT created_by FROM users WHERE id = ?");
    $s->execute([$user_id]);
    $admin_id = (int)($s->fetchColumn() ?: 0);
}

// ─── Projects (all projects by admin_id) ─────────────────────────────
$projects = [];
try {
    $s = $pdo->prepare("SELECT * FROM projects WHERE created_by = ? ORDER BY created_at DESC");
    $s->execute([$admin_id]);
    $projects = $s->fetchAll();
} catch (PDOException $e) {}

// Project IDs for scoped queries
$project_ids = array_column($projects, 'id');

// ─── Latest 10 Tasks (scoped to admin's projects) ────────────────────
$recent_tasks = [];
if ($project_ids) {
    try {
        $in  = implode(',', array_map('intval', $project_ids));
        
        if ($role === 'admin') {
            // Admin sees all tasks in their projects
            $stmt = $pdo->query(
                "SELECT t.*, p.title as project_title,
                        GROUP_CONCAT(u.username SEPARATOR ', ') as assignees
                 FROM tasks t
                 JOIN projects p ON t.project_id = p.id
                 LEFT JOIN task_assignments ta ON t.id = ta.task_id
                 LEFT JOIN users u ON ta.user_id = u.id
                 WHERE t.project_id IN ($in)
                 GROUP BY t.id
                 ORDER BY t.created_at DESC
                 LIMIT 10"
            );
        } else {
            // Member sees only their assigned tasks
            $stmt = $pdo->prepare(
                "SELECT t.*, p.title as project_title,
                        GROUP_CONCAT(u.username SEPARATOR ', ') as assignees
                 FROM tasks t
                 JOIN projects p ON t.project_id = p.id
                 JOIN task_assignments ta2 ON ta2.task_id = t.id AND ta2.user_id = ?
                 LEFT JOIN task_assignments ta ON t.id = ta.task_id
                 LEFT JOIN users u ON ta.user_id = u.id
                 WHERE t.project_id IN ($in)
                 GROUP BY t.id
                 ORDER BY t.due_date ASC
                 LIMIT 10"
            );
            $stmt->execute([$user_id]);
        }
        $recent_tasks = isset($stmt) ? $stmt->fetchAll() : [];
    } catch (PDOException $e) {}
}

// ─── Latest 10 Comments (scoped to admin's projects) ─────────────────
$recent_comments = [];
if ($project_ids) {
    try {
        $in = implode(',', array_map('intval', $project_ids));
        $s  = $pdo->query(
            "SELECT c.id, c.comment, c.created_at,
                    u.username as commenter,
                    t.id as task_id, t.title as task_title,
                    p.title as project_title
             FROM comments c
             JOIN users u ON c.user_id = u.id
             JOIN tasks t ON c.task_id = t.id
             JOIN projects p ON t.project_id = p.id
             WHERE t.project_id IN ($in)
             ORDER BY c.created_at DESC
             LIMIT 10"
        );
        $recent_comments = $s->fetchAll();
    } catch (PDOException $e) {}
}

// ─── Stats ────────────────────────────────────────────────────────────
$stat_total_projects = count($projects);
$stat_active_projects = count(array_filter($projects, fn($p) => $p['status'] === 'active'));
$stat_pending_tasks = 0;
$stat_done_tasks = 0;
if ($project_ids) {
    try {
        $in = implode(',', array_map('intval', $project_ids));
        if ($role === 'admin') {
            $s = $pdo->query("SELECT status, COUNT(*) c FROM tasks WHERE project_id IN ($in) GROUP BY status");
        } else {
            $s = $pdo->prepare("SELECT status, COUNT(*) c FROM tasks t JOIN task_assignments ta ON t.id = ta.task_id WHERE t.project_id IN ($in) AND ta.user_id = ? GROUP BY status");
            $s->execute([$user_id]);
        }
        foreach ($s->fetchAll() as $r) {
            if ($r['status'] === 'done') $stat_done_tasks += $r['c'];
            else $stat_pending_tasks += $r['c'];
        }
    } catch (PDOException $e) {}
}

// ─── Greeting helper ─────────────────────────────────────────────────
$hour = (int)date('H');
$greeting = 'Good morning';
if ($hour >= 12 && $hour < 17) $greeting = 'Good afternoon';
elseif ($hour >= 17) $greeting = 'Good evening';

// ─── Time-ago helper ─────────────────────────────────────────────────
function timeAgo(string $datetime): string {
    $diff = time() - strtotime($datetime);
    if ($diff < 60)      return 'just now';
    if ($diff < 3600)    return floor($diff/60) . 'm ago';
    if ($diff < 86400)   return floor($diff/3600) . 'h ago';
    if ($diff < 2592000) return floor($diff/86400) . 'd ago';
    return date('M d, Y', strtotime($datetime));
}

function statusBadge(string $s): string {
    $m = ['todo'=>'secondary','in_progress'=>'primary','review'=>'warning','done'=>'success'];
    $c = $m[$s] ?? 'secondary';
    return "<span class='badge bg-$c'>".ucfirst(str_replace('_',' ',$s))."</span>";
}
function priorityDot(string $p): string {
    $m = ['low'=>'#6c757d','medium'=>'#0dcaf0','high'=>'#ffc107','critical'=>'#dc3545'];
    $c = $m[$p] ?? '#6c757d';
    return "<span style='display:inline-block;width:8px;height:8px;border-radius:50%;background:$c' title='".ucfirst($p)."'></span>";
}
?>

<style>
.dash-greeting   { border-bottom: 1px solid #dee2e6; }
.section-label   { font-size: .7rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: #6c757d; margin-bottom: .5rem; }
.project-chip    { display: inline-flex; align-items: center; gap: 6px; padding: 5px 12px; border: 1px solid #dee2e6; border-radius: 8px; text-decoration: none; color: inherit; font-size: .88rem; transition: border-color .15s, box-shadow .15s; }
.project-chip:hover { border-color: #0d6efd; box-shadow: 0 0 0 2px rgba(13,110,253,.12); color: #0d6efd; }
.recent-row      { display: flex; align-items: center; gap: 12px; padding: 9px 12px; border-radius: 8px; transition: background .12s; text-decoration: none; color: inherit; }
.recent-row:hover { background: #f8f9fa; }
.recent-row + .recent-row { border-top: 1px solid #f0f0f0; }
.avatar-sm       { width: 28px; height: 28px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: .72rem; font-weight: 700; flex-shrink: 0; }
.comment-preview { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 340px; font-size: .84rem; }
.stat-card       { border: 1px solid #dee2e6; border-radius: 12px; padding: 16px 20px; background: #fff; }
</style>

<!-- ── Greeting ─────────────────────────────────── -->
<div class="dash-greeting pb-4 mb-4">
    <h2 class="fw-bold mb-0"><?php echo "$greeting, " . htmlspecialchars($username); ?> 👋</h2>
    <p class="text-secondary mb-0"><?php echo date('l, M j \a\t H:i'); ?></p>
</div>

<!-- ── Stats row ─────────────────────────────────── -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="stat-card text-center">
            <div class="fs-3 fw-bold text-primary"><?php echo $stat_total_projects; ?></div>
            <div class="section-label mt-1">Total Projects</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card text-center">
            <div class="fs-3 fw-bold text-success"><?php echo $stat_active_projects; ?></div>
            <div class="section-label mt-1">Active Projects</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card text-center">
            <div class="fs-3 fw-bold text-warning"><?php echo $stat_pending_tasks; ?></div>
            <div class="section-label mt-1"><?php echo $role === 'admin' ? 'Open Tasks' : 'My Pending'; ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card text-center">
            <div class="fs-3 fw-bold text-success"><?php echo $stat_done_tasks; ?></div>
            <div class="section-label mt-1"><?php echo $role === 'admin' ? 'Done Tasks' : 'My Completed'; ?></div>
        </div>
    </div>
</div>

<!-- ── Projects ──────────────────────────────────── -->
<div class="mb-4">
    <div class="d-flex justify-content-between align-items-center mb-2">
        <div class="section-label mb-0">Projects</div>
        <?php if ($role === 'admin'): ?>
            <a href="create_project.php" class="btn btn-sm btn-outline-primary"><i class="bi bi-plus-lg me-1"></i>New Project</a>
        <?php endif; ?>
    </div>
    <?php if ($projects): ?>
    <div class="d-flex flex-wrap gap-2">
        <?php foreach ($projects as $p):
            $pIcon = match($p['status']) { 'active' => 'text-success', 'inactive' => 'text-secondary', default => 'text-secondary' };
        ?>
        <a href="view_project.php?id=<?php echo $p['id']; ?>" class="project-chip">
            <i class="bi bi-grid-3x3-gap-fill <?php echo $pIcon; ?>" style="font-size:.75rem;"></i>
            <?php echo htmlspecialchars($p['title']); ?>
            <span class="badge bg-<?php echo $p['status'] === 'active' ? 'success' : 'secondary'; ?> ms-1" style="font-size:.65rem;"><?php echo ucfirst($p['status']); ?></span>
        </a>
        <?php endforeach; ?>
    </div>
    <?php else: ?>
    <p class="text-muted small">No projects yet.</p>
    <?php endif; ?>
</div>

<!-- ── Two-column: Recent Tasks + Recent Comments ── -->
<div class="row g-4">

    <!-- Recent Tasks -->
    <div class="col-lg-7">
        <div class="card border shadow-sm h-100">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-check2-square text-primary"></i>
                    <span class="fw-semibold">Recent Tasks</span>
                </div>
                <span class="badge bg-light text-dark border"><?php echo count($recent_tasks); ?></span>
            </div>
            <div class="card-body p-0">
                <?php if ($recent_tasks): ?>
                    <?php foreach ($recent_tasks as $t): ?>
                    <a href="view_task.php?id=<?php echo $t['id']; ?>" class="recent-row">
                        <div style="flex-shrink:0;"><?php echo priorityDot($t['priority']); ?></div>
                        <div class="flex-grow-1 overflow-hidden">
                            <div class="fw-medium text-truncate" style="font-size:.88rem;"><?php echo htmlspecialchars($t['title']); ?></div>
                            <small class="text-muted"><?php echo htmlspecialchars($t['project_title']); ?></small>
                        </div>
                        <div class="flex-shrink-0 text-end">
                            <?php echo statusBadge($t['status']); ?>
                            <?php if ($t['due_date']): ?>
                            <div>
                                <?php
                                $due = strtotime($t['due_date']);
                                $overdue = $due < time() && $t['status'] !== 'done';
                                ?>
                                <small class="<?php echo $overdue ? 'text-danger fw-bold' : 'text-muted'; ?>">
                                    <?php echo date('M d', $due); ?>
                                </small>
                            </div>
                            <?php endif; ?>
                        </div>
                    </a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="text-center py-5 text-muted">
                        <i class="bi bi-clipboard-check display-5"></i>
                        <p class="mt-3">No tasks yet.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Recent Comments -->
    <div class="col-lg-5">
        <div class="card border shadow-sm h-100">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-chat-left-text text-primary"></i>
                    <span class="fw-semibold">Recent Activity</span>
                </div>
                <span class="badge bg-light text-dark border"><?php echo count($recent_comments); ?></span>
            </div>
            <div class="card-body p-0">
                <?php if ($recent_comments): ?>
                    <?php foreach ($recent_comments as $c):
                        // Truncate comment text
                        $preview = mb_strlen($c['comment']) > 80 ? mb_substr($c['comment'], 0, 80) . '…' : $c['comment'];
                        // Avatar color based on first char
                        $colors = ['primary','success','danger','warning','info','secondary'];
                        $colorIdx = ord(strtolower($c['commenter'][0])) % count($colors);
                        $avatarClass = 'bg-' . $colors[$colorIdx];
                    ?>
                    <a href="view_task.php?id=<?php echo $c['task_id']; ?>" class="recent-row">
                        <div class="avatar-sm <?php echo $avatarClass; ?> text-white flex-shrink-0">
                            <?php echo strtoupper(substr($c['commenter'], 0, 1)); ?>
                        </div>
                        <div class="flex-grow-1 overflow-hidden">
                            <div class="d-flex justify-content-between">
                                <span class="fw-semibold" style="font-size:.82rem;"><?php echo htmlspecialchars($c['commenter']); ?></span>
                                <span class="text-muted ms-2" style="font-size:.75rem;white-space:nowrap;"><?php echo timeAgo($c['created_at']); ?></span>
                            </div>
                            <div class="comment-preview text-muted"><?php echo htmlspecialchars($preview); ?></div>
                            <small class="text-secondary" style="font-size:.74rem;">
                                <i class="bi bi-grid-3x3-gap-fill me-1"></i><?php echo htmlspecialchars($c['project_title']); ?>
                                &rsaquo; <?php echo htmlspecialchars($c['task_title']); ?>
                            </small>
                        </div>
                    </a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="text-center py-5 text-muted">
                        <i class="bi bi-chat-dots display-5"></i>
                        <p class="mt-3">No recent comments.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
