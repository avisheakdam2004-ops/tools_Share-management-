<?php
require_once 'db_connect.php';

if (isset($_SESSION['user_id']) && isset($_SESSION['role'])) {
    header('Location: ' . dashboard_url($_SESSION['role']));
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';
    $role  = $_POST['role'] ?? 'renter';

    if ($email === '' || $pass === '') {
        $error = 'Please enter both email and password.';
    } else {
        $stmt = $conn->prepare("SELECT user_id, full_name, email, role, password, status FROM users WHERE email = ? AND role = ? LIMIT 1");
        $stmt->bind_param("ss", $email, $role);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $stmt->close();

        if ($user && verify_user_password($pass, $user['password'])) {
            if ($user['status'] === 'Suspended') {
                $error = 'Your account has been suspended by an administrator.';
            } else {
                $_SESSION['user_id']   = (int)$user['user_id'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['email']     = $user['email'];
                $_SESSION['role']      = $user['role'];

                set_flash('success', 'Welcome back, ' . $user['full_name'] . '!');
                header('Location: ' . dashboard_url($user['role']));
                exit;
            }
        } else {
            $error = 'Invalid email, password, or selected role.';
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Login - ToolShare Bangladesh</title>
    <link rel="stylesheet" href="style.css">
</head>

<body>

    <div class="page-title">
        <h1>ToolShare</h1>
        <p>A Tool-Rental Marketplace for Bangladesh</p>
    </div>

    <?php if ($error !== ''): ?>
        <div class="alert alert-error alert-small"><?php echo esc($error); ?></div>
    <?php endif; ?>
    <?php
    if (!empty($_SESSION['flash'])) {
        $fType = $_SESSION['flash']['type'] === 'success' ? 'alert-success' : 'alert-error';
        echo "<div class='alert {$fType} alert-small'>" . esc($_SESSION['flash']['message']) . "</div>";
        unset($_SESSION['flash']);
    }
    ?>

    <div class="box small">
        <h3>Login to Your Account</h3>

        <form method="POST" action="login.php">
            <div>
                <label for="email">Email Address:</label>
                <input type="email" name="email" id="email" placeholder="example@email.com" value="<?php echo esc($_POST['email'] ?? ''); ?>" required>
            </div>

            <div>
                <label for="password">Password:</label>
                <input type="password" name="password" id="password" placeholder="Enter your password" required>
            </div>

            <div>
                <label for="role">Login As:</label>
                <select name="role" id="role">
                    <option value="renter" <?php echo (($_POST['role'] ?? '') === 'renter') ? 'selected' : ''; ?>>Renter (Borrow Tools)</option>
                    <option value="owner" <?php echo (($_POST['role'] ?? '') === 'owner') ? 'selected' : ''; ?>>Tool Owner (Rent Out Tools)</option>
                    <option value="admin" <?php echo (($_POST['role'] ?? '') === 'admin') ? 'selected' : ''; ?>>Admin</option>
                </select>
            </div>

            <div class="btn-group">
                <input type="submit" value="Login">
                <input type="reset" value="Clear">
            </div>
        </form>

        <p class="center muted">New to ToolShare? <a href="register.php">Create an account</a></p>

        <div class="demo-box">
            <p><b>Demo Accounts (after importing database.sql):</b></p>
            <p><b>Renter:</b> tanvir@toolshare.bd / 123456</p>
            <p><b>Tool Owner:</b> rafiq@toolshare.bd / 123456</p>
            <p><b>Admin:</b> admin@toolshare.bd / admin123</p>
        </div>
    </div>

</body>
</html>
