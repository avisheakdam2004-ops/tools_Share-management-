<?php
require_once 'db_connect.php';
require_role('renter');

$renter_id = (int)$_SESSION['user_id'];

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. Submit Booking Request
    if ($action === 'book_tool') {
        $tool_id     = (int)($_POST['tool_id'] ?? 0);
        $plan_type   = ($_POST['plan'] ?? 'daily') === 'hourly' ? 'hourly' : 'daily';
        $start_date  = $_POST['startdate'] ?? '';
        $end_date    = $_POST['enddate'] ?? '';
        $duration    = max(1, (int)($_POST['duration'] ?? 1));
        $pickup_note = trim($_POST['pickup'] ?? '');

        $tStmt = $conn->prepare("SELECT tool_name, hourly_price, daily_price, availability FROM tools WHERE tool_id = ? AND approval_status = 'Approved' LIMIT 1");
        $tStmt->bind_param("i", $tool_id);
        $tStmt->execute();
        $tool = $tStmt->get_result()->fetch_assoc();
        $tStmt->close();

        if (!$tool || $tool['availability'] !== 'Available') {
            set_flash('error', 'Selected tool is not available for booking.');
        } elseif ($start_date === '' || $end_date === '') {
            set_flash('error', 'Please select valid start and end dates.');
        } else {
            $unit_price = $plan_type === 'hourly' ? (float)$tool['hourly_price'] : (float)$tool['daily_price'];
            $total_cost = $unit_price * $duration;

            $bStmt = $conn->prepare("INSERT INTO bookings (tool_id, renter_id, plan_type, start_date, end_date, duration, total_cost, pickup_note, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Pending')");
            $bStmt->bind_param("iisssids", $tool_id, $renter_id, $plan_type, $start_date, $end_date, $duration, $total_cost, $pickup_note);
            if ($bStmt->execute()) {
                set_flash('success', 'Booking request submitted for ' . $tool['tool_name'] . ' (Total: ' . number_format($total_cost, 0) . ' BDT).');
            } else {
                set_flash('error', 'Could not create booking: ' . $conn->error);
            }
            $bStmt->close();
        }
        header('Location: renter.php#bookings');
        exit;
    }

    // 2. Cancel Pending Booking
    if ($action === 'cancel_booking') {
        $booking_id = (int)($_POST['booking_id'] ?? 0);
        $cStmt = $conn->prepare("UPDATE bookings SET status = 'Cancelled' WHERE booking_id = ? AND renter_id = ? AND status = 'Pending'");
        $cStmt->bind_param("ii", $booking_id, $renter_id);
        $cStmt->execute();
        if ($cStmt->affected_rows > 0) {
            set_flash('success', 'Booking #TS-' . $booking_id . ' has been cancelled.');
        } else {
            set_flash('error', 'Unable to cancel this booking.');
        }
        $cStmt->close();
        header('Location: renter.php#bookings');
        exit;
    }

    // 3. Make Online Payment
    if ($action === 'make_payment') {
        $booking_id = (int)($_POST['booking_id'] ?? 0);
        $method     = $_POST['method'] ?? 'bKash';
        $account    = trim($_POST['account'] ?? '');
        $txnid      = trim($_POST['txnid'] ?? '');

        if (!in_array($method, ['bKash', 'Nagad', 'Rocket', 'Card'], true)) {
            $method = 'bKash';
        }

        $bStmt = $conn->prepare("SELECT booking_id, tool_id, total_cost FROM bookings WHERE booking_id = ? AND renter_id = ? AND status = 'Approved' LIMIT 1");
        $bStmt->bind_param("ii", $booking_id, $renter_id);
        $bStmt->execute();
        $booking = $bStmt->get_result()->fetch_assoc();
        $bStmt->close();

        if (!$booking) {
            set_flash('error', 'No approved unpaid booking found with that reference.');
        } elseif ($account === '' || $txnid === '') {
            set_flash('error', 'Please enter wallet/card number and transaction ID.');
        } else {
            $amount = (float)$booking['total_cost'];
            $pStmt = $conn->prepare("INSERT INTO payments (booking_id, renter_id, payment_method, account_number, transaction_id, amount, payment_status) VALUES (?, ?, ?, ?, ?, ?, 'Paid')");
            $pStmt->bind_param("iisssd", $booking_id, $renter_id, $method, $account, $txnid, $amount);

            if ($pStmt->execute()) {
                $u1 = $conn->prepare("UPDATE bookings SET status = 'Ongoing' WHERE booking_id = ?");
                $u1->bind_param("i", $booking_id);
                $u1->execute();
                $u1->close();

                $u2 = $conn->prepare("UPDATE tools SET availability = 'Rented Out' WHERE tool_id = ?");
                $u2->bind_param("i", $booking['tool_id']);
                $u2->execute();
                $u2->close();

                set_flash('success', 'Payment of ' . number_format($amount, 0) . ' BDT via ' . $method . ' confirmed! Booking is now Ongoing.');
            } else {
                set_flash('error', 'Payment failed (Transaction ID may already exist): ' . $conn->error);
            }
            $pStmt->close();
        }
        header('Location: renter.php#history');
        exit;
    }

    // 4. Submit Review & Rating
    if ($action === 'submit_review') {
        $booking_id = (int)($_POST['booking_id'] ?? 0);
        $rating     = max(1, min(5, (int)($_POST['rating'] ?? 5)));
        $comment    = trim($_POST['comment'] ?? '');

        $bStmt = $conn->prepare("SELECT tool_id FROM bookings WHERE booking_id = ? AND renter_id = ? AND status IN ('Ongoing', 'Completed') LIMIT 1");
        $bStmt->bind_param("ii", $booking_id, $renter_id);
        $bStmt->execute();
        $bRow = $bStmt->get_result()->fetch_assoc();
        $bStmt->close();

        if (!$bRow) {
            set_flash('error', 'Please select a valid ongoing or completed rental to review.');
        } elseif ($comment === '') {
            set_flash('error', 'Please write a short review comment.');
        } else {
            $rStmt = $conn->prepare("INSERT INTO reviews (booking_id, tool_id, renter_id, rating, comment) VALUES (?, ?, ?, ?, ?)");
            $rStmt->bind_param("iiiis", $booking_id, $bRow['tool_id'], $renter_id, $rating, $comment);
            if ($rStmt->execute()) {
                set_flash('success', 'Thank you! Your review has been published.');
            } else {
                set_flash('error', 'Could not save review.');
            }
            $rStmt->close();
        }
        header('Location: renter.php#reviews');
        exit;
    }
}

