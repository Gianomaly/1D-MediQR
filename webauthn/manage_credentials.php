<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

mediqr_webauthn_require_post();
mediqr_webauthn_require_https();
require_login();
mediqr_webauthn_require_csrf();

$staffId = (int) $_SESSION['staff_id'];
$data = mediqr_webauthn_read_json();
$action = isset($data['action']) && is_string($data['action']) ? $data['action'] : '';

try {
    if ($action === 'list') {
        $query = $pdo->prepare(
            'SELECT credential_record_id, device_name, transports, created_at, last_used_at, disabled_at
             FROM webauthn_credentials
             WHERE staff_id = ?
             ORDER BY created_at DESC'
        );
        $query->execute([$staffId]);
        $credentials = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $credentials[] = [
                'id' => (int) $row['credential_record_id'],
                'name' => $row['device_name'] ?: 'Unnamed passkey',
                'createdAt' => $row['created_at'],
                'lastUsedAt' => $row['last_used_at'],
                'active' => $row['disabled_at'] === null,
            ];
        }
        $statusQuery = $pdo->prepare('SELECT biometric_enabled FROM staff_accounts WHERE staff_id = ?');
        $statusQuery->execute([$staffId]);
        mediqr_webauthn_json([
            'success' => true,
            'enabled' => (bool) $statusQuery->fetchColumn(),
            'credentials' => $credentials,
        ]);
    }

    if ($action === 'toggle') {
        $enabled = !empty($data['enabled']) ? 1 : 0;
        $countQuery = $pdo->prepare(
            'SELECT COUNT(*) FROM webauthn_credentials WHERE staff_id = ? AND disabled_at IS NULL'
        );
        $countQuery->execute([$staffId]);
        $activeCount = (int) $countQuery->fetchColumn();
        if ($enabled === 1 && $activeCount === 0) {
            mediqr_webauthn_json(['success' => false, 'message' => 'Register a passkey before enabling passkey sign-in.'], 400);
        }
        $update = $pdo->prepare(
            'UPDATE staff_accounts SET biometric_enabled = ?, biometric_registered = ? WHERE staff_id = ?'
        );
        $update->execute([$enabled, $activeCount > 0 ? 1 : 0, $staffId]);
        $audit = $pdo->prepare(
            'INSERT INTO activity_logs (staff_id, activity_type, description) VALUES (?, ?, ?)'
        );
        $audit->execute([$staffId, 'Security Settings', $enabled ? 'Enabled passkey sign-in.' : 'Disabled passkey sign-in.']);
        mediqr_webauthn_json([
            'success' => true,
            'enabled' => (bool) $enabled,
            'message' => $enabled ? 'Passkey sign-in is now enabled.' : 'Passkey sign-in has been disabled.',
        ]);
    }

    if ($action === 'remove') {
        $credentialId = filter_var($data['credentialId'] ?? null, FILTER_VALIDATE_INT);
        if (!$credentialId || $credentialId < 1) {
            mediqr_webauthn_json(['success' => false, 'message' => 'Select a valid passkey to remove.'], 400);
        }
        $pdo->beginTransaction();
        $remove = $pdo->prepare(
            'UPDATE webauthn_credentials SET disabled_at = NOW()
             WHERE credential_record_id = ? AND staff_id = ? AND disabled_at IS NULL'
        );
        $remove->execute([$credentialId, $staffId]);
        if ($remove->rowCount() !== 1) {
            $pdo->rollBack();
            mediqr_webauthn_json(['success' => false, 'message' => 'That passkey was not found or is already removed.'], 404);
        }
        $countQuery = $pdo->prepare(
            'SELECT COUNT(*) FROM webauthn_credentials WHERE staff_id = ? AND disabled_at IS NULL'
        );
        $countQuery->execute([$staffId]);
        $activeCount = (int) $countQuery->fetchColumn();
        $update = $pdo->prepare(
            'UPDATE staff_accounts SET biometric_registered = ?, biometric_enabled = IF(?, biometric_enabled, 0) WHERE staff_id = ?'
        );
        $update->execute([$activeCount > 0 ? 1 : 0, $activeCount, $staffId]);
        $audit = $pdo->prepare(
            'INSERT INTO activity_logs (staff_id, activity_type, description) VALUES (?, ?, ?)'
        );
        $audit->execute([$staffId, 'Security Settings', 'Removed a registered passkey.']);
        $pdo->commit();
        mediqr_webauthn_json([
            'success' => true,
            'message' => $activeCount > 0 ? 'Passkey removed.' : 'Passkey removed. Passkey sign-in is now disabled because no active passkeys remain.',
        ]);
    }

    mediqr_webauthn_json(['success' => false, 'message' => 'Unknown passkey management action.'], 400);
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('MediQR WebAuthn management error: ' . $error->getMessage());
    mediqr_webauthn_json(['success' => false, 'message' => 'Unable to update passkey settings. Please try again.'], 500);
}
