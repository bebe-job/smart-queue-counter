-- Create Database
CREATE DATABASE IF NOT EXISTS smart_queue_db;
USE smart_queue_db;

-- 1. Table for Queue Ticket Transactions
CREATE TABLE IF NOT EXISTS queues (
    id INT AUTO_INCREMENT PRIMARY KEY,
    queue_number INT NOT NULL,
    status ENUM('Waiting', 'Serving', 'Completed', 'Cancelled') DEFAULT 'Waiting',
    counter_number INT DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    served_at TIMESTAMP NULL,
    completed_at TIMESTAMP NULL
);

-- 2. Table for ESP32 Sensor Diagnostics (IR Sensor & Push Button Logs)
CREATE TABLE IF NOT EXISTS sensor_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sensor_type VARCHAR(20) NOT NULL,
    status_value VARCHAR(20) NOT NULL,
    recorded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 3. Table for Service Counter Status
CREATE TABLE IF NOT EXISTS counter_status (
    counter_id INT PRIMARY KEY,
    current_queue_number INT DEFAULT 0,
    call_event_id INT UNSIGNED NOT NULL DEFAULT 0,
    is_active BOOLEAN DEFAULT TRUE,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Insert Initial Default Record for Counter 1
INSERT INTO counter_status (counter_id, current_queue_number, is_active) 
VALUES (1, 0, TRUE), (2, 0, TRUE)
ON DUPLICATE KEY UPDATE counter_id=VALUES(counter_id);

-- Run once on existing installations; also included in schema.sql for new ones.
USE smart_queue_db;

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(254) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    email_verified_at DATETIME NULL,
    otp_hash VARCHAR(255) NULL,
    otp_expires_at DATETIME NULL,
    otp_sent_at DATETIME NULL,
    otp_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS auth_rate_limits (
    bucket_key CHAR(64) PRIMARY KEY,
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    resets_at BIGINT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
