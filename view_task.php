<?php
require_once 'includes/auth_check.php';
require_once 'config/db.php';
include 'includes/header.php';

$task_id = intval($_GET['id'] ?? 0);
$user_id = $_SESSION['user_id'];
$role    = $_SESSION['role'];

if (!$task_id) {
    echo '<div class="alert alert-danger">Invalid task ID.</div>';
    include 'includes/footer.php'; exit();
}

// Fetch task + project
$stmt = $pdo->prepare("SELECT t.*, p.title as project_title, p.id as project_id FROM tasks t JOIN projects p ON t.project_id = p.id WHERE t.id = ?");
$stmt->execute([$task_id]);
$task = $stmt->fetch();

if (!$task) {
    echo '<div class="alert alert-danger">Task not found.</div>';
    include 'includes/footer.php'; exit();
}

// Check access: admins always in; members only if assigned
$is_assigned = false;
if ($role === 'admin') {
    $is_assigned = true;
} else {
    $chk = $pdo->prepare("SELECT 1 FROM task_assignments WHERE task_id = ? AND user_id = ?");
    $chk->execute([$task_id, $user_id]);
    $is_assigned = (bool) $chk->fetch();
    if (!$is_assigned) {
        echo '<div class="alert alert-danger">Access Denied.</div>';
        include 'includes/footer.php'; exit();
    }
}

// Assignees
$asgn = $pdo->prepare("SELECT u.id, u.username FROM task_assignments ta JOIN users u ON ta.user_id = u.id WHERE ta.task_id = ?");
$asgn->execute([$task_id]);
$assignees = $asgn->fetchAll();

// All usernames (for @mention reference)
$allUsers = $pdo->query("SELECT username FROM users")->fetchAll(PDO::FETCH_COLUMN);

// Comments + reactions
$cStmt = $pdo->prepare(
    "SELECT c.id, c.comment, c.created_at, u.username, u.id as author_id FROM comments c 
     JOIN users u ON c.user_id = u.id 
     WHERE c.task_id = ? ORDER BY c.created_at ASC"
);
$cStmt->execute([$task_id]);
$comments = $cStmt->fetchAll();

// Fetch all reactions for these comments in one query
$reactions_by_comment = [];
$my_reactions_by_comment = [];
if (!empty($comments)) {
    $ids = implode(',', array_column($comments, 'id'));
    $rStmt = $pdo->query("SELECT comment_id, reaction_type, COUNT(*) as cnt FROM comment_reactions WHERE comment_id IN ($ids) GROUP BY comment_id, reaction_type");
    foreach ($rStmt->fetchAll() as $r) {
        $reactions_by_comment[$r['comment_id']][$r['reaction_type']] = (int)$r['cnt'];
    }
    $mStmt = $pdo->prepare("SELECT comment_id, reaction_type FROM comment_reactions WHERE comment_id IN ($ids) AND user_id = ?");
    $mStmt->execute([$user_id]);
    foreach ($mStmt->fetchAll() as $m) {
        $my_reactions_by_comment[$m['comment_id']][] = $m['reaction_type'];
    }
}

$allowed_emojis = ['👍', '❤️', '😂', '🎉', '🔥'];

// Helper: highlight @mentions
function highlightMentions(string $text, array $users): string {
    $text = htmlspecialchars($text, ENT_QUOTES);
    foreach ($users as $username) {
        $safe = preg_quote(htmlspecialchars($username), '/');
        $text = preg_replace(
            '/@(' . $safe . ')\b/',
            '<span class="mention">@$1</span>',
            $text
        );
    }
    return nl2br($text);
}

// Status/Priority badge helpers
function statusBadge($s) {
    $map = ['todo'=>'secondary','in_progress'=>'primary','review'=>'warning','done'=>'success'];
    $cls = $map[$s] ?? 'secondary';
    return "<span class='badge bg-$cls'>" . ucfirst(str_replace('_',' ',$s)) . "</span>";
}
function priorityBadge($p) {
    $map = ['low'=>'secondary','medium'=>'info','high'=>'warning','critical'=>'danger'];
    $cls = $map[$p] ?? 'secondary';
    return "<span class='badge bg-$cls'>" . ucfirst($p) . "</span>";
}
?>

