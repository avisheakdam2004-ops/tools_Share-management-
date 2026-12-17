<?php
require_once 'db_connect.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullname = trim($_POST['fullname'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $phone    = trim($_POST['phone'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $role     = $_POST['role'] ?? 'renter';
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm'] ?? '';

    if (!in_array($role, ['renter', 'owner'], true)) {
        $role = 'renter';
    }

    if ($fullname === '' || $email === '' || $phone === '' || $password === '') {
        $error = 'All required fields must be filled out.';
    } elseif ($password !== $confirm) {
        $error = 'Password and Confirm Password do not match.';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters long.';
    } else {
        $check = $conn->prepare("SELECT user_id FROM users WHERE email = ? LIMIT 1");
        $check->bind_param("s", $email);
        $check->execute();
        $check->store_result();

        if ($check->num_rows > 0) {
            $error = 'An account with this email already exists.';
        } else {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("INSERT INTO users (full_name, email, phone, location, role, password, status) VALUES (?, ?, ?, ?, ?, ?, 'Verified')");
            $stmt->bind_param("ssssss", $fullname, $email, $phone, $location, $role, $hashed);

            if ($stmt->execute()) {
                set_flash('success', 'Account created successfully! You can now log in.');
                header('Location: login.php');
                exit;
            } else {
                $error = 'Registration failed: ' . $conn->error;
            }
            $stmt->close();
        }
        $check->close();
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Register - ToolShare Bangladesh</title>
    <link rel="stylesheet" href="style.css">
</head>

<body>

    <div class="page-title">
        <h1>ToolShare</h1>
        <p>Create Your Account &amp; Start Sharing or Renting Tools</p>
    </div>

    <?php if ($error !== ''): ?>
        <div class="alert alert-error alert-small"><?php echo esc($error); ?></div>
    <?php endif; ?>

    <div class="box small">
        <h3>User Registration</h3>

        <form method="POST" action="register.php">
            <div>
                <label for="fullname">Full Name:</label>
                <input type="text" name="fullname" id="fullname" placeholder="e.g., Tanvir Ahmed" value="<?php echo esc($_POST['fullname'] ?? ''); ?>" required>
            </div>

            <div>
                <label for="email">Email Address:</label>
                <input type="email" name="email" id="email" placeholder="example@email.com" value="<?php echo esc($_POST['email'] ?? ''); ?>" required>
            </div>

            <div>
                <label for="phone">Phone Number:</label>
                <input type="text" name="phone" id="phone" placeholder="017XXXXXXXX" value="<?php echo esc($_POST['phone'] ?? ''); ?>" required>
            </div>

            <div>
                <label for="location">City / Area:</label>
                <select name="location" id="location">
                    <option value="Dhaka - Dhanmondi">Dhaka - Dhanmondi</option>
                    <option value="Dhaka - Uttara">Dhaka - Uttara</option>
                    <option value="Dhaka - Mirpur">Dhaka - Mirpur</option>
                    <option value="Dhaka - Gulshan / Banani">Dhaka - Gulshan / Banani</option>
                    <option value="Dhaka - Bashundhara R/A">Dhaka - Bashundhara R/A</option>
                    <option value="Chattogram">Chattogram</option>
                    <option value="Sylhet">Sylhet</option>
                    <option value="Rajshahi">Rajshahi</option>
                </select>
            </div>

            <div>
                <label for="role">Register As:</label>
                <select name="role" id="role">
                    <option value="renter">Renter</option>
                    <option value="owner">Tool Owner</option>
                </select>
            </div>

            <div>
                <label for="password">Password:</label>
                <input type="password" name="password" id="password" placeholder="At least 6 characters" required>
            </div>

            <div>
                <label for="confirm">Confirm Password:</label>
                <input type="password" name="confirm" id="confirm" placeholder="Re-enter password" required>
            </div>

            <div class="btn-group">
                <input type="submit" value="Register">
                <input type="reset" value="Clear">
            </div>
        </form>

        <p class="center muted">Already have an account? <a href="login.php">Login here</a></p>
    </div>

</body>
</html>
