<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PMO - Project Management Office</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <!-- Google Fonts: Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            letter-spacing: -0.011em;
        }
        .fw-bold { font-weight: 700 !important; }
        .fw-semibold { font-weight: 600 !important; }
        .fw-medium { font-weight: 500 !important; }
    </style>
</head>
<body class="bg-light">
<?php 
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Fetch unread notification count for bell badge
$_unread_count = 0;
if (isset($_SESSION['user_id'])) {
    try {
        require_once __DIR__ . '/../config/db.php';
        $_uid   = $_SESSION['user_id'];
        $_role  = $_SESSION['role'] ?? '';
        $_admin_id = $_uid;
        if ($_role !== 'admin') {
            $_s = $pdo->prepare("SELECT created_by FROM users WHERE id = ?");
            $_s->execute([$_uid]);
            $_admin_id = (int)($_s->fetchColumn() ?: $_uid);
        }
        $_ns = $pdo->prepare(
            "SELECT COUNT(*) FROM activities a
             WHERE a.admin_id = ?
               AND a.id NOT IN (SELECT activity_id FROM activity_reads WHERE user_id = ?)"
        );
        $_ns->execute([$_admin_id, $_uid]);
        $_unread_count = (int)$_ns->fetchColumn();
    } catch (Exception $e) { /* tables may not exist yet */ }
}
?>
<nav class="navbar navbar-expand-lg navbar-dark bg-primary mb-4">
    <div class="container">
        <a class="navbar-brand fw-bold" href="index.php">
            Project Management System
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto align-items-center">
                <?php if(isset($_SESSION['user_id'])): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="dashboard.php">Dashboard</a>
                    </li>
                    <?php if($_SESSION['role'] === 'admin'): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="manage_team.php">Manage Team</a>
                    </li>
                    <?php endif; ?>
                    <!-- Notification Bell -->
                    <li class="nav-item me-2">
                        <a class="nav-link position-relative" href="notifications.php" title="Notifications">
                            <i class="bi bi-bell-fill fs-5"></i>
                            <?php if ($_unread_count > 0): ?>
                            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" style="font-size:.6rem;">
                                <?php echo $_unread_count > 99 ? '99+' : $_unread_count; ?>
                            </span>
                            <?php endif; ?>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link text-danger" href="logout.php">Logout</a>
                    </li>
                <?php else: ?>
                    <li class="nav-item">
                        <a class="nav-link" href="login.php">Login</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="register.php">Admin Sign Up</a>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>
<div class="container">