<style>
.mention {
    color: #0d6efd;
    font-weight: 600;
    background: rgba(13,110,253,.1);
    border-radius: 4px;
    padding: 0 3px;
}
.comment-card { border-left: 3px solid #dee2e6; transition: border-color .2s; }
.comment-card:hover { border-left-color: #0d6efd; }
.reaction-btn {
    background: none;
    border: 1px solid #dee2e6;
    border-radius: 20px;
    padding: 2px 10px;
    font-size: .85rem;
    cursor: pointer;
    transition: all .15s;
}
.reaction-btn:hover { border-color: #0d6efd; background: rgba(13,110,253,.07); }
.reaction-btn.active { border-color: #0d6efd; background: rgba(13,110,253,.12); color: #0d6efd; font-weight: 600; }
</style>

<!-- Breadcrumb & Header -->
<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="dashboard.php" class="text-decoration-none">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="view_project.php?id=<?php echo $task['project_id']; ?>" class="text-decoration-none"><?php echo htmlspecialchars($task['project_title']); ?></a></li>
        <li class="breadcrumb-item active">Task</li>
    </ol>
</nav>

<div class="row g-4">
    <!-- Left: Task Details -->
    <div class="col-lg-4">
        <div class="card shadow-sm p-4 sticky-top" style="top:20px">
            <h4 class="fw-bold mb-3"><?php echo htmlspecialchars($task['title']); ?></h4>
            <p class="text-secondary"><?php echo $task['description'] ? nl2br(htmlspecialchars($task['description'])) : '<em class="text-muted">No description.</em>'; ?></p>

            <hr>
            <div class="row g-2 text-center">
                <div class="col-6">
                    <small class="text-muted d-block">Status</small>
                    <?php echo statusBadge($task['status']); ?>
                </div>
                <div class="col-6">
                    <small class="text-muted d-block">Priority</small>
                    <?php echo priorityBadge($task['priority']); ?>
                </div>
                <div class="col-12 mt-2">
                    <small class="text-muted d-block">Due Date</small>
                    <?php if ($task['due_date']): ?>
                        <?php
                        $due = strtotime($task['due_date']);
                        $overdue = $due < time() && $task['status'] !== 'done';
                        ?>
                        <span class="<?php echo $overdue ? 'text-danger fw-bold' : ''; ?>">
                            <?php echo date('M d, Y', $due); ?>
                            <?php if ($overdue): ?><small class="text-danger">(Overdue)</small><?php endif; ?>
                        </span>
                    <?php else: ?>
                        <span class="text-muted">Not set</span>
                    <?php endif; ?>
                </div>
            </div>

            <hr>
            <p class="text-muted mb-2 small fw-semibold">ASSIGNEES</p>
            <?php if ($assignees): ?>
                <?php foreach ($assignees as $a): ?>
                    <div class="d-flex align-items-center gap-2 mb-1">
                        <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center" style="width:30px;height:30px;font-size:.78rem;">
                            <?php echo strtoupper(substr($a['username'], 0, 1)); ?>
                        </div>
                        <span><?php echo htmlspecialchars($a['username']); ?></span>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p class="text-muted small">No assignees.</p>
            <?php endif; ?>

            <?php if ($role === 'admin'): ?>
                <hr>
                <div class="d-grid gap-1">
                    <a href="edit_task.php?id=<?php echo $task_id; ?>" class="btn btn-sm btn-outline-secondary">Edit Task</a>
                    <a href="delete_task.php?id=<?php echo $task_id; ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete this task?');">Delete Task</a>
                </div>
            <?php else: ?>
                <hr>
                <a href="update_task_status.php?id=<?php echo $task_id; ?>" class="btn btn-sm btn-outline-primary w-100">Update Status</a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Right: Comments -->
    <div class="col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header bg-white py-3 d-flex align-items-center gap-2">
                <i class="bi bi-chat-left-text-fill text-primary"></i>
                <h5 class="mb-0 fw-bold">Discussion</h5>
                <span class="badge bg-secondary ms-auto"><?php echo count($comments); ?></span>
            </div>
            <div class="card-body p-3">

                <!-- Comments List -->
                <div id="comments-list">
                <?php if (empty($comments)): ?>
                    <p class="text-muted text-center py-4" id="empty-msg">No comments yet. Be the first!</p>
                <?php endif; ?>

                <?php foreach ($comments as $c):
                    $is_mine = ($c['author_id'] == $user_id);
                    $cReactions = $reactions_by_comment[$c['id']] ?? [];
                    $myReactions = $my_reactions_by_comment[$c['id']] ?? [];
                ?>
                <div class="comment-card card mb-3 border" id="comment-<?php echo $c['id']; ?>">
                    <div class="card-body py-2 px-3">
                        <div class="d-flex justify-content-between align-items-start">
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <div class="rounded-circle bg-secondary text-white d-flex align-items-center justify-content-center" style="width:28px;height:28px;font-size:.75rem;">
                                    <?php echo strtoupper(substr($c['username'], 0, 1)); ?>
                                </div>
                                <span class="fw-semibold small"><?php echo htmlspecialchars($c['username']); ?></span>
                                <span class="text-muted small"><?php echo date('M d, Y H:i', strtotime($c['created_at'])); ?></span>
                            </div>
                            <?php if ($is_mine || $role === 'admin'): ?>
                            <button class="btn btn-sm btn-link text-danger p-0 delete-comment-btn" data-id="<?php echo $c['id']; ?>" title="Delete">
                                <i class="bi bi-trash3"></i>
                            </button>
                            <?php endif; ?>
                        </div>

                        <div class="comment-body ps-4 mt-1 small">
                            <?php echo highlightMentions($c['comment'], $allUsers); ?>
                        </div>

                        <!-- Reactions -->
                        <div class="reactions-row ps-4 mt-2 d-flex flex-wrap gap-1" data-comment-id="<?php echo $c['id']; ?>">
                            <?php foreach ($allowed_emojis as $emoji):
                                $cnt = $cReactions[$emoji] ?? 0;
                                $active = in_array($emoji, $myReactions) ? 'active' : '';
                            ?>
                            <button class="reaction-btn <?php echo $active; ?>" data-reaction="<?php echo htmlspecialchars($emoji); ?>" data-comment="<?php echo $c['id']; ?>">
                                <?php echo $emoji; ?> <span class="reaction-count"><?php echo $cnt > 0 ? $cnt : ''; ?></span>
                            </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
                </div>

                <!-- Add Comment Form -->
                <?php if ($is_assigned): ?>
                <div class="mt-3 border-top pt-3">
                    <label class="form-label small text-muted fw-semibold">ADD COMMENT</label>
                    <div class="input-group">
                        <textarea id="comment-input" class="form-control" rows="2" placeholder="Write a comment... Use @username to mention someone"></textarea>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mt-2">
                        <small class="text-muted">Tip: type @username to mention a teammate</small>
                        <button id="submit-comment" class="btn btn-primary btn-sm">
                            <i class="bi bi-send-fill me-1"></i>Post Comment
                        </button>
                    </div>
                </div>
                <?php endif; ?>

            </div>
        </div>
    </div>
</div>

<script>
const TASK_ID = <?php echo $task_id; ?>;
const CURRENT_USER = <?php echo json_encode($_SESSION['username']); ?>;
const CURRENT_USER_ID = <?php echo $user_id; ?>;
const ROLE = <?php echo json_encode($role); ?>;
const ALL_EMOJIS = <?php echo json_encode($allowed_emojis); ?>;

// --- Add Comment ---
document.getElementById('submit-comment')?.addEventListener('click', function () {
    const textarea = document.getElementById('comment-input');
    const text = textarea.value.trim();
    if (!text) return;

    const fd = new FormData();
    fd.append('action', 'add');
    fd.append('task_id', TASK_ID);
    fd.append('comment', text);

    fetch('handle_comment.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                textarea.value = '';
                document.getElementById('empty-msg')?.remove();
                appendComment(data.comment);
            } else {
                alert('Error: ' + data.error);
            }
        });
});

// --- Delete Comment ---
document.getElementById('comments-list').addEventListener('click', function (e) {
    const btn = e.target.closest('.delete-comment-btn');
    if (!btn) return;
    if (!confirm('Delete this comment?')) return;

    const commentId = btn.dataset.id;
    const fd = new FormData();
    fd.append('action', 'delete');
    fd.append('comment_id', commentId);

    fetch('handle_comment.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                document.getElementById('comment-' + commentId)?.remove();
            } else {
                alert('Error: ' + data.error);
            }
        });
});

