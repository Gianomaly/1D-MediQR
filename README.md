# MediQR

MediQR is an academic PHP/MySQL patient-information system prototype for healthcare staff. It supports administrative patient management and QR-based patient lookup.

**Live demo:** https://mediqr.great-site.net  
**Source:** https://github.com/Gianomaly/1D-MediQR

> The repository contains PHP-backed pages alongside HTML/CSS/JavaScript interface assets. Use the PHP pages for database-backed demonstrations. Feature presence in source code does not, by itself, mean every workflow has passed final acceptance testing.

## Implemented source areas

- MySQL/MariaDB schema with 15 relational tables, primary keys, foreign keys, indexes, and initial staff-role/department lookup records.
- Shared PDO database connection in db.php; private settings are loaded from root config.php.
- Staff registration, password login, logout, session handling, role checks, and account-status checks.
- Administrator dashboard and patient listing, creation, updating, profile viewing, and archiving.
- Patient QR token lookup with authorization and audit/security-notification handling.
- Patient clinical information views for allergies, medications, medical history, diagnoses, and laboratory results.
- Staff profile and management workflows.
- Notifications, activity logs, and patient-access logs.
- Password-reset workflow configured for transactional email.
- WebAuthn/passkey registration and authentication endpoints.

## Project structure

| Path | Purpose |
|---|---|
| admin/ | Administrator dashboard, patient/staff management, notifications, activity logs |
| dashboard/ | Staff dashboard |
| patients/ | Patient directory |
| patient_profile/ | Patient profile and clinical information |
| qr_scanner/ | QR scanner and authorized patient lookup |
| alerts/ | Alerts and notifications |
| staff_profile/ | Staff profile and passkey-related settings |
| sign-up/, password-reset/, biometrics_login/ | Account and alternate-login interfaces |
| webauthn/ | WebAuthn/passkey backend |
| database/ | SQL migrations |
| mediqr_database.sql | Main database schema and initial lookup data |
| db.php, auth.php, login.php, register.php, logout.php | Shared database/authentication backend |
| config.example.php | Safe configuration template |
| docs/ | Documentation and user-guide draft |

## Requirements

- PHP with PDO MySQL and extensions required by the Composer dependencies.
- MySQL or MariaDB with InnoDB and utf8mb4 support.
- Composer dependencies installed for WebAuthn features (vendor/autoload.php).
- HTTPS for hosted use and browser passkey functionality.

Check the host's PHP version and enabled extensions before deployment.

## Local setup (XAMPP)

1. Start Apache and MySQL in XAMPP.
2. Copy the project folder into htdocs/.
3. Create a database in phpMyAdmin and import mediqr_database.sql.
4. Copy config.example.php to config.php in the project root.
5. Enter the local database host, database name, username, and password in config.php.
6. Install Composer dependencies if testing passkeys; confirm vendor/autoload.php exists.
7. Open the project through Apache, not file://.
8. Test login, patient management, patient profiles, QR lookup, notifications, and required account workflows.

**Warning:** mediqr_database.sql drops and recreates its listed tables. Back up any existing database before importing it.

## InfinityFree deployment

1. Create a MySQL database in the hosting control panel.
2. Import the approved SQL backup using hosting phpMyAdmin.
3. Upload the project files to htdocs/.
4. Create root config.php on the server using config.example.php as a template. Enter hosting credentials and required email/setup settings there only.
5. Confirm vendor/ dependencies are present if passkeys are enabled.
6. Enable SSL and verify HTTPS.
7. Test all required workflows with fictional demo records.
8. Remove one-time setup scripts such as setup_admin.php after administrator provisioning.

Hosting providers may restrict PHP versions, extensions, email, storage, and execution time. Verify compatibility before relying on a feature.

## Security and privacy

- Never commit config.php, database passwords, email API keys, or setup secrets.
- Passwords should be stored using password_hash() and checked using password_verify().
- QR codes should contain opaque lookup tokens, not medical information.
- Use fictional data for demonstrations. Do not store real patient health information in a public repository or unsecured demo.
- Use HTTPS and enforce role-based access.
- Remove one-time setup scripts after use.

MediQR is an academic prototype, not a production clinical record system. Real-world use requires formal security, privacy, legal, clinical, and operational review.

## Database notes

The main SQL file defines 15 tables and includes initial records for staff roles and departments. It does not include a complete set of ready-to-use patient/staff demo accounts. Create fictional demo records through the application's intended workflows.

Review migrations in database/ against the current schema before applying them. Do not blindly re-run migrations.

## Documentation

See docs/System_User_Guide.md for the user-guide draft and the checklist of screenshots to capture before exporting the final PDF.
