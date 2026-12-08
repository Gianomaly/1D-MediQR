-- MediQR WebAuthn / Passkey credential storage
-- Safe migration: creates one new table and does not modify existing records.
-- Import this file in phpMyAdmin after selecting the MediQR database.

CREATE TABLE IF NOT EXISTS webauthn_credentials (
    credential_record_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    staff_id INT UNSIGNED NOT NULL,
    credential_id TEXT NOT NULL,
    credential_id_hash CHAR(64) NOT NULL,
    credential_public_key LONGTEXT NOT NULL,
    user_handle CHAR(64) NOT NULL,
    signature_counter BIGINT UNSIGNED NOT NULL DEFAULT 0,
    transports VARCHAR(500) NULL,
    device_name VARCHAR(150) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_used_at DATETIME NULL,
    disabled_at DATETIME NULL,
    PRIMARY KEY (credential_record_id),
    UNIQUE KEY uq_webauthn_credential_hash (credential_id_hash),
    KEY idx_webauthn_staff_active (staff_id, disabled_at),
    CONSTRAINT fk_webauthn_credentials_staff
        FOREIGN KEY (staff_id) REFERENCES staff_accounts(staff_id)
        ON UPDATE CASCADE
        ON DELETE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- Notes:
-- * credential_id_hash is SHA-256 of the decoded credential ID, stored as lowercase hex.
--   It provides a compact unique index while credential_id retains the full ID.
-- * credential_public_key stores the serialized WebAuthn credential source required
--   by the server-side WebAuthn library. Never store biometric images or templates.
-- * user_handle is a random opaque identifier, not an employee ID or patient identifier.
-- * disabled_at allows a credential to be revoked without deleting its audit history.
-- * WebAuthn challenges will be short-lived in the PHP session, not stored permanently here.
