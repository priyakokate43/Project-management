<?php
require_once 'includes/auth_check.php';
require_once 'config/db.php';
require_once 'includes/activity_logger.php';
include 'includes/header.php';

// Only admins can access this page
if ($_SESSION['role'] !== 'admin') {
    header("Location: dashboard.php");
    exit();
}

$project_id = $_GET['id'] ?? null;

if (!$project_id) {
    echo '<div class="alert alert-danger container mt-4">Invalid Project ID.</div>';
    include 'includes/footer.php';
    exit();
}

// Fetch existing project data
$stmt = $pdo->prepare("SELECT * FROM projects WHERE id = ?");
$stmt->execute([$project_id]);
$project = $stmt->fetch();

if (!$project) {
    echo '<div class="alert alert-danger container mt-4">Project not found.</div>';
    include 'includes/footer.php';
    exit();
}

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $title = trim($_POST['title']);
    $description = trim($_POST['description']);
    $status = $_POST['status'];
    $start_date = !empty($_POST['start_date']) ? $_POST['start_date'] : null;
    $end_date = !empty($_POST['end_date']) ? $_POST['end_date'] : null;

    if (empty($title)) {
        $message = "Project title is required.";
        $messageType = "danger";
    } else {
        try {
            $stmt = $pdo->prepare("UPDATE projects SET title = ?, description = ?, status = ?, start_date = ?, end_date = ? WHERE id = ?");
            if ($stmt->execute([$title, $description, $status, $start_date, $end_date, $project_id])) {
                logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_id'], "Updated project \"$title\"", 'project', $project_id);
                $message = "Project updated successfully!";
                $messageType = "success";
                
                // Refresh data
                $project['title'] = $title;
                $project['description'] = $description;
                $project['status'] = $status;
                $project['start_date'] = $start_date;
                $project['end_date'] = $end_date;
            }
        } catch (PDOException $e) {
            $message = "Error updating project: " . $e->getMessage();
            $messageType = "danger";
        }
    }
}
?>

<div class="row justify-content-center">
    <div class="col-md-8">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="dashboard.php" class="text-decoration-none">Dashboard</a></li>
                <li class="breadcrumb-item"><a href="view_project.php?id=<?php echo $project_id; ?>" class="text-decoration-none"><?php echo htmlspecialchars($project['title']); ?></a></li>
                <li class="breadcrumb-item active" aria-current="page">Edit Project</li>
            </ol>
        </nav>
        
        <div class="card shadow p-4">
            <div class="mb-4">
                <h2 class="fw-bold">Edit Project</h2>
                <p class="text-secondary">Update the details for "<?php echo htmlspecialchars($project['title']); ?>"</p>
            </div>

            <?php if ($message): ?>
                <div class="alert alert-<?php echo $messageType; ?> alert-dismissible fade show" role="alert">
                    <?php echo $message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <form action="edit_project.php?id=<?php echo $project_id; ?>" method="POST">
                <div class="mb-3">
                    <label for="title" class="form-label">Project Title <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="title" name="title" value="<?php echo htmlspecialchars($project['title']); ?>" required>
                </div>
                
                <div class="mb-3">
                    <label for="description" class="form-label">Description</label>
                    <textarea class="form-control" id="description" name="description" rows="3"><?php echo htmlspecialchars($project['description']); ?></textarea>
                </div>
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="status" class="form-label">Status</label>
                        <select class="form-select" id="status" name="status">
                            <option value="planned" <?php echo $project['status'] === 'planned' ? 'selected' : ''; ?>>Planned</option>
                            <option value="active" <?php echo $project['status'] === 'active' ? 'selected' : ''; ?>>Active</option>
                            <option value="on_hold" <?php echo $project['status'] === 'on_hold' ? 'selected' : ''; ?>>On Hold</option>
                            <option value="completed" <?php echo $project['status'] === 'completed' ? 'selected' : ''; ?>>Completed</option>
                        </select>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="start_date" class="form-label">Start Date</label>
                        <input type="date" class="form-control" id="start_date" name="start_date" value="<?php echo $project['start_date']; ?>">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="end_date" class="form-label">End Date</label>
                        <input type="date" class="form-control" id="end_date" name="end_date" value="<?php echo $project['end_date']; ?>">
                    </div>
                </div>

                <div class="d-grid gap-2 mt-4">
                    <button type="submit" class="btn btn-primary">Update Project</button>
                    <a href="view_project.php?id=<?php echo $project_id; ?>" class="btn btn-outline-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
