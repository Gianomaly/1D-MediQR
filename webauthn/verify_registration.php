<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

mediqr_webauthn_require_post();
mediqr_webauthn_require_https();
require_login();
mediqr_webauthn_require_csrf();

$pending = $_SESSION['webauthn_registration'] ?? null;
if (!is_array($pending)
    || (int) ($pending['staff_id'] ?? 0) !== (int) ($_SESSION['staff_id'] ?? 0)
    || (int) ($pending['expires_at'] ?? 0) < time()
    || empty($pending['options_json'])
    || empty($pending['user_handle'])) {
    unset($_SESSION['webauthn_registration']);
    mediqr_webauthn_json(['success' => false, 'message' => 'Your registration session expired. Please start again.'], 400);
}

$staffId = (int) $_SESSION['staff_id'];
$data = mediqr_webauthn_read_json();
if (!isset($data['credential']) || !is_array($data['credential'])) {
    mediqr_webauthn_json(['success' => false, 'message' => 'The passkey response is missing.'], 400);
}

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
        || !$publicKeyCredential->response instanceof Webauthn\AuthenticatorAttestationResponse) {
        mediqr_webauthn_json(['success' => false, 'message' => 'The authenticator returned an invalid registration response.'], 400);
    }

    $creationOptions = $serializer->deserialize(
        (string) $pending['options_json'],
        Webauthn\PublicKeyCredentialCreationOptions::class,
        'json'
    );

    if (!$creationOptions instanceof Webauthn\PublicKeyCredentialCreationOptions) {
        throw new RuntimeException('Unable to restore the registration options.');
    }

    $managerFactory = new Webauthn\CeremonyStep\CeremonyStepManagerFactory();
    $managerFactory->setAllowedOrigins([MEDIQR_WEBAUTHN_ORIGIN]);
    $validator = Webauthn\AuthenticatorAttestationResponseValidator::create(
        $managerFactory->creationCeremony()
    );

    $record = $validator->check(
        $publicKeyCredential->response,
        $creationOptions,
        MEDIQR_WEBAUTHN_RP_ID
    );

    $expectedUserHandle = hex2bin((string) $pending['user_handle']);
    if ($expectedUserHandle === false || !hash_equals($expectedUserHandle, $record->userHandle)) {
        throw new RuntimeException('The returned credential does not belong to the current staff account.');
    }

    $credentialId = rtrim(strtr(base64_encode($record->publicKeyCredentialId), '+/', '-_'), '=');
    $credentialHash = hash('sha256', $credentialId);
    $recordJson = $serializer->serialize($record, 'json');
    $transportsJson = json_encode($record->transports, JSON_THROW_ON_ERROR);

    $pdo->beginTransaction();

    $insert = $pdo->prepare(
        "INSERT INTO webauthn_credentials
            (staff_id, credential_id, credential_id_hash, credential_public_key,
             user_handle, signature_counter, transports, device_name)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
    );
    $deviceName = isset($data['deviceName']) && is_string($data['deviceName'])
        ? mb_substr(trim($data['deviceName']), 0, 150)
        : null;

    $insert->execute([
        $staffId,
        $credentialId,
        $credentialHash,
        $recordJson,
        bin2hex($record->userHandle),
        max(0, $record->counter),
        $transportsJson,
        $deviceName !== '' ? $deviceName : null,
    ]);

    $updateStaff = $pdo->prepare(
        'UPDATE staff_accounts SET biometric_registered = 1, biometric_enabled = 1 WHERE staff_id = ?'
    );
    $updateStaff->execute([$staffId]);

    $pdo->commit();
    unset($_SESSION['webauthn_registration']);

    mediqr_webauthn_json([
        'success' => true,
        'message' => 'Your passkey has been registered successfully.',
    ]);
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('MediQR WebAuthn registration verification error: ' . $error->getMessage());

    if ($error instanceof PDOException && (string) $error->getCode() === '23000') {
        mediqr_webauthn_json(['success' => false, 'message' => 'This passkey is already registered.'], 409);
    }

    mediqr_webauthn_json([
        'success' => false,
        'message' => 'Passkey verification failed. No passkey was saved. Please try again.',
    ], 400);
}
