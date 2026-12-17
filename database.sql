-- ToolShare: A Tool-Rental Marketplace for Bangladesh
-- Import this file in phpMyAdmin (http://localhost/phpmyadmin)

CREATE DATABASE IF NOT EXISTS toolshare_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE toolshare_db;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS reviews;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS bookings;
DROP TABLE IF EXISTS tools;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. Users Table
CREATE TABLE users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    phone VARCHAR(20) NOT NULL,
    location VARCHAR(100) NOT NULL,
    role ENUM('renter', 'owner', 'admin') NOT NULL DEFAULT 'renter',
    password VARCHAR(255) NOT NULL,
    status ENUM('Verified', 'Pending', 'Suspended') DEFAULT 'Verified',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 2. Tools Table
CREATE TABLE tools (
    tool_id INT AUTO_INCREMENT PRIMARY KEY,
    owner_id INT NOT NULL,
    tool_name VARCHAR(120) NOT NULL,
    category VARCHAR(60) NOT NULL,
    description TEXT,
    image_path VARCHAR(255) DEFAULT NULL,
    hourly_price DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    daily_price DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    location VARCHAR(100) NOT NULL,
    availability ENUM('Available', 'Rented Out', 'Unavailable') DEFAULT 'Available',
    approval_status ENUM('Approved', 'Pending Review', 'Flagged') DEFAULT 'Approved',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (owner_id) REFERENCES users(user_id) ON DELETE CASCADE
);

-- 3. Bookings Table
CREATE TABLE bookings (
    booking_id INT AUTO_INCREMENT PRIMARY KEY,
    tool_id INT NOT NULL,
    renter_id INT NOT NULL,
    plan_type ENUM('hourly', 'daily') NOT NULL DEFAULT 'daily',
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    duration INT NOT NULL DEFAULT 1,
    total_cost DECIMAL(10, 2) NOT NULL,
    pickup_note VARCHAR(255) DEFAULT NULL,
    status ENUM('Pending', 'Approved', 'Rejected', 'Ongoing', 'Completed', 'Cancelled') DEFAULT 'Pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (tool_id) REFERENCES tools(tool_id) ON DELETE CASCADE,
    FOREIGN KEY (renter_id) REFERENCES users(user_id) ON DELETE CASCADE
);

-- 4. Payments Table
CREATE TABLE payments (
    payment_id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL,
    renter_id INT NOT NULL,
    payment_method ENUM('bKash', 'Nagad', 'Rocket', 'Card') NOT NULL,
    account_number VARCHAR(50) NOT NULL,
    transaction_id VARCHAR(100) NOT NULL UNIQUE,
    amount DECIMAL(10, 2) NOT NULL,
    payment_status ENUM('Paid', 'Pending', 'Failed') DEFAULT 'Paid',
    paid_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (booking_id) REFERENCES bookings(booking_id) ON DELETE CASCADE,
    FOREIGN KEY (renter_id) REFERENCES users(user_id) ON DELETE CASCADE
);

-- 5. Reviews Table
CREATE TABLE reviews (
    review_id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL,
    tool_id INT NOT NULL,
    renter_id INT NOT NULL,
    rating INT NOT NULL,
    comment TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (booking_id) REFERENCES bookings(booking_id) ON DELETE CASCADE,
    FOREIGN KEY (tool_id) REFERENCES tools(tool_id) ON DELETE CASCADE,
    FOREIGN KEY (renter_id) REFERENCES users(user_id) ON DELETE CASCADE
);

-- =========================================================
-- Demo Seed Data (Passwords for demo accounts: admin123 / 123456)
-- =========================================================

INSERT INTO users (user_id, full_name, email, phone, location, role, password, status) VALUES
(1, 'Admin User', 'admin@toolshare.bd', '01700000000', 'Dhaka - Gulshan / Banani', 'admin', 'admin123', 'Verified'),
(2, 'Rafiqul Islam', 'rafiq@toolshare.bd', '01711111111', 'Dhaka - Dhanmondi', 'owner', '123456', 'Verified'),
(3, 'Nusrat Jahan', 'nusrat@toolshare.bd', '01822222222', 'Dhaka - Uttara', 'owner', '123456', 'Verified'),
(4, 'Kamrul Hasan', 'kamrul@toolshare.bd', '01933333333', 'Dhaka - Mirpur', 'owner', '123456', 'Pending'),
(5, 'Tanvir Ahmed', 'tanvir@toolshare.bd', '01712345678', 'Dhaka - Dhanmondi', 'renter', '123456', 'Verified'),
(6, 'Mehedi Hasan', 'mehedi@toolshare.bd', '01855667788', 'Chattogram', 'renter', '123456', 'Verified');

INSERT INTO tools (tool_id, owner_id, tool_name, category, description, hourly_price, daily_price, location, availability, approval_status) VALUES
(1, 2, 'Sony PlayStation 5 (PS5)', 'Gaming & Consoles', 'PS5 Disc Edition with 2 DualSense Controllers & FIFA/FC 25', 350.00, 1500.00, 'Dhaka - Dhanmondi', 'Available', 'Approved'),
(2, 3, 'Canon EOS 90D DSLR', 'Cameras & Drones', '32.5MP DSLR with 18-135mm & 50mm Prime Lens Kit + Camera Bag', 400.00, 1800.00, 'Dhaka - Uttara', 'Available', 'Approved'),
(3, 2, 'DJI Mini 3 Pro Drone', 'Cameras & Drones', '4K HDR Drone with RC Controller and 2 Extra Batteries', 600.00, 2500.00, 'Dhaka - Gulshan / Banani', 'Available', 'Approved'),
(4, 4, 'Bosch GSB 550 Impact Drill', 'Power & DIY Tools', 'Heavy duty hammer drill with 40-piece drill bit toolkit', 150.00, 500.00, 'Dhaka - Mirpur', 'Available', 'Approved'),
(5, 3, 'Epson Full HD Projector', 'Projectors & Office', '3400 Lumens HDMI Projector with 100-inch foldable screen', 300.00, 1200.00, 'Dhaka - Gulshan / Banani', 'Available', 'Approved'),
(6, 2, 'GoPro HERO12 Black Action Cam', 'Cameras & Drones', 'Waterproof 5.3K Action Camera with floating grip & chest mount', 250.00, 1000.00, 'Dhaka - Dhanmondi', 'Available', 'Approved'),
(7, 4, 'JBL PartyBox 310 Speaker', 'Audio & Events', 'Portable Bluetooth party speaker with wireless microphone', 350.00, 1400.00, 'Dhaka - Bashundhara R/A', 'Rented Out', 'Approved'),
(8, 2, 'Quechua 4-Person Camping Tent', 'Camping & Outdoor', 'Waterproof dome tent with sleeping mats for outdoor trips', 100.00, 450.00, 'Chattogram', 'Available', 'Pending Review');

INSERT INTO bookings (booking_id, tool_id, renter_id, plan_type, start_date, end_date, duration, total_cost, pickup_note, status) VALUES
(1, 1, 5, 'daily', '2026-12-16', '2026-12-18', 2, 3000.00, 'Will pick up at 5:00 PM from Dhanmondi 27', 'Approved'),
(2, 2, 5, 'daily', '2026-12-20', '2026-12-21', 1, 1800.00, 'Need for a university event shoot', 'Pending'),
(3, 4, 5, 'daily', '2026-12-10', '2026-12-12', 2, 1000.00, 'Home furniture assembly', 'Ongoing'),
(4, 5, 5, 'daily', '2026-11-18', '2026-11-19', 1, 1200.00, 'Movie night with friends', 'Completed'),
(5, 6, 6, 'hourly', '2026-12-19', '2026-12-19', 5, 1250.00, 'Coxs Bazar day trip vlog', 'Pending'),
(6, 1, 6, 'daily', '2026-11-21', '2026-11-23', 2, 3000.00, 'Weekend gaming tournament', 'Completed');

INSERT INTO payments (payment_id, booking_id, renter_id, payment_method, account_number, transaction_id, amount, payment_status) VALUES
(1, 3, 5, 'bKash', '01712345678', 'BKH9021847', 1000.00, 'Paid'),
(2, 4, 5, 'Nagad', '01712345678', 'NGD5541209', 1200.00, 'Paid'),
(3, 6, 6, 'bKash', '01855667788', 'BKH7732190', 3000.00, 'Paid');

INSERT INTO reviews (review_id, booking_id, tool_id, renter_id, rating, comment) VALUES
(1, 6, 1, 6, 5, 'Clean PS5 console, both controllers worked smoothly. Great weekend experience!'),
(2, 4, 5, 5, 4, 'Projector brightness was great and easy to set up with HDMI.');
