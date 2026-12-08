<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

mediqr_webauthn_require_post();
mediqr_webauthn_require_https();

// This endpoint is intentionally unauthenticated because it starts a login ceremony.
// Require the exact website origin to prevent cross-origin login challenge requests.
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (!is_string($origin) || !hash_equals(MEDIQR_WEBAUTHN_ORIGIN, $origin)) {
    mediqr_webauthn_json(['success' => false, 'message' => 'Invalid request origin. Refresh the login page and try again.'], 403);
}

$data = mediqr_webauthn_read_json();
$identifier = isset($data['identifier']) && is_string($data['identifier'])
    ? trim($data['identifier'])
    : '';

if ($identifier === '' || mb_strlen($identifier) > 100) {
    mediqr_webauthn_json(['success' => false, 'message' => 'Enter your username or staff ID first.'], 400);
}

try {
    $staffQuery = $pdo->prepare(
        "SELECT sa.staff_id, sa.username, sa.employee_id, sa.account_status, sa.biometric_enabled
         FROM staff_accounts sa
         WHERE (sa.username = :username OR sa.employee_id = :employee_id)
           AND sa.account_status = 'Active'
         LIMIT 1"
    );
    $staffQuery->execute([
        'username' => $identifier,
        'employee_id' => $identifier,
    ]);
    $staff = $staffQuery->fetch();

    if (!$staff || (int) $staff['biometric_enabled'] !== 1) {
        mediqr_webauthn_json(['success' => false, 'message' => 'Passkey sign-in is unavailable for this account. Use your password or contact an administrator.'], 404);
    }

    $credentialQuery = $pdo->prepare(
        'SELECT credential_id, transports
         FROM webauthn_credentials
         WHERE staff_id = ? AND disabled_at IS NULL'
    );
    $credentialQuery->execute([(int) $staff['staff_id']]);
    $credentialRows = $credentialQuery->fetchAll();

    if (!$credentialRows) {
        mediqr_webauthn_json(['success' => false, 'message' => 'No active passkey is registered for this account. Use your password to sign in or register a passkey from your profile.'], 404);
    }

    $allowCredentials = [];
    foreach ($credentialRows as $row) {
        $encodedId = (string) $row['credential_id'];
        $base64 = strtr($encodedId, '-_', '+/');
        $base64 .= str_repeat('=', (4 - strlen($base64) % 4) % 4);
        $decodedId = base64_decode($base64, true);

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

        $allowCredentials[] = Webauthn\PublicKeyCredentialDescriptor::create(
            Webauthn\PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY,
            $decodedId,
            $transports
        );
    }

    if (!$allowCredentials) {
        mediqr_webauthn_json(['success' => false, 'message' => 'No usable passkey is registered for this account.'], 404);
    }

    $challenge = random_bytes(32);
    $requestOptions = Webauthn\PublicKeyCredentialRequestOptions::create(
        $challenge,
        MEDIQR_WEBAUTHN_RP_ID,
        $allowCredentials,
        Webauthn\PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_REQUIRED,
        60000
    );

    $serializer = (new Webauthn\Denormalizer\WebauthnSerializerFactory(
        new Webauthn\AttestationStatement\AttestationStatementSupportManager()
    ))->create();

    $optionsJson = $serializer->serialize($requestOptions, 'json');
    $options = json_decode($optionsJson, true, 64, JSON_THROW_ON_ERROR);

    // Replace any prior pending login challenge to prevent replay or ceremony mixing.
    $_SESSION['webauthn_authentication'] = [
        'staff_id' => (int) $staff['staff_id'],
        'challenge' => base64_encode($challenge),
        'options_json' => $optionsJson,
        'expires_at' => time() + MEDIQR_WEBAUTHN_CHALLENGE_TTL,
    ];

    mediqr_webauthn_json([
        'success' => true,
        'options' => $options,
    ]);
} catch (Throwable $error) {
    error_log('MediQR WebAuthn authentication options error: ' . $error->getMessage());
    mediqr_webauthn_json([
        'success' => false,
        'message' => 'Unable to start passkey sign-in. Please try again.',
    ], 500);
}
