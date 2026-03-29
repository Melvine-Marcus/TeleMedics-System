-- TeleMedics Database Initialization with Sample Data
-- Complete setup for development/testing

-- Drop existing tables (optional - for fresh install)
-- DROP TABLE IF EXISTS consultation_messages;
-- DROP TABLE IF EXISTS prescriptions;
-- DROP TABLE IF EXISTS medical_records;
-- DROP TABLE IF EXISTS available_slots;
-- DROP TABLE IF EXISTS appointments;
-- DROP TABLE IF EXISTS system_logs;
-- DROP TABLE IF EXISTS users;

-- Create users table
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `first_name` VARCHAR(50) NOT NULL,
    `last_name` VARCHAR(50) NOT NULL,
    `email` VARCHAR(100) UNIQUE NOT NULL,
    `password` VARCHAR(255) NOT NULL,
    `phone` VARCHAR(20),
    `address` TEXT,
    `date_of_birth` DATE,
    `role` ENUM('patient', 'doctor', 'admin') DEFAULT 'patient',
    `is_active` BOOLEAN DEFAULT TRUE,
    `last_login` TIMESTAMP NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `email_idx` (`email`),
    INDEX `role_idx` (`role`),
    INDEX `active_idx` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create appointments table
CREATE TABLE IF NOT EXISTS `appointments` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `patient_id` INT NOT NULL,
    `doctor_id` INT NOT NULL,
    `appointment_date` DATETIME NOT NULL,
    `reason` TEXT,
    `status` ENUM('pending', 'confirmed', 'completed', 'cancelled', 'no-show') DEFAULT 'pending',
    `notes` TEXT,
    `consultation_type` ENUM('video', 'text', 'phone', 'in-person') DEFAULT 'video',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`patient_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`doctor_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    INDEX `patient_idx` (`patient_id`),
    INDEX `doctor_idx` (`doctor_id`),
    INDEX `date_idx` (`appointment_date`),
    INDEX `status_idx` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create medical_records table
CREATE TABLE IF NOT EXISTS `medical_records` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `patient_id` INT NOT NULL,
    `record_date` DATE NOT NULL,
    `diagnosis` VARCHAR(255),
    `treatment` TEXT,
    `description` LONGTEXT NOT NULL,
    `created_by` INT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`patient_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    INDEX `patient_idx` (`patient_id`),
    INDEX `date_idx` (`record_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create prescriptions table
CREATE TABLE IF NOT EXISTS `prescriptions` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `patient_id` INT NOT NULL,
    `doctor_id` INT NOT NULL,
    `file_name` VARCHAR(255) NOT NULL,
    `original_name` VARCHAR(255),
    `medication_name` VARCHAR(255),
    `dosage` VARCHAR(100),
    `duration` VARCHAR(100),
    `notes` TEXT,
    `uploaded_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`patient_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`doctor_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    INDEX `patient_idx` (`patient_id`),
    INDEX `doctor_idx` (`doctor_id`),
    INDEX `date_idx` (`uploaded_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create consultation_messages table for text consultations
