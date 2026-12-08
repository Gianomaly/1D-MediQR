<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

mediqr_webauthn_require_post();
mediqr_webauthn_require_https();
require_login();
mediqr_webauthn_require_csrf();

$staffId = (int) $_SESSION['staff_id'];

try {
    $staffQuery = $pdo->prepare(
        "SELECT sa.staff_id, sa.username, sa.employee_id, sa.account_status,
                sd.first_name, sd.last_name
         FROM staff_accounts sa
         LEFT JOIN staff_details sd ON sd.staff_id = sa.staff_id
         WHERE sa.staff_id = ?
         LIMIT 1"
    );
    $staffQuery->execute([$staffId]);
    $staff = $staffQuery->fetch();

    if (!$staff || $staff['account_status'] !== 'Active') {
        mediqr_webauthn_json(['success' => false, 'message' => 'Your staff account is not active.'], 403);
    }

    $existingQuery = $pdo->prepare(
        'SELECT credential_id, transports
         FROM webauthn_credentials
         WHERE staff_id = ? AND disabled_at IS NULL'
    );
    $existingQuery->execute([$staffId]);

    $excludeCredentials = [];
    foreach ($existingQuery->fetchAll() as $row) {
        $credentialId = (string) $row['credential_id'];
        $decodedId = base64_decode(strtr($credentialId, '-_', '+/'), true);
        if ($decodedId === false || $decodedId === '') {
            continue;
        }

        $transports = [];
        if (!empty($row['transports'])) {
            $parsed = json_decode((string) $row['transports'], true);
            if (is_array($parsed)) {
                $transports = array_values(array_filter($parsed, 'is_string'));
            }
        }

        $excludeCredentials[] = Webauthn\PublicKeyCredentialDescriptor::create(
            Webauthn\PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY,
            $decodedId,
            $transports
        );
    }

    $fullName = trim((string) ($staff['first_name'] ?? '') . ' ' . (string) ($staff['last_name'] ?? ''));
    if ($fullName === '') {
        $fullName = (string) $staff['username'];
    }

    // Stable, opaque 32-byte user handle. No personal or biometric data is encoded in it.
    $userHandleHex = hash('sha256', 'mediqr-webauthn-user:' . $staffId);
    $userHandle = hex2bin($userHandleHex);
    if ($userHandle === false) {
        throw new RuntimeException('Unable to create the WebAuthn user handle.');
    }

    $challenge = random_bytes(32);
    $rp = Webauthn\PublicKeyCredentialRpEntity::create(
        MEDIQR_WEBAUTHN_RP_NAME,
        MEDIQR_WEBAUTHN_RP_ID
    );
    $user = Webauthn\PublicKeyCredentialUserEntity::create(
        (string) $staff['username'],
        $userHandle,
        $fullName
    );

    $selection = Webauthn\AuthenticatorSelectionCriteria::create(
        Webauthn\AuthenticatorSelectionCriteria::AUTHENTICATOR_ATTACHMENT_NO_PREFERENCE,
        Webauthn\AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED,
        Webauthn\AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_PREFERRED
    );

    $creationOptions = Webauthn\PublicKeyCredentialCreationOptions::create(
        $rp,
        $user,
        $challenge,
        [
            Webauthn\PublicKeyCredentialParameters::createPk(-7),   // ES256
            Webauthn\PublicKeyCredentialParameters::createPk(-257), // RS256
        ],
        $selection,
        Webauthn\PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE,
        $excludeCredentials,
        60000
    );

    $serializer = (new Webauthn\Denormalizer\WebauthnSerializerFactory(
        new Webauthn\AttestationStatement\AttestationStatementSupportManager()
    ))->create();

    $optionsJson = $serializer->serialize($creationOptions, 'json');
    $options = json_decode($optionsJson, true, 64, JSON_THROW_ON_ERROR);

    $_SESSION['webauthn_registration'] = [
        'staff_id' => $staffId,
        'challenge' => base64_encode($challenge),
        'user_handle' => $userHandleHex,
        'options_json' => $optionsJson,
        'expires_at' => time() + MEDIQR_WEBAUTHN_CHALLENGE_TTL,
    ];

    mediqr_webauthn_json([
        'success' => true,
        'options' => $options,
    ]);
} catch (Throwable $error) {
    error_log('MediQR WebAuthn registration options error: ' . $error->getMessage());
    mediqr_webauthn_json([
        'success' => false,
        'message' => 'Unable to start passkey registration. Please try again.',
    ], 500);
}
