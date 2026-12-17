<?php
require_once 'db_connect.php';
require_role(['renter', 'owner', 'admin']);

$user_id = (int)$_SESSION['user_id'];
$dash    = dashboard_url($_SESSION['role']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $fullname = trim($_POST['fullname'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $phone    = trim($_POST['phone'] ?? '');
        $location = trim($_POST['location'] ?? '');

        if ($fullname === '' || $email === '' || $phone === '') {
            set_flash('error', 'Name, email, and phone are required.');
        } else {
            $uStmt = $conn->prepare("UPDATE users SET full_name = ?, email = ?, phone = ?, location = ? WHERE user_id = ?");
            $uStmt->bind_param("ssssi", $fullname, $email, $phone, $location, $user_id);
            if ($uStmt->execute()) {
                $_SESSION['full_name'] = $fullname;
                $_SESSION['email']     = $email;
                set_flash('success', 'Profile updated successfully!');
            } else {
                set_flash('error', 'Could not update profile (email may already be in use).');
            }
            $uStmt->close();
        }
        header('Location: profile.php');
        exit;
    }

    if ($action === 'change_password') {
        $oldpass = $_POST['oldpass'] ?? '';
        $newpass = $_POST['newpass'] ?? '';
        $confirm = $_POST['confirm'] ?? '';

        $pStmt = $conn->prepare("SELECT password FROM users WHERE user_id = ? LIMIT 1");
        $pStmt->bind_param("i", $user_id);
        $pStmt->execute();
        $row = $pStmt->get_result()->fetch_assoc();
        $pStmt->close();

        if (!$row || !verify_user_password($oldpass, $row['password'])) {
            set_flash('error', 'Current password is incorrect.');
        } elseif (strlen($newpass) < 6) {
            set_flash('error', 'New password must be at least 6 characters.');
        } elseif ($newpass !== $confirm) {
            set_flash('error', 'New password and confirmation do not match.');
        } else {
            $hashed = password_hash($newpass, PASSWORD_DEFAULT);
            $uStmt = $conn->prepare("UPDATE users SET password = ? WHERE user_id = ?");
            $uStmt->bind_param("si", $hashed, $user_id);
            $uStmt->execute();
            $uStmt->close();
            set_flash('success', 'Password changed successfully!');
        }
        header('Location: profile.php');
        exit;
    }

    if ($action === 'delete_account') {
        if ($_SESSION['role'] === 'admin') {
            set_flash('error', 'Admin accounts cannot be self-deleted.');
            header('Location: profile.php');
            exit;
        }
        $dStmt = $conn->prepare("DELETE FROM users WHERE user_id = ?");
        $dStmt->bind_param("i", $user_id);
        $dStmt->execute();
        $dStmt->close();

        session_unset();
        session_destroy();
        session_start();
        set_flash('success', 'Your account has been permanently deleted.');
        header('Location: login.php');
        exit;
    }
}

$uStmt = $conn->prepare("SELECT full_name, email, phone, location, role, status FROM users WHERE user_id = ? LIMIT 1");
$uStmt->bind_param("i", $user_id);
$uStmt->execute();
$user = $uStmt->get_result()->fetch_assoc();
$uStmt->close();
?>
<!DOCTYPE html>
<html>
<head>
    <title>My Profile - ToolShare</title>
    <link rel="stylesheet" href="style.css">
</head>

<body>

    <header>
        <h2>Tool<span>Share</span></h2>
        <nav>
            <a href="<?php echo esc($dash); ?>">Back to Dashboard</a>
            <a href="profile.php" class="active">Profile</a>
            <a href="logout.php" class="logout-link">Logout</a>
        </nav>
    </header>

    <div class="page-title">
        <h1>My Profile</h1>
        <p>Manage your personal details, location, and account security</p>
    </div>

    <?php show_flash(); ?>

    <div class="box small">
        <h3>Profile Information</h3>
        <form method="POST" action="profile.php">
            <input type="hidden" name="action" value="update_profile">
            <div>
                <label for="fullname">Full Name:</label>
                <input type="text" name="fullname" id="fullname" value="<?php echo esc($user['full_name'] ?? ''); ?>" required>
            </div>
            <div>
                <label for="email">Email Address:</label>
                <input type="email" name="email" id="email" value="<?php echo esc($user['email'] ?? ''); ?>" required>
            </div>
            <div>
                <label for="phone">Phone Number:</label>
                <input type="text" name="phone" id="phone" value="<?php echo esc($user['phone'] ?? ''); ?>" required>
            </div>
            <div>
                <label for="location">City / Area:</label>
                <input type="text" name="location" id="location" value="<?php echo esc($user['location'] ?? ''); ?>" required>
            </div>
            <div>
                <label>Account Role &amp; Status:</label>
                <input type="text" value="<?php echo esc(ucfirst($user['role'] ?? '') . ' (' . ($user['status'] ?? '') . ')'); ?>" disabled>
            </div>
            <div class="btn-group">
                <input type="submit" value="Save Changes">
            </div>
        </form>
    </div>

    <div class="box small">
        <h3>Change Password</h3>
        <form method="POST" action="profile.php">
            <input type="hidden" name="action" value="change_password">
            <div>
                <label for="oldpass">Current Password:</label>
                <input type="password" name="oldpass" id="oldpass" required>
            </div>
            <div>
                <label for="newpass">New Password:</label>
                <input type="password" name="newpass" id="newpass" required>
            </div>
            <div>
                <label for="confirm">Confirm New Password:</label>
                <input type="password" name="confirm" id="confirm" required>
            </div>
            <div class="btn-group">
                <input type="submit" value="Update Password">
            </div>
        </form>
    </div>

    <?php if (($_SESSION['role'] ?? '') !== 'admin'): ?>
    <div class="box small">
        <h3>Danger Zone</h3>
        <p class="muted">Deleting your account will permanently remove your listings, bookings, and rental history.</p>
        <form method="POST" action="profile.php" onsubmit="return confirm('Are you sure you want to permanently delete your account?');">
            <input type="hidden" name="action" value="delete_account">
            <input type="submit" value="Delete My Account" class="danger">
        </form>
    </div>
    <?php endif; ?>

</body>
</html>
