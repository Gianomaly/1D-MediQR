<?php
declare(strict_types=1);

/**
 * Shared bootstrap for MediQR WebAuthn/passkey endpoints.
 * This file contains public relying-party settings only, never secrets.
 */

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';

$autoloadPath = __DIR__ . '/../vendor/autoload.php';
if (!is_file($autoloadPath)) {
    error_log('MediQR WebAuthn: Composer autoloader is missing.');
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Passkey service is not configured yet.']);
    exit;
}
require_once $autoloadPath;

const MEDIQR_WEBAUTHN_RP_ID = 'mediqr.great-site.net';
const MEDIQR_WEBAUTHN_RP_NAME = 'MediQR';
const MEDIQR_WEBAUTHN_ORIGIN = 'https://mediqr.great-site.net';
const MEDIQR_WEBAUTHN_CHALLENGE_TTL = 300;

function mediqr_webauthn_json(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

function mediqr_webauthn_require_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        mediqr_webauthn_json(['success' => false, 'message' => 'POST method required.'], 405);
    }
}

function mediqr_webauthn_require_https(): void
{
    $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    if (!$https) {
        mediqr_webauthn_json(['success' => false, 'message' => 'A secure HTTPS connection is required for passkeys.'], 400);
    }
}

function mediqr_webauthn_require_csrf(): void
{
    $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $expected = $_SESSION['csrf_token'] ?? '';

    if (!is_string($provided) || !is_string($expected) || $provided === '' || $expected === ''
        || !hash_equals($expected, $provided)) {
        mediqr_webauthn_json(['success' => false, 'message' => 'Your session security token is invalid. Refresh the page and try again.'], 403);
    }
}

function mediqr_webauthn_read_json(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') {
        mediqr_webauthn_json(['success' => false, 'message' => 'Request body is empty.'], 400);
    }

    try {
        $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        mediqr_webauthn_json(['success' => false, 'message' => 'Request body is not valid JSON.'], 400);
    }

    if (!is_array($data)) {
        mediqr_webauthn_json(['success' => false, 'message' => 'Invalid request data.'], 400);
    }

    return $data;
}
