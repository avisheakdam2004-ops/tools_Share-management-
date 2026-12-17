<?php
require_once 'db_connect.php';
require_role('admin');

$admin_id = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. User Management (Verify / Suspend / Remove)
    if ($action === 'user_action') {
        $target_id = (int)($_POST['user_id'] ?? 0);
        $op        = $_POST['op'] ?? '';

        if ($target_id === $admin_id) {
            set_flash('error', 'You cannot modify or remove your own admin account here.');
        } elseif ($op === 'Verify' || $op === 'Suspend') {
            $new_status = ($op === 'Verify') ? 'Verified' : 'Suspended';
            $uStmt = $conn->prepare("UPDATE users SET status = ? WHERE user_id = ?");
            $uStmt->bind_param("si", $new_status, $target_id);
            $uStmt->execute();
            $uStmt->close();
            set_flash('success', 'User status updated to ' . $new_status . '.');
        } elseif ($op === 'Remove') {
            $dStmt = $conn->prepare("DELETE FROM users WHERE user_id = ? AND role != 'admin'");
            $dStmt->bind_param("i", $target_id);
            $dStmt->execute();
            $dStmt->close();
            set_flash('success', 'User account removed.');
        }
        header('Location: admin.php#users');
        exit;
    }

    // 2. Tool Listing Moderation (Approve / Flag / Remove)
    if ($action === 'tool_action') {
        $tool_id = (int)($_POST['tool_id'] ?? 0);
        $op      = $_POST['op'] ?? '';

        if ($op === 'Approve' || $op === 'Flag') {
            $new_status = ($op === 'Approve') ? 'Approved' : 'Flagged';
            $tStmt = $conn->prepare("UPDATE tools SET approval_status = ? WHERE tool_id = ?");
            $tStmt->bind_param("si", $new_status, $tool_id);
            $tStmt->execute();
            $tStmt->close();
            set_flash('success', 'Tool listing marked as ' . $new_status . '.');
        } elseif ($op === 'Remove') {
            $dStmt = $conn->prepare("DELETE FROM tools WHERE tool_id = ?");
            $dStmt->bind_param("i", $tool_id);
            $dStmt->execute();
            $dStmt->close();
            set_flash('success', 'Tool listing removed from platform.');
        }
        header('Location: admin.php#listings');
        exit;
    }

    // 3. Review Moderation (Delete Review)
    if ($action === 'delete_review') {
        $review_id = (int)($_POST['review_id'] ?? 0);
        $rStmt = $conn->prepare("DELETE FROM reviews WHERE review_id = ?");
        $rStmt->bind_param("i", $review_id);
        $rStmt->execute();
        $rStmt->close();
        set_flash('success', 'Review removed.');
        header('Location: admin.php#activity');
        exit;
    }
}

// Overview Stats
$total_users    = (int)$conn->query("SELECT COUNT(*) AS c FROM users")->fetch_assoc()['c'];
$total_tools    = (int)$conn->query("SELECT COUNT(*) AS c FROM tools")->fetch_assoc()['c'];
$active_bks     = (int)$conn->query("SELECT COUNT(*) AS c FROM bookings WHERE status IN ('Pending','Approved','Ongoing')")->fetch_assoc()['c'];
$total_volume   = (float)$conn->query("SELECT COALESCE(SUM(amount), 0) AS s FROM payments WHERE payment_status = 'Paid'")->fetch_assoc()['s'];

$users_list = $conn->query("SELECT user_id, full_name, email, role, location, status FROM users ORDER BY user_id DESC")->fetch_all(MYSQLI_ASSOC);