// Fetch Summary Metrics
$sumStmt = $conn->prepare("
    SELECT
        SUM(CASE WHEN status = 'Ongoing' THEN 1 ELSE 0 END) AS active_cnt,
        SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) AS pending_cnt,
        SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) AS completed_cnt
    FROM bookings WHERE renter_id = ?
");
$sumStmt->bind_param("i", $renter_id);
$sumStmt->execute();
$summary = $sumStmt->get_result()->fetch_assoc();
$sumStmt->close();

$spentStmt = $conn->prepare("SELECT COALESCE(SUM(amount), 0) AS total_spent FROM payments WHERE renter_id = ? AND payment_status = 'Paid'");
$spentStmt->bind_param("i", $renter_id);
$spentStmt->execute();
$total_spent = $spentStmt->get_result()->fetch_assoc()['total_spent'];
$spentStmt->close();

// Search & Filter Parameters
$search   = trim($_GET['search'] ?? '');
$category = $_GET['category'] ?? 'all';
$location = $_GET['location'] ?? 'all';
$maxprice = $_GET['maxprice'] ?? '';

$where = ["t.approval_status = 'Approved'"];
$params = [];
$types = '';

if ($search !== '') {
    $where[] = "(t.tool_name LIKE ? OR t.description LIKE ?)";
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $types .= 'ss';
}
if ($category !== '' && $category !== 'all') {
    $where[] = "t.category = ?";
    $params[] = $category;
    $types .= 's';
}
if ($location !== '' && $location !== 'all') {
    $where[] = "t.location LIKE ?";
    $params[] = '%' . $location . '%';
    $types .= 's';
}
if ($maxprice !== '' && is_numeric($maxprice)) {
    $where[] = "t.daily_price <= ?";
    $params[] = (float)$maxprice;
    $types .= 'd';
}