CREATE TABLE IF NOT EXISTS `consultation_messages` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `appointment_id` INT NOT NULL,
    `sender_id` INT NOT NULL,
    `message` LONGTEXT NOT NULL,
    `is_read` BOOLEAN DEFAULT FALSE,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`appointment_id`) REFERENCES `appointments`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`sender_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    INDEX `appointment_idx` (`appointment_id`),
    INDEX `sender_idx` (`sender_id`),
    INDEX `read_idx` (`is_read`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create system_logs table for audit trail
CREATE TABLE IF NOT EXISTS `system_logs` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT,
    `action` VARCHAR(255) NOT NULL,
    `details` TEXT,
    `ip_address` VARCHAR(45),
    `user_agent` VARCHAR(500),
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    INDEX `user_idx` (`user_id`),
    INDEX `action_idx` (`action`),
    INDEX `date_idx` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create available_slots table (doctor availability)
CREATE TABLE IF NOT EXISTS `available_slots` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `doctor_id` INT NOT NULL,
    `slot_date` DATE NOT NULL,
    `time_slot` TIME NOT NULL,
    `is_available` BOOLEAN DEFAULT TRUE,
    `booked_by_patient` INT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`doctor_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`booked_by_patient`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    UNIQUE KEY `unique_slot` (`doctor_id`, `slot_date`, `time_slot`),
    INDEX `doctor_idx` (`doctor_id`),
    INDEX `date_idx` (`slot_date`),
    INDEX `available_idx` (`is_available`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create email_queue table for sending emails
CREATE TABLE IF NOT EXISTS `email_queue` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `recipient_email` VARCHAR(100) NOT NULL,
    `recipient_id` INT,
    `subject` VARCHAR(255) NOT NULL,
    `body` LONGTEXT NOT NULL,
    `type` ENUM('appointment_reminder', 'appointment_confirmation', 'prescription_ready', 'appointment_notification', 'custom') DEFAULT 'custom',
    `status` ENUM('pending', 'sent', 'failed') DEFAULT 'pending',
    `attempts` INT DEFAULT 0,
    `last_attempt` TIMESTAMP NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`recipient_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    INDEX `status_idx` (`status`),
    INDEX `type_idx` (`type`),
    INDEX `date_idx` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create login_attempts table for rate limiting
CREATE TABLE IF NOT EXISTS `login_attempts` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `email` VARCHAR(100) NOT NULL,
    `ip_address` VARCHAR(45) NOT NULL,
    `attempted_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `success` BOOLEAN DEFAULT FALSE,
    INDEX `email_idx` (`email`),
    INDEX `ip_idx` (`ip_address`),
    INDEX `time_idx` (`attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insert sample admin user (password: admin123456)
INSERT INTO `users` (`first_name`, `last_name`, `email`, `password`, `phone`, `role`)
VALUES ('Admin', 'User', 'admin@telemedics.com', '$2y$10$h2GTCX3w7PBg7FZYL4K0Ue4jEA7l0aVNfN.kS9.oqK9g.F0eOBCCK', '+1234567890', 'admin');

-- Insert sample doctor users
INSERT INTO `users` (`first_name`, `last_name`, `email`, `password`, `phone`, `date_of_birth`, `role`)
VALUES 
('Dr. Sarah', 'Johnson', 'sarah.johnson@telemedics.com', '$2y$10$h2GTCX3w7PBg7FZYL4K0Ue4jEA7l0aVNfN.kS9.oqK9g.F0eOBCCK', '+1111111111', '1985-05-15', 'doctor'),
('Dr. Michael', 'Chen', 'michael.chen@telemedics.com', '$2y$10$h2GTCX3w7PBg7FZYL4K0Ue4jEA7l0aVNfN.kS9.oqK9g.F0eOBCCK', '+1111111112', '1982-03-22', 'doctor'),
('Dr. Emily', 'Davis', 'emily.davis@telemedics.com', '$2y$10$h2GTCX3w7PBg7FZYL4K0Ue4jEA7l0aVNfN.kS9.oqK9g.F0eOBCCK', '+1111111113', '1988-07-10', 'doctor'),
('Dr. Robert', 'Martinez', 'robert.martinez@telemedics.com', '$2y$10$h2GTCX3w7PBg7FZYL4K0Ue4jEA7l0aVNfN.kS9.oqK9g.F0eOBCCK', '+1111111114', '1980-11-30', 'doctor');

-- Insert sample patient users
INSERT INTO `users` (`first_name`, `last_name`, `email`, `password`, `phone`, `date_of_birth`, `role`)
VALUES
('John', 'Smith', 'john.smith@example.com', '$2y$10$h2GTCX3w7PBg7FZYL4K0Ue4jEA7l0aVNfN.kS9.oqK9g.F0eOBCCK', '+2111111111', '1990-01-15', 'patient'),
('Mary', 'Wilson', 'mary.wilson@example.com', '$2y$10$h2GTCX3w7PBg7FZYL4K0Ue4jEA7l0aVNfN.kS9.oqK9g.F0eOBCCK', '+2111111112', '1985-06-20', 'patient'),
('James', 'Brown', 'james.brown@example.com', '$2y$10$h2GTCX3w7PBg7FZYL4K0Ue4jEA7l0aVNfN.kS9.oqK9g.F0eOBCCK', '+2111111113', '1992-09-10', 'patient'),
('Lisa', 'Anderson', 'lisa.anderson@example.com', '$2y$10$h2GTCX3w7PBg7FZYL4K0Ue4jEA7l0aVNfN.kS9.oqK9g.F0eOBCCK', '+2111111114', '1988-12-25', 'patient'),
('David', 'Taylor', 'david.taylor@example.com', '$2y$10$h2GTCX3w7PBg7FZYL4K0Ue4jEA7l0aVNfN.kS9.oqK9g.F0eOBCCK', '+2111111115', '1995-03-08', 'patient');

-- Insert sample appointments (next 30 days)
INSERT INTO `appointments` (`patient_id`, `doctor_id`, `appointment_date`, `reason`, `status`, `consultation_type`)
VALUES
(5, 2, DATE_ADD(NOW(), INTERVAL 2 DAY), 'General Checkup', 'confirmed', 'video'),
(6, 3, DATE_ADD(NOW(), INTERVAL 3 DAY), 'Chest Pain Consultation', 'pending', 'video'),
(7, 2, DATE_ADD(NOW(), INTERVAL 5 DAY), 'Diabetes Management', 'confirmed', 'video'),
(8, 4, DATE_ADD(NOW(), INTERVAL 7 DAY), 'Skin Allergy Review', 'pending', 'video'),
(9, 5, DATE_ADD(NOW(), INTERVAL 10 DAY), 'Follow-up Appointment', 'confirmed', 'text'),
(5, 4, DATE_ADD(NOW(), INTERVAL 12 DAY), 'Mental Health Session', 'pending', 'video'),
(6, 2, DATE_ADD(NOW(), INTERVAL 15 DAY), 'Medication Adjustment', 'confirmed', 'video'),
(7, 3, DATE_ADD(NOW(), INTERVAL 20 DAY), 'Lab Result Review', 'pending', 'video');

-- Insert sample medical records
INSERT INTO `medical_records` (`patient_id`, `record_date`, `diagnosis`, `treatment`, `description`, `created_by`)
VALUES
(5, DATE_SUB(CURDATE(), INTERVAL 30 DAY), 'Hypertension', 'Medication: Lisinopril 10mg daily', 'Patient presents with elevated blood pressure. Started on ACE inhibitor. Follow-up in 3 weeks.', 2),
(6, DATE_SUB(CURDATE(), INTERVAL 20 DAY), 'Type 2 Diabetes', 'Medication: Metformin 500mg twice daily, Dietary modifications', 'Patient diagnosed with Type 2 Diabetes. HbA1c: 8.2%. Counseled on diet and exercise.', 3),
(7, DATE_SUB(CURDATE(), INTERVAL 15 DAY), 'Seasonal Allergies', 'Antihistamine: Cetirizine 10mg daily as needed', 'Patient reports typical allergy symptoms during spring. Prescribed antihistamine.', 2),
(8, DATE_SUB(CURDATE(), INTERVAL 10 DAY), 'Anxiety Disorder', 'Therapy sessions + Medication: Sertraline 50mg daily', 'Patient experiencing anxiety symptoms. Referred to therapy. Started on SSRI medication.', 4);

-- Insert sample system logs
INSERT INTO `system_logs` (`user_id`, `action`, `details`, `ip_address`)
VALUES
(1, 'Login', 'Admin user logged in', '192.168.1.100'),
(2, 'User Created', 'New patient registered: john.smith@example.com', '192.168.1.101'),
(5, 'Appointment Booked', 'Patient booked appointment with Dr. Sarah Johnson', '192.168.1.102'),
(3, 'Report Generated', 'Admin viewed system statistics', '192.168.1.103'),
(4, 'Password Changed', 'User changed password', '192.168.1.104');

-- Insert sample doctor availability (next 7 days)
INSERT INTO `available_slots` (`doctor_id`, `slot_date`, `time_slot`, `is_available`)
VALUES
(2, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '09:00:00', TRUE),
(2, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '10:00:00', TRUE),
(2, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '11:00:00', FALSE),
(2, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '14:00:00', TRUE),
(2, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '15:00:00', TRUE),
(3, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '09:00:00', TRUE),
(3, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '10:00:00', TRUE),
(3, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '14:00:00', TRUE),
(4, DATE_ADD(CURDATE(), INTERVAL 3 DAY), '09:00:00', TRUE),
(4, DATE_ADD(CURDATE(), INTERVAL 3 DAY), '11:00:00', FALSE),
(5, DATE_ADD(CURDATE(), INTERVAL 4 DAY), '10:00:00', TRUE);

-- Test Data Summary:
-- Admin: admin@telemedics.com / admin123456
-- Doctor: sarah.johnson@telemedics.com / admin123456
-- Doctor: michael.chen@telemedics.com / admin123456
-- Doctor: emily.davis@telemedics.com / admin123456
-- Doctor: robert.martinez@telemedics.com / admin123456
-- Patient: john.smith@example.com / admin123456
-- Patient: mary.wilson@example.com / admin123456
-- Patient: james.brown@example.com / admin123456
-- Patient: lisa.anderson@example.com / admin123456
-- Patient: david.taylor@example.com / admin123456

-- IMPORTANT: All test accounts use password hash for 'admin123456'
-- Change these passwords immediately after testing in production!