// --- Reactions ---
document.getElementById('comments-list').addEventListener('click', function (e) {
    const btn = e.target.closest('.reaction-btn');
    if (!btn) return;

    const commentId = btn.dataset.comment;
    const reaction = btn.dataset.reaction;

    const fd = new FormData();
    fd.append('comment_id', commentId);
    fd.append('reaction_type', reaction);

    fetch('handle_reaction.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            if (!data.success) return;

            // Update all reaction buttons for this comment
            const row = document.querySelector(`.reactions-row[data-comment-id="${commentId}"]`);
            row.querySelectorAll('.reaction-btn').forEach(b => {
                const emoji = b.dataset.reaction;
                const cnt = data.counts[emoji] || 0;
                b.querySelector('.reaction-count').textContent = cnt > 0 ? cnt : '';
                b.classList.toggle('active', data.my_reactions.includes(emoji));
            });
        });
});

// --- Append new comment DOM ---
function highlightMentions(text) {
    // Escape HTML first
    const div = document.createElement('div');
    div.textContent = text;
    let html = div.innerHTML.replace(/\n/g, '<br>');
    // Replace @username
    html = html.replace(/@(\w+)/g, '<span class="mention">@$1</span>');
    return html;
}

function appendComment(c) {
    const canDelete = (c.user_id == CURRENT_USER_ID || ROLE === 'admin');
    const deleteBtn = canDelete
        ? `<button class="btn btn-sm btn-link text-danger p-0 delete-comment-btn" data-id="${c.id}" title="Delete"><i class="bi bi-trash3"></i></button>`
        : '';

    const emojiHTML = ALL_EMOJIS.map(e =>
        `<button class="reaction-btn" data-reaction="${e}" data-comment="${c.id}">${e} <span class="reaction-count"></span></button>`
    ).join('');

    const div = document.createElement('div');
    div.className = 'comment-card card mb-3 border';
    div.id = 'comment-' + c.id;
    div.innerHTML = `
        <div class="card-body py-2 px-3">
            <div class="d-flex justify-content-between align-items-start">
                <div class="d-flex align-items-center gap-2 mb-1">
                    <div class="rounded-circle bg-secondary text-white d-flex align-items-center justify-content-center" style="width:28px;height:28px;font-size:.75rem;">
                        ${c.username.charAt(0).toUpperCase()}
                    </div>
                    <span class="fw-semibold small">${c.username}</span>
                    <span class="text-muted small">Just now</span>
                </div>
                ${deleteBtn}
            </div>
            <div class="comment-body ps-4 mt-1 small">${highlightMentions(c.comment)}</div>
            <div class="reactions-row ps-4 mt-2 d-flex flex-wrap gap-1" data-comment-id="${c.id}">
                ${emojiHTML}
            </div>
        </div>`;
    document.getElementById('comments-list').appendChild(div);
}
</script>

<?php include 'includes/footer.php'; ?>