$sqlTools = "
    SELECT t.*, u.full_name AS owner_name,
           ROUND(AVG(r.rating), 1) AS avg_rating,
           COUNT(r.review_id) AS review_cnt
    FROM tools t
    JOIN users u ON t.owner_id = u.user_id
    LEFT JOIN reviews r ON r.tool_id = t.tool_id
    WHERE " . implode(' AND ', $where) . "
    GROUP BY t.tool_id
    ORDER BY t.availability = 'Available' DESC, t.tool_id DESC
";
$tQuery = $conn->prepare($sqlTools);
if ($types !== '') {
    $tQuery->bind_param($types, ...$params);
}
$tQuery->execute();
$tools_list = $tQuery->get_result()->fetch_all(MYSQLI_ASSOC);
$tQuery->close();

// All Available Tools for Booking Dropdown
$availTools = $conn->query("SELECT tool_id, tool_name, hourly_price, daily_price FROM tools WHERE availability = 'Available' AND approval_status = 'Approved' ORDER BY tool_name ASC")->fetch_all(MYSQLI_ASSOC);

// Renter's Booking Requests (Pending, Approved, Rejected, Cancelled)
$bkStmt = $conn->prepare("
    SELECT b.*, t.tool_name, u.full_name AS owner_name
    FROM bookings b
    JOIN tools t ON b.tool_id = t.tool_id
    JOIN users u ON t.owner_id = u.user_id
    WHERE b.renter_id = ?
    ORDER BY b.booking_id DESC
");
$bkStmt->bind_param("i", $renter_id);
$bkStmt->execute();
$my_bookings = $bkStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$bkStmt->close();

// Approved Bookings Waiting for Payment
$payStmt = $conn->prepare("
    SELECT b.booking_id, b.total_cost, b.duration, b.plan_type, t.tool_name
    FROM bookings b
    JOIN tools t ON b.tool_id = t.tool_id
    LEFT JOIN payments p ON p.booking_id = b.booking_id
    WHERE b.renter_id = ? AND b.status = 'Approved' AND p.payment_id IS NULL
    ORDER BY b.booking_id DESC
");
$payStmt->bind_param("i", $renter_id);
$payStmt->execute();
$unpaid_bookings = $payStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$payStmt->close();

// Rentals Eligible for Review & Rental History
$histStmt = $conn->prepare("
    SELECT b.*, t.tool_name, u.full_name AS owner_name, p.payment_method, p.amount AS paid_amount
    FROM bookings b
    JOIN tools t ON b.tool_id = t.tool_id
    JOIN users u ON t.owner_id = u.user_id
    LEFT JOIN payments p ON p.booking_id = b.booking_id
    WHERE b.renter_id = ? AND b.status IN ('Ongoing', 'Completed')
    ORDER BY b.booking_id DESC
");
$histStmt->bind_param("i", $renter_id);
$histStmt->execute();
$rental_history = $histStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$histStmt->close();

$preselect_tool = (int)($_GET['select_tool'] ?? 0);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Renter Dashboard - ToolShare</title>
    <link rel="stylesheet" href="style.css">
</head>

<body>

    <header>
        <h2>Tool<span>Share</span> | Renter</h2>
        <nav>
            <a href="#browse" class="active">Browse Tools</a>
            <a href="#book">Book Tool</a>
            <a href="#bookings">My Bookings</a>
            <a href="#payment">Payments</a>
            <a href="#reviews">Reviews</a>
            <a href="#history">History</a>
            <a href="profile.php">Profile</a>
            <a href="logout.php" class="logout-link">Logout</a>
        </nav>
    </header>

    <div class="page-title">
        <h1>Welcome, <?php echo esc($_SESSION['full_name']); ?></h1>
        <p>Search, book, pay online, and review tools from owners across Bangladesh</p>
    </div>

    <?php show_flash(); ?>

    <div class="box">
        <h3>My Rental Summary</h3>
        <div class="cards">
            <div class="card"><span>Active Rentals</span><b><?php echo (int)($summary['active_cnt'] ?? 0); ?></b></div>
            <div class="card accent"><span>Pending Requests</span><b><?php echo (int)($summary['pending_cnt'] ?? 0); ?></b></div>
            <div class="card"><span>Completed Rentals</span><b><?php echo (int)($summary['completed_cnt'] ?? 0); ?></b></div>
            <div class="card"><span>Total Spent</span><b><?php echo number_format((float)$total_spent, 0); ?> BDT</b></div>
        </div>
    </div>

    <div class="box" id="browse">
        <h3>Search &amp; Filter Tools</h3>
        <form method="GET" action="renter.php#browse" class="form-grid">
            <div>
                <label for="search">Tool Name / Keyword:</label>
                <input type="text" name="search" id="search" placeholder="e.g., PS5, DSLR, Drill, Drone..." value="<?php echo esc($search); ?>">
            </div>
            <div>
                <label for="category">Category:</label>
                <select name="category" id="category">
                    <option value="all">All Categories</option>
                    <?php
                    $cats = ['Gaming & Consoles', 'Cameras & Drones', 'Power & DIY Tools', 'Audio & Events', 'Projectors & Office', 'Camping & Outdoor'];
                    foreach ($cats as $c) {
                        $sel = ($category === $c) ? 'selected' : '';
                        echo "<option value='" . esc($c) . "' {$sel}>" . esc($c) . "</option>";
                    }
                    ?>
                </select>
            </div>
            <div>
                <label for="location">Location:</label>
                <select name="location" id="location">
                    <option value="all">All Locations</option>
                    <?php
                    $locs = ['Dhanmondi', 'Uttara', 'Mirpur', 'Gulshan', 'Banani', 'Bashundhara', 'Chattogram', 'Sylhet', 'Rajshahi'];
                    foreach ($locs as $l) {
                        $sel = ($location === $l) ? 'selected' : '';
                        echo "<option value='" . esc($l) . "' {$sel}>" . esc($l) . "</option>";
                    }
                    ?>
                </select>
            </div>
            <div>
                <label for="maxprice">Max Daily Price (BDT):</label>
                <input type="number" name="maxprice" id="maxprice" min="0" placeholder="e.g., 2000" value="<?php echo esc($maxprice); ?>">
            </div>
            <div class="full-width btn-group">
                <input type="submit" value="Search Tools">
                <a href="renter.php#browse" class="btn-link secondary">Reset Filters</a>
            </div>
        </form>

        <h4>Available Tools (<?php echo count($tools_list); ?> Found)</h4>
        <div class="table-wrap">
            <table>
                <tr>
                    <th>Tool</th>
                    <th>Category</th>
                    <th>Owner</th>
                    <th>Location</th>
                    <th>Hourly / Daily Price</th>
                    <th>Rating</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
                <?php if (empty($tools_list)): ?>
                    <tr><td colspan="8" class="center muted">No tools match your search criteria.</td></tr>
                <?php else: ?>
                    <?php foreach ($tools_list as $t): ?>
                        <tr>
                            <td>
                                <?php if (!empty($t['image_path']) && file_exists($t['image_path'])): ?>
                                    <img src="<?php echo esc($t['image_path']); ?>" alt="Tool" class="tool-thumb">
                                <?php endif; ?>
                                <b><?php echo esc($t['tool_name']); ?></b><br>
                                <span class="muted"><?php echo esc($t['description']); ?></span>
                            </td>
                            <td><span class="badge badge-info"><?php echo esc($t['category']); ?></span></td>
                            <td><?php echo esc($t['owner_name']); ?></td>
                            <td><?php echo esc($t['location']); ?></td>
                            <td class="price-tag">
                                <?php echo number_format((float)$t['hourly_price'], 0); ?> BDT/hr<br>
                                <?php echo number_format((float)$t['daily_price'], 0); ?> BDT/day
                            </td>
                            <td>
                                <?php if ($t['review_cnt'] > 0): ?>
                                    <span class="stars">&#9733; <?php echo esc($t['avg_rating']); ?></span>
                                    <span class="muted">(<?php echo (int)$t['review_cnt']; ?>)</span>
                                <?php else: ?>
                                    <span class="muted">New</span>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge <?php echo badge_class($t['availability']); ?>"><?php echo esc($t['availability']); ?></span></td>
                            <td>
                                <?php if ($t['availability'] === 'Available'): ?>
                                    <a href="renter.php?select_tool=<?php echo (int)$t['tool_id']; ?>#book" class="btn-link btn-sm">Book Now</a>
                                <?php else: ?>
                                    <span class="muted">Unavailable</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </table>
        </div>
    </div>

    <div class="box" id="book">
        <h3>Tool Booking &amp; Reservation</h3>
        <form method="POST" action="renter.php" class="form-grid">
            <input type="hidden" name="action" value="book_tool">
            <div>
                <label for="tool_id">Select Available Tool:</label>
                <select name="tool_id" id="tool_id" required>
                    <?php foreach ($availTools as $at): ?>
                        <option value="<?php echo (int)$at['tool_id']; ?>" <?php echo ($preselect_tool === (int)$at['tool_id']) ? 'selected' : ''; ?>>
                            <?php echo esc($at['tool_name']); ?> (<?php echo number_format((float)$at['hourly_price'], 0); ?>/hr | <?php echo number_format((float)$at['daily_price'], 0); ?> BDT/day)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="plan">Rental Plan:</label>
                <select name="plan" id="plan">
                    <option value="daily">Daily Rate</option>
                    <option value="hourly">Hourly Rate</option>
                </select>
            </div>
            <div>
                <label for="startdate">Start Date:</label>
                <input type="date" name="startdate" id="startdate" value="<?php echo date('Y-m-d'); ?>" required>
            </div>
            <div>
                <label for="enddate">End Date:</label>
                <input type="date" name="enddate" id="enddate" value="<?php echo date('Y-m-d', strtotime('+1 day')); ?>" required>
            </div>
            <div>
                <label for="duration">Duration (Days or Hours):</label>
                <input type="number" name="duration" id="duration" min="1" value="1" required>
            </div>
            <div>
                <label for="pickup">Pickup / Delivery Note:</label>
                <input type="text" name="pickup" id="pickup" placeholder="e.g., Will pick up at 5:00 PM">
            </div>
            <div class="full-width btn-group">
                <input type="submit" value="Submit Booking Request">
                <input type="reset" value="Clear">
            </div>
        </form>
    </div>

    <div class="box" id="bookings">
        <h3>My Booking Requests</h3>
        <div class="table-wrap">
            <table>
                <tr>
                    <th>Booking ID</th>
                    <th>Tool</th>
                    <th>Owner</th>
                    <th>Rental Period</th>
                    <th>Total Cost</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
                <?php if (empty($my_bookings)): ?>
                    <tr><td colspan="7" class="center muted">You have not made any bookings yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($my_bookings as $b): ?>
                        <tr>
                            <td><b>#TS-<?php echo (int)$b['booking_id']; ?></b></td>
                            <td><?php echo esc($b['tool_name']); ?></td>
                            <td><?php echo esc($b['owner_name']); ?></td>
                            <td>
                                <?php echo esc($b['start_date']); ?> to <?php echo esc($b['end_date']); ?>
                                <br><span class="muted">(<?php echo (int)$b['duration'] . ' ' . ($b['plan_type'] === 'hourly' ? 'Hour(s)' : 'Day(s)'); ?>)</span>
                            </td>
                            <td class="price-tag"><?php echo number_format((float)$b['total_cost'], 0); ?> BDT</td>
                            <td><span class="badge <?php echo badge_class($b['status']); ?>"><?php echo esc($b['status']); ?></span></td>
                            <td>
                                <?php if ($b['status'] === 'Approved'): ?>
                                    <a href="#payment" class="btn-link btn-sm">Pay Now</a>
                                <?php elseif ($b['status'] === 'Pending'): ?>
                                    <form method="POST" action="renter.php" class="inline-form">
                                        <input type="hidden" name="action" value="cancel_booking">
                                        <input type="hidden" name="booking_id" value="<?php echo (int)$b['booking_id']; ?>">
                                        <input type="submit" value="Cancel" class="danger btn-sm">
                                    </form>
                                <?php else: ?>
                                    <span class="muted">&mdash;</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </table>
        </div>
    </div>

    <div class="box" id="payment">
        <h3>Online Payment Management</h3>
        <?php if (empty($unpaid_bookings)): ?>
            <div class="payment-summary">
                <p>No approved bookings are pending payment right now. Once a tool owner approves your request, you can pay here.</p>
            </div>
        <?php else: ?>
            <div class="payment-summary">
                <p><b>Approved Bookings Ready for Payment:</b> <?php echo count($unpaid_bookings); ?></p>
                <p>Select your approved booking below and complete payment using bKash, Nagad, Rocket, or Card.</p>
            </div>

            <form method="POST" action="renter.php" class="form-grid">
                <input type="hidden" name="action" value="make_payment">
                <div>
                    <label for="pay_booking">Booking Reference:</label>
                    <select name="booking_id" id="pay_booking" required>
                        <?php foreach ($unpaid_bookings as $ub): ?>
                            <option value="<?php echo (int)$ub['booking_id']; ?>">
                                #TS-<?php echo (int)$ub['booking_id']; ?> - <?php echo esc($ub['tool_name']); ?> (<?php echo number_format((float)$ub['total_cost'], 0); ?> BDT)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="method">Payment Method:</label>
                    <select name="method" id="method">
                        <option value="bKash">bKash</option>
                        <option value="Nagad">Nagad</option>
                        <option value="Rocket">Rocket</option>
                        <option value="Card">Visa / MasterCard</option>
                    </select>
                </div>
                <div>
                    <label for="account">Wallet / Card Number:</label>
                    <input type="text" name="account" id="account" placeholder="017XXXXXXXX or Card Number" required>
                </div>
                <div>
                    <label for="txnid">Transaction ID:</label>
                    <input type="text" name="txnid" id="txnid" placeholder="e.g., BKH8923410" required>
                </div>
                <div class="full-width btn-group">
                    <input type="submit" value="Confirm Online Payment">
                </div>
            </form>
        <?php endif; ?>
    </div>

    <div class="box" id="reviews">
        <h3>User Reviews &amp; Ratings</h3>
        <?php if (empty($rental_history)): ?>
            <p class="muted">You can submit reviews once you have an ongoing or completed rental.</p>
        <?php else: ?>
            <form method="POST" action="renter.php" class="form-grid">
                <input type="hidden" name="action" value="submit_review">
                <div>
                    <label for="rev_booking">Select Rental:</label>
                    <select name="booking_id" id="rev_booking" required>
                        <?php foreach ($rental_history as $rh): ?>
                            <option value="<?php echo (int)$rh['booking_id']; ?>">
                                #TS-<?php echo (int)$rh['booking_id']; ?> - <?php echo esc($rh['tool_name']); ?> (Owner: <?php echo esc($rh['owner_name']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="rating">Rating:</label>
                    <select name="rating" id="rating">
                        <option value="5">5 Stars - Excellent</option>
                        <option value="4">4 Stars - Very Good</option>
                        <option value="3">3 Stars - Average</option>
                        <option value="2">2 Stars - Below Average</option>
                        <option value="1">1 Star - Poor</option>
                    </select>
                </div>
                <div class="full-width">
                    <label for="comment">Your Review:</label>
                    <textarea name="comment" id="comment" rows="3" placeholder="Share your experience about the tool condition and owner behavior..." required></textarea>
                </div>
                <div class="full-width btn-group">
                    <input type="submit" value="Submit Review">
                </div>
            </form>
        <?php endif; ?>
    </div>

    <div class="box" id="history">
        <h3>My Rental History</h3>
        <div class="table-wrap">
            <table>
                <tr>
                    <th>Booking ID</th>
                    <th>Tool Name</th>
                    <th>Owner</th>
                    <th>Dates</th>
                    <th>Amount Paid</th>
                    <th>Payment Method</th>
                    <th>Status</th>
                </tr>
                <?php if (empty($rental_history)): ?>
                    <tr><td colspan="7" class="center muted">No ongoing or completed rentals yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($rental_history as $rh): ?>
                        <tr>
                            <td>#TS-<?php echo (int)$rh['booking_id']; ?></td>
                            <td><?php echo esc($rh['tool_name']); ?></td>
                            <td><?php echo esc($rh['owner_name']); ?></td>
                            <td><?php echo esc($rh['start_date']); ?> to <?php echo esc($rh['end_date']); ?></td>
                            <td class="price-tag"><?php echo number_format((float)($rh['paid_amount'] ?? $rh['total_cost']), 0); ?> BDT</td>
                            <td><?php echo esc($rh['payment_method'] ?? 'Unpaid'); ?></td>
                            <td><span class="badge <?php echo badge_class($rh['status']); ?>"><?php echo esc($rh['status']); ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </table>
        </div>
    </div>

</body>
</html>
