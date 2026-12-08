<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

mediqr_webauthn_require_post();
mediqr_webauthn_require_https();

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (!is_string($origin) || !hash_equals(MEDIQR_WEBAUTHN_ORIGIN, $origin)) {
    mediqr_webauthn_json(['success' => false, 'message' => 'Invalid request origin. Refresh the login page and try again.'], 403);
}

$pending = $_SESSION['webauthn_authentication'] ?? null;
if (!is_array($pending)
    || (int) ($pending['expires_at'] ?? 0) < time()
    || empty($pending['staff_id'])
    || empty($pending['options_json'])) {
    unset($_SESSION['webauthn_authentication']);
    mediqr_webauthn_json(['success' => false, 'message' => 'Your passkey sign-in request expired. Start again.'], 400);
}

// Consume the challenge before processing the assertion so it cannot be replayed.
unset($_SESSION['webauthn_authentication']);

$data = mediqr_webauthn_read_json();
if (!isset($data['credential']) || !is_array($data['credential'])) {
    mediqr_webauthn_json(['success' => false, 'message' => 'The passkey response is missing.'], 400);
}

$staffId = (int) $pending['staff_id'];

try {
    $serializer = (new Webauthn\Denormalizer\WebauthnSerializerFactory(
        new Webauthn\AttestationStatement\AttestationStatementSupportManager()
    ))->create();

    $credentialJson = json_encode($data['credential'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    $publicKeyCredential = $serializer->deserialize(
        $credentialJson,
        Webauthn\PublicKeyCredential::class,
        'json'
    );

    if (!$publicKeyCredential instanceof Webauthn\PublicKeyCredential
        || !$publicKeyCredential->response instanceof Webauthn\AuthenticatorAssertionResponse) {
        mediqr_webauthn_json(['success' => false, 'message' => 'The authenticator returned an invalid sign-in response.'], 400);
    }

    $rawCredentialId = $publicKeyCredential->rawId;
    $credentialId = rtrim(strtr(base64_encode($rawCredentialId), '+/', '-_'), '=');
    $credentialHash = hash('sha256', $credentialId);

    $credentialQuery = $pdo->prepare(
        'SELECT credential_record_id, credential_public_key
         FROM webauthn_credentials
         WHERE staff_id = ? AND credential_id_hash = ? AND disabled_at IS NULL
         LIMIT 1'
    );
    $credentialQuery->execute([$staffId, $credentialHash]);
    $stored = $credentialQuery->fetch();

    if (!$stored) {
        mediqr_webauthn_json(['success' => false, 'message' => 'This passkey is not registered to the account.'], 401);
    }

    $credentialRecord = $serializer->deserialize(
        (string) $stored['credential_public_key'],
        Webauthn\CredentialRecord::class,
        'json'
    );

    $requestOptions = $serializer->deserialize(
        (string) $pending['options_json'],
        Webauthn\PublicKeyCredentialRequestOptions::class,
        'json'
    );

    if (!$credentialRecord instanceof Webauthn\CredentialRecord
        || !$requestOptions instanceof Webauthn\PublicKeyCredentialRequestOptions) {
        throw new RuntimeException('Stored passkey data could not be restored.');
    }

    $managerFactory = new Webauthn\CeremonyStep\CeremonyStepManagerFactory();
    $managerFactory->setAllowedOrigins([MEDIQR_WEBAUTHN_ORIGIN]);
    $validator = Webauthn\AuthenticatorAssertionResponseValidator::create(
        $managerFactory->requestCeremony()
    );

    $updatedRecord = $validator->check(
        $credentialRecord,
        $publicKeyCredential->response,
        $requestOptions,
        MEDIQR_WEBAUTHN_RP_ID,
        $publicKeyCredential->response->userHandle
    );

    // Confirm the credential still belongs to the same active staff account.
    $staffQuery = $pdo->prepare(
        "SELECT sa.staff_id, sa.username, sa.account_status, sa.biometric_enabled,
                sr.role_name, sd.first_name, sd.last_name
         FROM staff_accounts sa
         INNER JOIN staff_roles sr ON sr.role_id = sa.role_id
         LEFT JOIN staff_details sd ON sd.staff_id = sa.staff_id
         WHERE sa.staff_id = ?
         LIMIT 1"
    );
    $staffQuery->execute([$staffId]);
    $staff = $staffQuery->fetch();

    if (!$staff || $staff['account_status'] !== 'Active') {
        mediqr_webauthn_json(['success' => false, 'message' => 'This staff account is not active.'], 403);
    }

    if ((int) $staff['biometric_enabled'] !== 1) {
        mediqr_webauthn_json(['success' => false, 'message' => 'Passkey sign-in has been disabled for this account.'], 403);
    }

    $updatedRecordJson = $serializer->serialize($updatedRecord, 'json');

    $pdo->beginTransaction();
    $saveCredential = $pdo->prepare(
        'UPDATE webauthn_credentials
         SET credential_public_key = ?, signature_counter = ?, last_used_at = NOW()
         WHERE credential_record_id = ? AND staff_id = ? AND disabled_at IS NULL'
    );
    $saveCredential->execute([
        $updatedRecordJson,
        max(0, $updatedRecord->counter),
        (int) $stored['credential_record_id'],
        $staffId,
    ]);

    if ($saveCredential->rowCount() < 1) {
        throw new RuntimeException('The passkey record could not be updated.');
    }

    $updateLogin = $pdo->prepare('UPDATE staff_accounts SET last_login = NOW() WHERE staff_id = ?');
    $updateLogin->execute([$staffId]);

    $audit = $pdo->prepare(
        'INSERT INTO activity_logs (staff_id, activity_type, description) VALUES (?, ?, ?)'
    );
    $audit->execute([$staffId, 'User Login', 'Signed in successfully using a registered passkey.']);

    $pdo->commit();

    session_regenerate_id(true);
    $_SESSION['staff_id'] = $staffId;
    $_SESSION['username'] = $staff['username'];
    $_SESSION['role'] = $staff['role_name'];
    $_SESSION['staff_name'] = trim(($staff['first_name'] ?? '') . ' ' . ($staff['last_name'] ?? ''));
    $_SESSION['last_activity'] = time();
    unset($_SESSION['webauthn_authentication']);

    $redirect = $staff['role_name'] === 'Administrator'
        ? '/admin/admin.php'
        : '/dashboard/dashboard.php';

    mediqr_webauthn_json([
        'success' => true,
        'message' => 'Passkey sign-in successful.',
        'redirect' => $redirect,
    ]);
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('MediQR WebAuthn authentication verification error: ' . $error->getMessage());
    unset($_SESSION['webauthn_authentication']);

    mediqr_webauthn_json([
        'success' => false,
        'message' => 'Passkey verification failed. Please try again or use your password.',
    ], 401);
}
