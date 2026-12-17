<?php
require_once 'db_connect.php';
require_role('owner');

$owner_id = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. Add New Tool Listing (with optional image upload)
    if ($action === 'add_tool') {
        $tool_name    = trim($_POST['toolname'] ?? '');
        $category     = trim($_POST['category'] ?? 'Power & DIY Tools');
        $hourly_price = max(0, (float)($_POST['hourly'] ?? 0));
        $daily_price  = max(0, (float)($_POST['daily'] ?? 0));
        $location     = trim($_POST['location'] ?? '');
        $availability = in_array($_POST['availability'] ?? '', ['Available', 'Unavailable'], true) ? $_POST['availability'] : 'Available';
        $description  = trim($_POST['description'] ?? '');
        $image_path   = null;

        if (!empty($_FILES['toolimg']['name']) && $_FILES['toolimg']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['toolimg']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
                if (!is_dir('uploads')) {
                    mkdir('uploads', 0755, true);
                }
                $new_filename = 'uploads/tool_' . time() . '_' . rand(1000, 9999) . '.' . $ext;
                if (move_uploaded_file($_FILES['toolimg']['tmp_name'], $new_filename)) {
                    $image_path = $new_filename;
                }
            }
        }

        if ($tool_name === '' || $location === '') {
            set_flash('error', 'Tool Name and Pickup Location are required.');
        } else {
            $stmt = $conn->prepare("INSERT INTO tools (owner_id, tool_name, category, description, image_path, hourly_price, daily_price, location, availability, approval_status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Approved')");
            $stmt->bind_param("issssddss", $owner_id, $tool_name, $category, $description, $image_path, $hourly_price, $daily_price, $location, $availability);
            if ($stmt->execute()) {
                set_flash('success', 'New tool "' . $tool_name . '" listed successfully!');
            } else {
                set_flash('error', 'Failed to list tool: ' . $conn->error);
            }
            $stmt->close();
        }
        header('Location: owner.php#mytools');
        exit;
    }

    // 2. Delete Tool
    if ($action === 'delete_tool') {
        $tool_id = (int)($_POST['tool_id'] ?? 0);
        $dStmt = $conn->prepare("DELETE FROM tools WHERE tool_id = ? AND owner_id = ?");
        $dStmt->bind_param("ii", $tool_id, $owner_id);
        $dStmt->execute();
        if ($dStmt->affected_rows > 0) {
            set_flash('success', 'Tool listing deleted.');
        } else {
            set_flash('error', 'Could not delete tool.');
        }
        $dStmt->close();
        header('Location: owner.php#mytools');
        exit;
    }

    // 3. Update Rental Price & Availability
    if ($action === 'update_tool') {
        $tool_id      = (int)($_POST['tool_id'] ?? 0);
        $hourly_price = max(0, (float)($_POST['newhourly'] ?? 0));
        $daily_price  = max(0, (float)($_POST['newdaily'] ?? 0));
        $availability = in_array($_POST['newstatus'] ?? '', ['Available', 'Rented Out', 'Unavailable'], true) ? $_POST['newstatus'] : 'Available';

        $uStmt = $conn->prepare("UPDATE tools SET hourly_price = ?, daily_price = ?, availability = ? WHERE tool_id = ? AND owner_id = ?");
        $uStmt->bind_param("ddsii", $hourly_price, $daily_price, $availability, $tool_id, $owner_id);
        $uStmt->execute();
        set_flash('success', 'Tool pricing and availability updated!');
        $uStmt->close();
        header('Location: owner.php#mytools');
        exit;
    }

    // 4. Accept / Reject / Complete Booking
    if ($action === 'booking_decision') {
        $booking_id = (int)($_POST['booking_id'] ?? 0);
        $decision   = $_POST['decision'] ?? '';

        if (in_array($decision, ['Approved', 'Rejected', 'Completed'], true)) {
            $check = $conn->prepare("
                SELECT b.booking_id, b.tool_id
                FROM bookings b
                JOIN tools t ON b.tool_id = t.tool_id
                WHERE b.booking_id = ? AND t.owner_id = ?
                LIMIT 1
            ");
            $check->bind_param("ii", $booking_id, $owner_id);
            $check->execute();
            $bk = $check->get_result()->fetch_assoc();
            $check->close();

            if ($bk) {
                $uStmt = $conn->prepare("UPDATE bookings SET status = ? WHERE booking_id = ?");
                $uStmt->bind_param("si", $decision, $booking_id);
                $uStmt->execute();
                $uStmt->close();

                if ($decision === 'Completed') {
                    $tFree = $conn->prepare("UPDATE tools SET availability = 'Available' WHERE tool_id = ?");
                    $tFree->bind_param("i", $bk['tool_id']);
                    $tFree->execute();
                    $tFree->close();
                }

                set_flash('success', 'Booking #TS-' . $booking_id . ' marked as ' . $decision . '.');
            }
        }
        header('Location: owner.php#requests');
        exit;
    }
}

