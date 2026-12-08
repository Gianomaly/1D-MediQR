-- MediQR healthcare role additions
-- Run this once in phpMyAdmin using the existing MediQR database.
-- INSERT IGNORE prevents duplicate role names if this is run again.

INSERT IGNORE INTO staff_roles (role_name, description) VALUES
('Midwife', 'Provides maternal, newborn, and reproductive healthcare.'),
('Dentist', 'Provides dental and oral healthcare.'),
('Radiologic Technologist', 'Performs diagnostic medical imaging procedures.'),
('Pharmacist', 'Manages medication dispensing and pharmaceutical care.'),
('Physical Therapist', 'Provides rehabilitation and physical therapy services.'),
('Respiratory Therapist', 'Provides respiratory care and related clinical services.'),
('Nursing Assistant', 'Assists nursing staff with delegated patient-care duties.'),
('Medical Records Officer', 'Manages authorized medical records and health information.');
