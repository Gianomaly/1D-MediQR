-- ============================================================
-- MediQR Database Schema
-- Compatible with MySQL / MariaDB (phpMyAdmin / InfinityFree)
-- Database name: mediqr_database
--
-- IMPORTANT:
-- 1. Create/select your database in InfinityFree phpMyAdmin first.
-- 2. Import this file from the Import tab.
-- 3. This schema is intended for development with fictional data.
-- 4. Passwords must be stored using PHP password_hash().
-- 5. Do not store fingerprint images or Face ID data in this database.
-- ============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- Drop tables in dependency-safe order so this file can be re-imported.
DROP TABLE IF EXISTS password_reset_tokens;
DROP TABLE IF EXISTS activity_logs;
DROP TABLE IF EXISTS access_logs;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS laboratory_results;
DROP TABLE IF EXISTS patient_diagnoses;
DROP TABLE IF EXISTS medical_history;
DROP TABLE IF EXISTS patient_medications;
DROP TABLE IF EXISTS patient_allergies;
DROP TABLE IF EXISTS patient_qr_codes;
DROP TABLE IF EXISTS patients;
DROP TABLE IF EXISTS staff_details;
DROP TABLE IF EXISTS staff_accounts;
DROP TABLE IF EXISTS staff_roles;
DROP TABLE IF EXISTS departments;

SET FOREIGN_KEY_CHECKS = 1;