$tools_list = $conn->query("
    SELECT t.*, u.full_name AS owner_name
    FROM tools t
    JOIN users u ON t.owner_id = u.user_id
    ORDER BY t.tool_id DESC
")->fetch_all(MYSQLI_ASSOC);

$bookings_list = $conn->query("
    SELECT b.*, t.tool_name, r.full_name AS renter_name, o.full_name AS owner_name, p.payment_method, p.payment_status
    FROM bookings b
    JOIN tools t ON b.tool_id = t.tool_id
    JOIN users r ON b.renter_id = r.user_id
    JOIN users o ON t.owner_id = o.user_id
    LEFT JOIN payments p ON p.booking_id = b.booking_id
    ORDER BY b.booking_id DESC
")->fetch_all(MYSQLI_ASSOC);

$reviews_list = $conn->query("
    SELECT rv.*, t.tool_name, u.full_name AS renter_name
    FROM reviews rv
    JOIN tools t ON rv.tool_id = t.tool_id
    JOIN users u ON rv.renter_id = u.user_id
    ORDER BY rv.review_id DESC
")->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Admin Dashboard - ToolShare</title>
    <link rel="stylesheet" href="style.css">
</head>

<body>

    <header>
        <h2>Tool<span>Share</span> | Admin</h2>
        <nav>
            <a href="#overview" class="active">Overview</a>
            <a href="#users">Users</a>
            <a href="#listings">Tool Listings</a>
            <a href="#bookings">Bookings</a>
            <a href="#activity">Reviews</a>
            <a href="profile.php">Profile</a>
            <a href="logout.php" class="logout-link">Logout</a>
        </nav>
    </header>

    <div class="page-title">
        <h1>Admin Dashboard</h1>
        <p>Manage platform users, monitor tool listings, and oversee bookings across Bangladesh</p>
    </div>

    <?php show_flash(); ?>

    <div class="box" id="overview">
        <h3>Platform Overview</h3>
        <div class="cards">
            <div class="card"><span>Total Users</span><b><?php echo $total_users; ?></b></div>
            <div class="card"><span>Listed Tools</span><b><?php echo $total_tools; ?></b></div>
            <div class="card accent"><span>Active Bookings</span><b><?php echo $active_bks; ?></b></div>
            <div class="card"><span>Platform Volume</span><b><?php echo number_format($total_volume, 0); ?> BDT</b></div>
        </div>
    </div>

    <div class="box" id="users">
        <h3>Manage Users</h3>
        <div class="table-wrap">
            <table>
                <tr>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Location</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
                <?php foreach ($users_list as $u): ?>
                    <tr>
                        <td><b><?php echo esc($u['full_name']); ?></b></td>
                        <td><?php echo esc($u['email']); ?></td>
                        <td><?php echo esc(ucfirst($u['role'])); ?></td>
                        <td><?php echo esc($u['location']); ?></td>
                        <td><span class="badge <?php echo badge_class($u['status']); ?>"><?php echo esc($u['status']); ?></span></td>
                        <td>
                            <?php if ((int)$u['user_id'] === $admin_id): ?>
                                <span class="muted">Current Admin</span>
                            <?php else: ?>
                                <?php if ($u['status'] !== 'Verified'): ?>
                                    <form method="POST" action="admin.php" class="inline-form">
                                        <input type="hidden" name="action" value="user_action">
                                        <input type="hidden" name="user_id" value="<?php echo (int)$u['user_id']; ?>">
                                        <input type="hidden" name="op" value="Verify">
                                        <input type="submit" value="Verify" class="btn-sm">
                                    </form>
                                <?php else: ?>
                                    <form method="POST" action="admin.php" class="inline-form">
                                        <input type="hidden" name="action" value="user_action">
                                        <input type="hidden" name="user_id" value="<?php echo (int)$u['user_id']; ?>">
                                        <input type="hidden" name="op" value="Suspend">
                                        <input type="submit" value="Suspend" class="warning btn-sm">
                                    </form>
                                <?php endif; ?>
                                <?php if ($u['role'] !== 'admin'): ?>
                                    <form method="POST" action="admin.php" class="inline-form" onsubmit="return confirm('Remove this user and their data?');">
                                        <input type="hidden" name="action" value="user_action">
                                        <input type="hidden" name="user_id" value="<?php echo (int)$u['user_id']; ?>">
                                        <input type="hidden" name="op" value="Remove">
                                        <input type="submit" value="Remove" class="danger btn-sm">
                                    </form>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>
    </div>

    <div class="box" id="listings">
        <h3>Monitor Tool Listings</h3>
        <div class="table-wrap">
            <table>
                <tr>
                    <th>Tool Name</th>
                    <th>Category</th>
                    <th>Owner</th>
                    <th>Daily Rate</th>
                    <th>Location</th>
                    <th>Approval</th>
                    <th>Action</th>
                </tr>
                <?php foreach ($tools_list as $t): ?>
                    <tr>
                        <td><b><?php echo esc($t['tool_name']); ?></b></td>
                        <td><?php echo esc($t['category']); ?></td>
                        <td><?php echo esc($t['owner_name']); ?></td>
                        <td class="price-tag"><?php echo number_format((float)$t['daily_price'], 0); ?> BDT</td>
                        <td><?php echo esc($t['location']); ?></td>
                        <td><span class="badge <?php echo badge_class($t['approval_status']); ?>"><?php echo esc($t['approval_status']); ?></span></td>
                        <td>
                            <?php if ($t['approval_status'] !== 'Approved'): ?>
                                <form method="POST" action="admin.php" class="inline-form">
                                    <input type="hidden" name="action" value="tool_action">
                                    <input type="hidden" name="tool_id" value="<?php echo (int)$t['tool_id']; ?>">
                                    <input type="hidden" name="op" value="Approve">
                                    <input type="submit" value="Approve" class="btn-sm">
                                </form>
                            <?php else: ?>
                                <form method="POST" action="admin.php" class="inline-form">
                                    <input type="hidden" name="action" value="tool_action">
                                    <input type="hidden" name="tool_id" value="<?php echo (int)$t['tool_id']; ?>">
                                    <input type="hidden" name="op" value="Flag">
                                    <input type="submit" value="Flag" class="warning btn-sm">
                                </form>
                            <?php endif; ?>
                            <form method="POST" action="admin.php" class="inline-form" onsubmit="return confirm('Remove this tool listing?');">
                                <input type="hidden" name="action" value="tool_action">
                                <input type="hidden" name="tool_id" value="<?php echo (int)$t['tool_id']; ?>">
                                <input type="hidden" name="op" value="Remove">
                                <input type="submit" value="Remove" class="danger btn-sm">
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>
    </div>

    <div class="box" id="bookings">
        <h3>Oversee Bookings &amp; Payments</h3>
        <div class="table-wrap">
            <table>
                <tr>
                    <th>Booking ID</th>
                    <th>Tool</th>
                    <th>Renter</th>
                    <th>Owner</th>
                    <th>Amount</th>
                    <th>Payment</th>
                    <th>Status</th>
                </tr>
                <?php foreach ($bookings_list as $b): ?>
                    <tr>
                        <td>#TS-<?php echo (int)$b['booking_id']; ?></td>
                        <td><?php echo esc($b['tool_name']); ?></td>
                        <td><?php echo esc($b['renter_name']); ?></td>
                        <td><?php echo esc($b['owner_name']); ?></td>
                        <td class="price-tag"><?php echo number_format((float)$b['total_cost'], 0); ?> BDT</td>
                        <td><?php echo esc($b['payment_method'] ?? 'Unpaid'); ?></td>
                        <td><span class="badge <?php echo badge_class($b['status']); ?>"><?php echo esc($b['status']); ?></span></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>
    </div>

    <div class="box" id="activity">
        <h3>Platform Reviews &amp; Moderation</h3>
        <div class="table-wrap">
            <table>
                <tr>
                    <th>Date</th>
                    <th>Tool</th>
                    <th>Renter</th>
                    <th>Rating</th>
                    <th>Comment</th>
                    <th>Action</th>
                </tr>
                <?php if (empty($reviews_list)): ?>
                    <tr><td colspan="6" class="center muted">No reviews posted yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($reviews_list as $rv): ?>
                        <tr>
                            <td><?php echo esc(substr($rv['created_at'], 0, 10)); ?></td>
                            <td><?php echo esc($rv['tool_name']); ?></td>
                            <td><?php echo esc($rv['renter_name']); ?></td>
                            <td><span class="stars">&#9733; <?php echo (int)$rv['rating']; ?></span></td>
                            <td><?php echo esc($rv['comment']); ?></td>
                            <td>
                                <form method="POST" action="admin.php" class="inline-form" onsubmit="return confirm('Delete this review?');">
                                    <input type="hidden" name="action" value="delete_review">
                                    <input type="hidden" name="review_id" value="<?php echo (int)$rv['review_id']; ?>">
                                    <input type="submit" value="Remove" class="danger btn-sm">
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </table>
        </div>
    </div>

</body>
</html>
