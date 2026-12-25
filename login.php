<?php
require_once 'config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit();
}

$message = '';
$messageType = '';
$signin_as_member = false;

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    $signin_as_member = isset($_POST['signin_as_member']);
    $expected_role = $signin_as_member ? 'member' : 'admin';

    if (empty($username) || empty($password)) {
        $message = "Please fill in all fields.";
        $messageType = "danger";
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            if ($user['role'] !== $expected_role) {
                $role_label = $expected_role === 'member' ? 'member' : 'admin';
                $message = "This account is not a <strong>$role_label</strong> account. Please adjust the sign-in option below.";
                $messageType = "danger";
            } else {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['role'] = $user['role'];
                header("Location: dashboard.php");
                exit();
            }
        } else {
            $message = "Invalid username or password.";
            $messageType = "danger";
        }
    }
}

include 'includes/header.php';
?>

<div class="row justify-content-center mt-5">
    <div class="col-md-5">
        <div class="card shadow p-4">
            <div class="text-center mb-4">
                <i class="bi bi-shield-lock-fill text-primary display-4"></i>
                <h2 class="mt-2 fw-bold">Login</h2>
                <p class="text-secondary">Access your project management dashboard</p>
            </div>

            <?php if ($message): ?>
                <div class="alert alert-<?php echo $messageType; ?> alert-dismissible fade show" role="alert">
                    <?php echo $message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <form action="login.php" method="POST">
                <div class="mb-3">
                    <label for="username" class="form-label">Username</label>
                    <input type="text" class="form-control" id="username" name="username" required>
                </div>
                <div class="mb-3">
                    <label for="password" class="form-label">Password</label>
                    <input type="password" class="form-control" id="password" name="password" required>
                </div>

                <div class="mb-4">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="signin_as_member" name="signin_as_member" <?php echo $signin_as_member ? 'checked' : ''; ?>>
                        <label class="form-check-label text-secondary" for="signin_as_member">
                            Sign in as <strong>Member</strong> <span class="text-muted">(uncheck for Admin)</span>
                        </label>
                    </div>
                </div>

                <div class="d-grid gap-2 mt-2">
                    <button type="submit" class="btn btn-primary">Sign In</button>
                </div>
            </form>
            <div class="mt-4 text-center">
                <p class="text-secondary">Don't have an admin account? <a href="register.php" class="text-primary text-decoration-none">Sign up</a></p>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