-- ------------------------------------------------------------
-- 1. DEPARTMENTS
-- ------------------------------------------------------------
CREATE TABLE departments (
    department_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    department_name VARCHAR(150) NOT NULL,
    description TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (department_id),
    UNIQUE KEY uq_departments_name (department_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 2. STAFF ROLES
-- ------------------------------------------------------------
CREATE TABLE staff_roles (
    role_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    role_name VARCHAR(100) NOT NULL,
    description TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (role_id),
    UNIQUE KEY uq_staff_roles_name (role_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 3. STAFF ACCOUNTS
-- Login credentials and account-level settings.
-- role_id links to staff_roles.
-- ------------------------------------------------------------
CREATE TABLE staff_accounts (
    staff_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    employee_id VARCHAR(50) NOT NULL,
    username VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL,
    password VARCHAR(255) NOT NULL COMMENT 'Store PHP password_hash() output only',
    role_id INT UNSIGNED NOT NULL,
    account_status ENUM('Pending','Active','Inactive','Suspended') NOT NULL DEFAULT 'Pending',
    biometric_enabled TINYINT(1) NOT NULL DEFAULT 0,
    biometric_registered TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    last_login DATETIME NULL,
    PRIMARY KEY (staff_id),
    UNIQUE KEY uq_staff_employee_id (employee_id),
    UNIQUE KEY uq_staff_username (username),
    UNIQUE KEY uq_staff_email (email),
    KEY idx_staff_role (role_id),
    KEY idx_staff_status (account_status),
    CONSTRAINT fk_staff_accounts_role
        FOREIGN KEY (role_id) REFERENCES staff_roles(role_id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 4. STAFF DETAILS
-- Optional profile details kept separate from login credentials.
-- ------------------------------------------------------------
CREATE TABLE staff_details (
    detail_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    staff_id INT UNSIGNED NOT NULL,
    first_name VARCHAR(100) NOT NULL,
    middle_name VARCHAR(100) NULL,
    last_name VARCHAR(100) NOT NULL,
    contact_number VARCHAR(25) NULL,
    department_id INT UNSIGNED NULL,
    position VARCHAR(100) NULL,
    profile_picture VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (detail_id),
    UNIQUE KEY uq_staff_details_staff (staff_id),
    KEY idx_staff_details_department (department_id),
    CONSTRAINT fk_staff_details_account
        FOREIGN KEY (staff_id) REFERENCES staff_accounts(staff_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_staff_details_department
        FOREIGN KEY (department_id) REFERENCES departments(department_id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 5. PATIENTS
-- Core patient demographic and hospital registration information.
-- ------------------------------------------------------------
CREATE TABLE patients (
    patient_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    hospital_id VARCHAR(50) NOT NULL,
    first_name VARCHAR(100) NOT NULL,
    middle_name VARCHAR(100) NULL,
    last_name VARCHAR(100) NOT NULL,
    date_of_birth DATE NULL,
    sex ENUM('Male','Female','Other','Unknown') NOT NULL DEFAULT 'Unknown',
    blood_type ENUM('A+','A-','B+','B-','AB+','AB-','O+','O-','Unknown') NOT NULL DEFAULT 'Unknown',
    contact_number VARCHAR(25) NULL,
    address TEXT NULL,
    emergency_contact VARCHAR(150) NULL,
    emergency_number VARCHAR(25) NULL,
    ward VARCHAR(100) NULL,
    patient_status ENUM('Admitted','Discharged','Emergency','Outpatient','Archived') NOT NULL DEFAULT 'Outpatient',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (patient_id),
    UNIQUE KEY uq_patients_hospital_id (hospital_id),
    KEY idx_patients_name (last_name, first_name),
    KEY idx_patients_status (patient_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 6. PATIENT QR CODES
-- Store a random, non-guessable token, not the patient's medical
-- information itself. The QR should resolve through an authorized
-- server-side lookup.
-- ------------------------------------------------------------
CREATE TABLE patient_qr_codes (
    qr_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    patient_id INT UNSIGNED NOT NULL,
    qr_token VARCHAR(255) NOT NULL,
    qr_status ENUM('Active','Inactive','Revoked') NOT NULL DEFAULT 'Active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (qr_id),
    UNIQUE KEY uq_patient_qr_token (qr_token),
    KEY idx_patient_qr_patient (patient_id),
    KEY idx_patient_qr_status (qr_status),
    CONSTRAINT fk_patient_qr_patient
        FOREIGN KEY (patient_id) REFERENCES patients(patient_id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 7. PATIENT ALLERGIES
-- ------------------------------------------------------------
CREATE TABLE patient_allergies (
    allergy_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    patient_id INT UNSIGNED NOT NULL,
    allergy_name VARCHAR(150) NOT NULL,
    reaction TEXT NULL,
    severity ENUM('Mild','Moderate','Severe','Unknown') NOT NULL DEFAULT 'Unknown',
    recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (allergy_id),
    KEY idx_allergies_patient (patient_id),
    CONSTRAINT fk_allergies_patient
        FOREIGN KEY (patient_id) REFERENCES patients(patient_id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 8. PATIENT MEDICATIONS
-- ------------------------------------------------------------
CREATE TABLE patient_medications (
    medication_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    patient_id INT UNSIGNED NOT NULL,
    medication_name VARCHAR(150) NOT NULL,
    dosage VARCHAR(100) NULL,
    frequency VARCHAR(100) NULL,
    prescribed_by INT UNSIGNED NULL,
    start_date DATE NULL,
    end_date DATE NULL,
    medication_status ENUM('Active','Discontinued','Completed') NOT NULL DEFAULT 'Active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (medication_id),
    KEY idx_medications_patient (patient_id),
    KEY idx_medications_prescriber (prescribed_by),
    CONSTRAINT fk_medications_patient
        FOREIGN KEY (patient_id) REFERENCES patients(patient_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_medications_prescriber
        FOREIGN KEY (prescribed_by) REFERENCES staff_accounts(staff_id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 9. MEDICAL HISTORY
-- ------------------------------------------------------------
CREATE TABLE medical_history (
    history_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    patient_id INT UNSIGNED NOT NULL,
    condition_name VARCHAR(200) NOT NULL,
    description TEXT NULL,
    diagnosis_date DATE NULL,
    recorded_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (history_id),
    KEY idx_medical_history_patient (patient_id),
    KEY idx_medical_history_staff (recorded_by),
    CONSTRAINT fk_medical_history_patient
        FOREIGN KEY (patient_id) REFERENCES patients(patient_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_medical_history_staff
        FOREIGN KEY (recorded_by) REFERENCES staff_accounts(staff_id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 10. PATIENT DIAGNOSES
-- ------------------------------------------------------------
CREATE TABLE patient_diagnoses (
    diagnosis_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    patient_id INT UNSIGNED NOT NULL,
    diagnosis VARCHAR(255) NOT NULL,
    prognosis TEXT NULL,
    diagnosed_by INT UNSIGNED NULL,
    diagnosis_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status ENUM('Active','Resolved','Monitoring') NOT NULL DEFAULT 'Active',
    PRIMARY KEY (diagnosis_id),
    KEY idx_diagnoses_patient (patient_id),
    KEY idx_diagnoses_staff (diagnosed_by),
    KEY idx_diagnoses_status (status),
    CONSTRAINT fk_diagnoses_patient
        FOREIGN KEY (patient_id) REFERENCES patients(patient_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_diagnoses_staff
        FOREIGN KEY (diagnosed_by) REFERENCES staff_accounts(staff_id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 11. LABORATORY RESULTS
-- ------------------------------------------------------------
CREATE TABLE laboratory_results (
    result_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    patient_id INT UNSIGNED NOT NULL,
    test_name VARCHAR(150) NOT NULL,
    result TEXT NULL,
    reference_range VARCHAR(100) NULL,
    remarks TEXT NULL,
    performed_by INT UNSIGNED NULL,
    test_date DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (result_id),
    KEY idx_lab_patient (patient_id),
    KEY idx_lab_staff (performed_by),
    KEY idx_lab_test_date (test_date),
    CONSTRAINT fk_lab_patient
        FOREIGN KEY (patient_id) REFERENCES patients(patient_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_lab_staff
        FOREIGN KEY (performed_by) REFERENCES staff_accounts(staff_id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 12. NOTIFICATIONS
-- A notification can be staff-specific or system-wide if staff_id
-- is NULL. patient_id is optional.
-- ------------------------------------------------------------
CREATE TABLE notifications (
    notification_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    staff_id INT UNSIGNED NULL,
    patient_id INT UNSIGNED NULL,
    title VARCHAR(200) NOT NULL,
    message TEXT NOT NULL,
    category ENUM('System','Patient','Account','Other') NOT NULL DEFAULT 'System',
    severity ENUM('Low','Medium','High','Critical') NOT NULL DEFAULT 'Low',
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (notification_id),
    KEY idx_notifications_staff_read (staff_id, is_read),
    KEY idx_notifications_patient (patient_id),
    KEY idx_notifications_created (created_at),
    CONSTRAINT fk_notifications_staff
        FOREIGN KEY (staff_id) REFERENCES staff_accounts(staff_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_notifications_patient
        FOREIGN KEY (patient_id) REFERENCES patients(patient_id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 13. ACCESS LOGS
-- Records patient-record access attempts. Avoid putting medical
-- details or credentials in this table.
-- ------------------------------------------------------------
CREATE TABLE access_logs (
    log_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    staff_id INT UNSIGNED NULL,
    patient_id INT UNSIGNED NULL,
    action VARCHAR(100) NOT NULL,
    access_status ENUM('Success','Denied','Failed') NOT NULL,
    access_time DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ip_address VARCHAR(45) NULL,
    PRIMARY KEY (log_id),
    KEY idx_access_staff_time (staff_id, access_time),
    KEY idx_access_patient_time (patient_id, access_time),
    KEY idx_access_status (access_status),
    CONSTRAINT fk_access_logs_staff
        FOREIGN KEY (staff_id) REFERENCES staff_accounts(staff_id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_access_logs_patient
        FOREIGN KEY (patient_id) REFERENCES patients(patient_id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 14. ACTIVITY LOGS
-- Records administrative and other important system actions.
-- ------------------------------------------------------------
CREATE TABLE activity_logs (
    activity_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    staff_id INT UNSIGNED NULL,
    activity_type VARCHAR(100) NOT NULL,
    description TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (activity_id),
    KEY idx_activity_staff_time (staff_id, created_at),
    KEY idx_activity_type (activity_type),
    CONSTRAINT fk_activity_logs_staff
        FOREIGN KEY (staff_id) REFERENCES staff_accounts(staff_id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 15. PASSWORD RESET TOKENS
-- Store only a hash of the reset token. Expire tokens and mark them
-- used after a successful password reset.
-- ------------------------------------------------------------
CREATE TABLE password_reset_tokens (
    reset_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    staff_id INT UNSIGNED NOT NULL,
    token_hash VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL,
    is_used TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (reset_id),
    UNIQUE KEY uq_password_reset_token_hash (token_hash),
    KEY idx_password_reset_staff (staff_id),
    KEY idx_password_reset_expiry (expires_at),
    CONSTRAINT fk_password_reset_staff
        FOREIGN KEY (staff_id) REFERENCES staff_accounts(staff_id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- INITIAL REFERENCE DATA
-- These are starter roles and departments. You may edit them later.
-- ------------------------------------------------------------
INSERT INTO staff_roles (role_name, description) VALUES
('Administrator', 'Manages staff accounts and system administration.'),
('Doctor', 'Authorized to review patient records and manage diagnoses.'),
('Nurse', 'Authorized to review patient records and manage nursing-related information.'),
('Medical Technologist', 'Authorized to manage laboratory-related records.'),
('Midwife', 'Provides maternal, newborn, and reproductive healthcare.'),
('Dentist', 'Provides dental and oral healthcare.'),
('Radiologic Technologist', 'Performs diagnostic medical imaging procedures.'),
('Pharmacist', 'Manages medication dispensing and pharmaceutical care.'),
('Physical Therapist', 'Provides rehabilitation and physical therapy services.'),
('Respiratory Therapist', 'Provides respiratory care and related clinical services.'),
('Nursing Assistant', 'Assists nursing staff with delegated patient-care duties.'),
('Medical Records Officer', 'Manages authorized medical records and health information.');

INSERT INTO departments (department_name, description) VALUES
('Administration', 'Hospital administration department.'),
('Emergency Department', 'Emergency and urgent patient care.'),
('Internal Medicine', 'Internal medicine services.'),
('Nursing', 'Nursing services.'),
('Laboratory Department', 'Laboratory testing and services.'),
('Radiology', 'Medical imaging services.');

-- End of MediQR schema.
