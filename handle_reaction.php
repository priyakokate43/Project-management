<?php
// handle_reaction.php - AJAX toggle for emoji reactions on comments
require_once 'config/db.php';
session_start();

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

$user_id = $_SESSION['user_id'];
$comment_id = intval($_POST['comment_id'] ?? 0);
$reaction_type = trim($_POST['reaction_type'] ?? '');

$allowed_reactions = ['👍', '❤️', '😂', '🎉', '🔥'];
if (!$comment_id || !in_array($reaction_type, $allowed_reactions)) {
    echo json_encode(['success' => false, 'error' => 'Invalid input']);
    exit();
}

// Check if reaction already exists
$check = $pdo->prepare("SELECT id FROM comment_reactions WHERE comment_id = ? AND user_id = ? AND reaction_type = ?");
$check->execute([$comment_id, $user_id, $reaction_type]);
$existing = $check->fetch();

if ($existing) {
    // Remove reaction
    $pdo->prepare("DELETE FROM comment_reactions WHERE id = ?")->execute([$existing['id']]);
    $toggled = 'removed';
} else {
    // Add reaction
    $pdo->prepare("INSERT INTO comment_reactions (comment_id, user_id, reaction_type) VALUES (?, ?, ?)")
        ->execute([$comment_id, $user_id, $reaction_type]);
    $toggled = 'added';
}

// Return fresh counts for all reactions on this comment
$stmt = $pdo->prepare("SELECT reaction_type, COUNT(*) as cnt FROM comment_reactions WHERE comment_id = ? GROUP BY reaction_type");
$stmt->execute([$comment_id]);
$counts_raw = $stmt->fetchAll(PDO::FETCH_ASSOC);

$counts = [];
foreach ($counts_raw as $row) {
    $counts[$row['reaction_type']] = intval($row['cnt']);
}

// Return which reactions the current user has on this comment
$my_stmt = $pdo->prepare("SELECT reaction_type FROM comment_reactions WHERE comment_id = ? AND user_id = ?");
$my_stmt->execute([$comment_id, $user_id]);
$my_reactions = $my_stmt->fetchAll(PDO::FETCH_COLUMN);

echo json_encode([
    'success' => true,
    'toggled' => $toggled,
    'reaction_type' => $reaction_type,
    'counts' => $counts,
    'my_reactions' => $my_reactions
]);
?>