// Fetch Owner Metrics
$mTool = $conn->prepare("SELECT COUNT(*) AS cnt FROM tools WHERE owner_id = ?");
$mTool->bind_param("i", $owner_id);
$mTool->execute();
$listed_count = (int)$mTool->get_result()->fetch_assoc()['cnt'];
$mTool->close();

$mBk = $conn->prepare("
    SELECT
        SUM(CASE WHEN b.status = 'Pending' THEN 1 ELSE 0 END) AS pending_cnt,
        SUM(CASE WHEN b.status = 'Ongoing' THEN 1 ELSE 0 END) AS active_cnt
    FROM bookings b
    JOIN tools t ON b.tool_id = t.tool_id
    WHERE t.owner_id = ?
");
$mBk->bind_param("i", $owner_id);
$mBk->execute();
$bk_metrics = $mBk->get_result()->fetch_assoc();
$mBk->close();

$mEarn = $conn->prepare("
    SELECT COALESCE(SUM(p.amount), 0) AS total_earned
    FROM payments p
    JOIN bookings b ON p.booking_id = b.booking_id
    JOIN tools t ON b.tool_id = t.tool_id
    WHERE t.owner_id = ? AND p.payment_status = 'Paid'
");
$mEarn->bind_param("i", $owner_id);
$mEarn->execute();
$total_earned = (float)$mEarn->get_result()->fetch_assoc()['total_earned'];
$mEarn->close();

// Owner's Listed Tools
$tStmt = $conn->prepare("SELECT * FROM tools WHERE owner_id = ? ORDER BY tool_id DESC");
$tStmt->bind_param("i", $owner_id);
$tStmt->execute();
$my_tools = $tStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$tStmt->close();

// Incoming Requests (Pending, Approved, Ongoing)
$reqStmt = $conn->prepare("
    SELECT b.*, t.tool_name, u.full_name AS renter_name, u.phone AS renter_phone
    FROM bookings b
    JOIN tools t ON b.tool_id = t.tool_id
    JOIN users u ON b.renter_id = u.user_id
    WHERE t.owner_id = ? AND b.status IN ('Pending', 'Approved', 'Ongoing')
    ORDER BY FIELD(b.status, 'Pending', 'Ongoing', 'Approved'), b.booking_id DESC
");
$reqStmt->bind_param("i", $owner_id);
$reqStmt->execute();
$incoming_requests = $reqStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$reqStmt->close();

// Reviews on Owner's Tools
$revStmt = $conn->prepare("
    SELECT r.*, t.tool_name, u.full_name AS renter_name
    FROM reviews r
    JOIN tools t ON r.tool_id = t.tool_id
    JOIN users u ON r.renter_id = u.user_id
    WHERE t.owner_id = ?
    ORDER BY r.review_id DESC
");
$revStmt->bind_param("i", $owner_id);
$revStmt->execute();
$owner_reviews = $revStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$revStmt->close();

// Rental History & Earnings
$histStmt = $conn->prepare("
    SELECT b.*, t.tool_name, u.full_name AS renter_name, p.payment_method, p.amount AS paid_amount
    FROM bookings b
    JOIN tools t ON b.tool_id = t.tool_id
    JOIN users u ON b.renter_id = u.user_id
    LEFT JOIN payments p ON p.booking_id = b.booking_id
    WHERE t.owner_id = ? AND b.status IN ('Ongoing', 'Completed')
    ORDER BY b.booking_id DESC
");
$histStmt->bind_param("i", $owner_id);
$histStmt->execute();
$owner_history = $histStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$histStmt->close();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Tool Owner Dashboard - ToolShare</title>
    <link rel="stylesheet" href="style.css">
</head>

<body>

    <header>
        <h2>Tool<span>Share</span> | Tool Owner</h2>
        <nav>
            <a href="#add" class="active">Add Tool</a>
            <a href="#mytools">My Tools</a>
            <a href="#pricing">Pricing</a>
            <a href="#requests">Booking Requests</a>
            <a href="#reviews">Reviews</a>
            <a href="#history">History</a>
            <a href="profile.php">Profile</a>
            <a href="logout.php" class="logout-link">Logout</a>
        </nav>
    </header>

    <div class="page-title">
        <h1>Welcome, <?php echo esc($_SESSION['full_name']); ?></h1>
        <p>List your unused tools, manage rental pricing, and approve bookings</p>
    </div>

    <?php show_flash(); ?>

    <div class="box">
        <h3>Owner Performance Overview</h3>
        <div class="cards">
            <div class="card"><span>Listed Tools</span><b><?php echo $listed_count; ?></b></div>
            <div class="card accent"><span>Pending Requests</span><b><?php echo (int)($bk_metrics['pending_cnt'] ?? 0); ?></b></div>
            <div class="card"><span>Active Rentals</span><b><?php echo (int)($bk_metrics['active_cnt'] ?? 0); ?></b></div>
            <div class="card"><span>Total Earnings</span><b><?php echo number_format($total_earned, 0); ?> BDT</b></div>
        </div>
    </div>

    <div class="box" id="add">
        <h3>Add New Tool Listing</h3>
        <form method="POST" action="owner.php" enctype="multipart/form-data" class="form-grid">
            <input type="hidden" name="action" value="add_tool">
            <div>
                <label for="toolname">Tool Name:</label>
                <input type="text" name="toolname" id="toolname" placeholder="e.g., Sony PS5, Canon DSLR, Power Drill" required>
            </div>
            <div>
                <label for="category">Category:</label>
                <select name="category" id="category">
                    <option value="Gaming & Consoles">Gaming &amp; Consoles</option>
                    <option value="Cameras & Drones">Cameras &amp; Drones</option>
                    <option value="Power & DIY Tools">Power &amp; DIY Tools</option>
                    <option value="Audio & Events">Audio &amp; Events</option>
                    <option value="Projectors & Office">Projectors &amp; Office</option>
                    <option value="Camping & Outdoor">Camping &amp; Outdoor</option>
                </select>
            </div>
            <div>
                <label for="hourly">Hourly Rental Price (BDT):</label>
                <input type="number" name="hourly" id="hourly" min="0" placeholder="e.g., 350" required>
            </div>
            <div>
                <label for="daily">Daily Rental Price (BDT):</label>
                <input type="number" name="daily" id="daily" min="0" placeholder="e.g., 1500" required>
            </div>
            <div>
                <label for="location">Pickup Location:</label>
                <input type="text" name="location" id="location" placeholder="e.g., Dhaka - Dhanmondi" required>
            </div>
            <div>
                <label for="availability">Availability Status:</label>
                <select name="availability" id="availability">
                    <option value="Available">Available</option>
                    <option value="Unavailable">Unavailable</option>
                </select>
            </div>
            <div class="full-width">
                <label for="toolimg">Upload Tool Image (Optional):</label>
                <input type="file" name="toolimg" id="toolimg" accept="image/*">
            </div>
            <div class="full-width">
                <label for="description">Tool Description &amp; Included Accessories:</label>
                <textarea name="description" id="description" rows="3" placeholder="Mention condition, accessories included, and usage guidelines..."></textarea>
            </div>
            <div class="full-width btn-group">
                <input type="submit" value="Publish Tool Listing">
                <input type="reset" value="Clear">
            </div>
        </form>
    </div>

    <div class="box" id="mytools">
        <h3>My Listed Tools</h3>
        <div class="table-wrap">
            <table>
                <tr>
                    <th>Tool Name</th>
                    <th>Category</th>
                    <th>Hourly Rate</th>
                    <th>Daily Rate</th>
                    <th>Location</th>
                    <th>Availability</th>
                    <th>Action</th>
                </tr>
                <?php if (empty($my_tools)): ?>
                    <tr><td colspan="7" class="center muted">You have not listed any tools yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($my_tools as $t): ?>
                        <tr>
                            <td>
                                <?php if (!empty($t['image_path']) && file_exists($t['image_path'])): ?>
                                    <img src="<?php echo esc($t['image_path']); ?>" alt="Tool" class="tool-thumb">
                                <?php endif; ?>
                                <b><?php echo esc($t['tool_name']); ?></b>
                            </td>
                            <td><?php echo esc($t['category']); ?></td>
                            <td class="price-tag"><?php echo number_format((float)$t['hourly_price'], 0); ?> BDT</td>
                            <td class="price-tag"><?php echo number_format((float)$t['daily_price'], 0); ?> BDT</td>
                            <td><?php echo esc($t['location']); ?></td>
                            <td><span class="badge <?php echo badge_class($t['availability']); ?>"><?php echo esc($t['availability']); ?></span></td>
                            <td>
                                <form method="POST" action="owner.php" class="inline-form" onsubmit="return confirm('Delete this tool listing?');">
                                    <input type="hidden" name="action" value="delete_tool">
                                    <input type="hidden" name="tool_id" value="<?php echo (int)$t['tool_id']; ?>">
                                    <input type="submit" value="Delete" class="danger btn-sm">
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </table>
        </div>
    </div>

    <div class="box" id="pricing">
        <h3>Rental Price &amp; Availability Management</h3>
        <?php if (empty($my_tools)): ?>
            <p class="muted">Add a tool first to update its pricing or availability.</p>
        <?php else: ?>
            <form method="POST" action="owner.php" class="form-grid">
                <input type="hidden" name="action" value="update_tool">
                <div>
                    <label for="selecttool">Select Your Tool:</label>
                    <select name="tool_id" id="selecttool" required>
                        <?php foreach ($my_tools as $t): ?>
                            <option value="<?php echo (int)$t['tool_id']; ?>">
                                <?php echo esc($t['tool_name']); ?> (Current: <?php echo number_format((float)$t['daily_price'], 0); ?> BDT/day)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="newstatus">Availability:</label>
                    <select name="newstatus" id="newstatus">
                        <option value="Available">Available</option>
                        <option value="Rented Out">Rented Out</option>
                        <option value="Unavailable">Unavailable</option>
                    </select>
                </div>
                <div>
                    <label for="newhourly">New Hourly Price (BDT):</label>
                    <input type="number" name="newhourly" id="newhourly" min="0" value="350" required>
                </div>
                <div>
                    <label for="newdaily">New Daily Price (BDT):</label>
                    <input type="number" name="newdaily" id="newdaily" min="0" value="1500" required>
                </div>
                <div class="full-width btn-group">
                    <input type="submit" value="Update Price &amp; Status">
                </div>
            </form>
        <?php endif; ?>
    </div>

    <div class="box" id="requests">
        <h3>Incoming &amp; Active Booking Requests</h3>
        <div class="table-wrap">
            <table>
                <tr>
                    <th>ID</th>
                    <th>Renter</th>
                    <th>Phone</th>
                    <th>Tool Requested</th>
                    <th>Rental Dates</th>
                    <th>Total Price</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
                <?php if (empty($incoming_requests)): ?>
                    <tr><td colspan="8" class="center muted">No incoming or active booking requests right now.</td></tr>
                <?php else: ?>
                    <?php foreach ($incoming_requests as $r): ?>
                        <tr>
                            <td>#TS-<?php echo (int)$r['booking_id']; ?></td>
                            <td><?php echo esc($r['renter_name']); ?></td>
                            <td><?php echo esc($r['renter_phone']); ?></td>
                            <td>
                                <b><?php echo esc($r['tool_name']); ?></b>
                                <?php if (!empty($r['pickup_note'])): ?>
                                    <br><span class="muted">Note: <?php echo esc($r['pickup_note']); ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo esc($r['start_date']); ?> to <?php echo esc($r['end_date']); ?> (<?php echo (int)$r['duration']; ?> <?php echo $r['plan_type'] === 'hourly' ? 'hr' : 'day'; ?>)</td>
                            <td class="price-tag"><?php echo number_format((float)$r['total_cost'], 0); ?> BDT</td>
                            <td><span class="badge <?php echo badge_class($r['status']); ?>"><?php echo esc($r['status']); ?></span></td>
                            <td>
                                <?php if ($r['status'] === 'Pending'): ?>
                                    <form method="POST" action="owner.php" class="inline-form">
                                        <input type="hidden" name="action" value="booking_decision">
                                        <input type="hidden" name="booking_id" value="<?php echo (int)$r['booking_id']; ?>">
                                        <input type="hidden" name="decision" value="Approved">
                                        <input type="submit" value="Accept" class="btn-sm">
                                    </form>
                                    <form method="POST" action="owner.php" class="inline-form">
                                        <input type="hidden" name="action" value="booking_decision">
                                        <input type="hidden" name="booking_id" value="<?php echo (int)$r['booking_id']; ?>">
                                        <input type="hidden" name="decision" value="Rejected">
                                        <input type="submit" value="Reject" class="danger btn-sm">
                                    </form>
                                <?php elseif ($r['status'] === 'Ongoing'): ?>
                                    <form method="POST" action="owner.php" class="inline-form">
                                        <input type="hidden" name="action" value="booking_decision">
                                        <input type="hidden" name="booking_id" value="<?php echo (int)$r['booking_id']; ?>">
                                        <input type="hidden" name="decision" value="Completed">
                                        <input type="submit" value="Mark Returned" class="btn-sm">
                                    </form>
                                <?php else: ?>
                                    <span class="muted">Awaiting Payment</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </table>
        </div>
    </div>

    <div class="box" id="reviews">
        <h3>Renter Reviews on My Tools</h3>
        <div class="table-wrap">
            <table>
                <tr>
                    <th>Renter</th>
                    <th>Tool</th>
                    <th>Rating</th>
                    <th>Comment</th>
                    <th>Date</th>
                </tr>
                <?php if (empty($owner_reviews)): ?>
                    <tr><td colspan="5" class="center muted">No reviews yet on your tools.</td></tr>
                <?php else: ?>
                    <?php foreach ($owner_reviews as $rev): ?>
                        <tr>
                            <td><?php echo esc($rev['renter_name']); ?></td>
                            <td><?php echo esc($rev['tool_name']); ?></td>
                            <td><span class="stars"><?php echo str_repeat('&#9733;', (int)$rev['rating']) . str_repeat('&#9734;', 5 - (int)$rev['rating']); ?></span></td>
                            <td><?php echo esc($rev['comment']); ?></td>
                            <td><?php echo esc(substr($rev['created_at'], 0, 10)); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </table>
        </div>
    </div>

    <div class="box" id="history">
        <h3>Rental History &amp; Earnings</h3>
        <div class="table-wrap">
            <table>
                <tr>
                    <th>Tool</th>
                    <th>Renter</th>
                    <th>Rental Period</th>
                    <th>Payment Method</th>
                    <th>Earned</th>
                    <th>Status</th>
                </tr>
                <?php if (empty($owner_history)): ?>
                    <tr><td colspan="6" class="center muted">No rental history yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($owner_history as $h): ?>
                        <tr>
                            <td><?php echo esc($h['tool_name']); ?></td>
                            <td><?php echo esc($h['renter_name']); ?></td>
                            <td><?php echo esc($h['start_date']); ?> to <?php echo esc($h['end_date']); ?></td>
                            <td><?php echo esc($h['payment_method'] ?? 'Unpaid'); ?></td>
                            <td class="price-tag"><?php echo number_format((float)($h['paid_amount'] ?? $h['total_cost']), 0); ?> BDT</td>
                            <td><span class="badge <?php echo badge_class($h['status']); ?>"><?php echo esc($h['status']); ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </table>
        </div>
    </div>

</body>
</html>
