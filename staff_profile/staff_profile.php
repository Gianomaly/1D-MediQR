<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';
require_login();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
function profile_h($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$staffId = (int)$_SESSION['staff_id'];
$profileQuery = $pdo->prepare("
    SELECT sa.staff_id, sa.employee_id, sa.username, sa.email, sa.account_status,
           sa.biometric_enabled, sa.biometric_registered, sa.created_at, sa.last_login,
           sr.role_name, sd.first_name, sd.middle_name, sd.last_name,
           sd.contact_number, sd.position, sd.department_id, d.department_name
    FROM staff_accounts sa
    INNER JOIN staff_roles sr ON sr.role_id = sa.role_id
    LEFT JOIN staff_details sd ON sd.staff_id = sa.staff_id
    LEFT JOIN departments d ON d.department_id = sd.department_id
    WHERE sa.staff_id = ?
    LIMIT 1
");
$profileQuery->execute([$staffId]);
$staff = $profileQuery->fetch(PDO::FETCH_ASSOC);

if (!$staff || $staff['account_status'] !== 'Active') {
    $_SESSION = [];
    session_destroy();
    header('Location: /index/index.html?error=1');
    exit;
}

$departments = $pdo->query('SELECT department_id, department_name FROM departments ORDER BY department_name')->fetchAll(PDO::FETCH_ASSOC);
$fullName = trim(implode(' ', array_filter([
    $staff['first_name'] ?? '', $staff['middle_name'] ?? '', $staff['last_name'] ?? ''
], static fn($part) => $part !== null && $part !== '')));
if ($fullName === '') $fullName = $staff['username'];
$initials = strtoupper(substr((string)($staff['first_name'] ?: $staff['username']), 0, 1) . substr((string)($staff['last_name'] ?? ''), 0, 1));
$unreadQuery = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE staff_id = ? AND is_read = 0');
$unreadQuery->execute([$staffId]);
$unreadCount = (int)$unreadQuery->fetchColumn();
$passkeyQuery = $pdo->prepare(
    'SELECT credential_record_id, device_name, created_at, last_used_at, disabled_at
     FROM webauthn_credentials WHERE staff_id = ? ORDER BY created_at DESC'
);
$passkeyQuery->execute([$staffId]);
$passkeyCredentials = $passkeyQuery->fetchAll(PDO::FETCH_ASSOC);
$activePasskeyCount = count(array_filter($passkeyCredentials, static fn($item) => $item['disabled_at'] === null));

$notice = (string)($_GET['notice'] ?? '');
$errors = [
    'profile_saved' => 'Your personal information has been updated.',
    'password_saved' => 'Your password has been changed successfully.',
    'invalid' => 'Please check the information you entered and try again.',
    'email_exists' => 'That email address is already associated with another account.',
    'wrong_password' => 'Your current password is incorrect.',
    'password_mismatch' => 'Your new passwords do not match.',
    'password_short' => 'Your new password must contain at least 8 characters.',
    'error' => 'We could not save your changes. Please try again.'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>MediQR | My Profile</title>
<link rel="stylesheet" href="staff_profile.css">
<script src="https://kit.fontawesome.com/464eb7faeb.js" crossorigin="anonymous"></script>
<style>
body{min-height:100vh;align-items:flex-start;padding:0;background:#f8fafc}
.phone-container{min-height:100vh;border-radius:0;box-shadow:none;max-width:430px}
.screen{height:100dvh;min-height:650px;padding-top:max(16px,env(safe-area-inset-top))}
.profile-scroll-content{padding:0 0 100px;gap:16px}
.profile-hero-card{margin-top:4px}
.profile-hero-info{padding:0 12px}
.profile-hero-info h2{font-size:19px}
.profile-subtitle{line-height:1.5}
.profile-grid-section{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.profile-info-card{background:#f9fafb;border:1px solid #edf0f4;border-radius:14px;padding:12px;min-width:0}
.profile-info-card small{display:block;color:#9ca3af;font-size:9px;font-weight:800;letter-spacing:.5px;text-transform:uppercase;margin-bottom:5px}
.profile-info-card strong{display:block;color:#1f2937;font-size:12px;overflow-wrap:anywhere;line-height:1.4}
.profile-section-title{font-size:11px;font-weight:800;color:#9ca3af;letter-spacing:.6px;margin:3px 2px -5px}
.profile-panel{background:#fff;border:1px solid #edf0f4;border-radius:16px;padding:15px;display:flex;flex-direction:column;gap:12px}
.profile-panel-head{display:flex;align-items:center;gap:10px}
.profile-panel-head h3{font-size:14px;color:#1f2937;margin:0}
.profile-panel-head p{font-size:11px;color:#8b95a5;margin-top:3px}
.profile-form{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.profile-form .full{grid-column:1/-1}
.profile-form label{display:block;font-size:10px;font-weight:700;color:#64748b;margin:0 0 5px}
.profile-form input,.profile-form select{width:100%;border:1px solid #dfe5ec;border-radius:9px;padding:10px;font-size:12px;color:#243447;background:#fff;min-width:0}
.profile-form input:focus,.profile-form select:focus{outline:2px solid #dbeafe;border-color:#60a5fa}
.profile-save-btn{border:0;border-radius:10px;padding:12px 14px;background:#1e62d0;color:#fff;font-size:12px;font-weight:800;cursor:pointer;width:100%}
.profile-save-btn:active{transform:scale(.99)}
.profile-notice{padding:11px 13px;border-radius:10px;font-size:12px;line-height:1.4;background:#ecfdf5;color:#047857;border:1px solid #a7f3d0}
.profile-notice.error{background:#fff1f2;color:#be123c;border-color:#fecdd3}
.profile-status{display:inline-flex;align-items:center;gap:6px;border-radius:30px;padding:5px 10px;font-size:10px;font-weight:800;background:#d1fae5;color:#047857}
.profile-status.inactive{background:#fee2e2;color:#991b1b}
.profile-readonly{font-size:11px;color:#718096;line-height:1.5}
.profile-menu-row{display:flex;align-items:center;gap:10px;padding:10px 0;border-top:1px solid #f0f2f5}
.profile-menu-row:first-of-type{border-top:0}
.profile-menu-row .menu-icon-box{width:36px;height:36px}
.profile-menu-row .menu-item-text{min-width:0}
.profile-menu-row .menu-item-text h4{font-size:12px}
.profile-menu-row .menu-item-text span{font-size:10px}
.profile-bottom-note{text-align:center;color:#a0a8b5;font-size:10px;padding:2px 0 8px}
@media(min-width:600px){body{padding:24px}.phone-container{min-height:844px;border-radius:32px;box-shadow:0 20px 40px rgba(0,0,0,.1)}.screen{height:844px}}
</style>
</head>
<body>
<div class="phone-container"><div class="screen">
<header class="navbar">
    <h1 class="nav-title">My Profile</h1>
    <a class="icon-btn" href="../logout.php" aria-label="Log out" title="Log out"><i class="fa-solid fa-right-from-bracket"></i></a>
</header>
<main class="profile-scroll-content">
    <section class="profile-hero-card">
        <div class="hero-banner-bg"></div>
        <div class="profile-avatar-wrapper"><div class="profile-avatar-box"><?=profile_h($initials ?: 'U')?></div><span class="online-dot"></span></div>
        <div class="profile-hero-info">
            <h2><?=profile_h($fullName)?></h2>
            <span class="profile-subtitle"><?=profile_h($staff['position'] ?: $staff['role_name'])?><?=!empty($staff['department_name'])?' · '.profile_h($staff['department_name']):''?></span>
            <span class="profile-status"><span class="green-dot"></span><?=profile_h($staff['account_status'])?> account</span>
        </div>
    </section>

    <?php if(isset($errors[$notice])): ?><div class="profile-notice <?=$notice==='invalid'||$notice==='email_exists'||$notice==='wrong_password'||$notice==='password_mismatch'||$notice==='password_short'||$notice==='error'?'error':''?>"><?=profile_h($errors[$notice])?></div><?php endif;?>

    <section class="profile-grid-section">
        <div class="profile-info-card"><small>EMPLOYEE ID</small><strong><?=profile_h($staff['employee_id'])?></strong></div>
        <div class="profile-info-card"><small>ACCESS ROLE</small><strong><?=profile_h($staff['role_name'])?></strong></div>
        <div class="profile-info-card"><small>USERNAME</small><strong><?=profile_h($staff['username'])?></strong></div>
        <div class="profile-info-card"><small>LAST LOGIN</small><strong><?=!empty($staff['last_login'])?profile_h(date('M j, Y g:i A',strtotime($staff['last_login']))):'Not available'?></strong></div>
    </section>

    <h3 class="profile-section-title">PERSONAL INFORMATION</h3>
    <section class="profile-panel">
        <div class="profile-panel-head"><div class="menu-icon-box blue-bg"><i class="fa-solid fa-user-pen"></i></div><div><h3>Update your details</h3><p>Keep your contact information current.</p></div></div>
        <form class="profile-form" method="post" action="update_my_profile.php">
            <input type="hidden" name="csrf_token" value="<?=profile_h($_SESSION['csrf_token'])?>">
            <div><label for="first_name">First name</label><input id="first_name" name="first_name" maxlength="100" required value="<?=profile_h($staff['first_name'])?>"></div>
            <div><label for="middle_name">Middle name</label><input id="middle_name" name="middle_name" maxlength="100" value="<?=profile_h($staff['middle_name'])?>"></div>
            <div><label for="last_name">Last name</label><input id="last_name" name="last_name" maxlength="100" required value="<?=profile_h($staff['last_name'])?>"></div>
            <div><label for="contact_number">Contact number</label><input id="contact_number" name="contact_number" maxlength="25" value="<?=profile_h($staff['contact_number'])?>" placeholder="e.g. 09XX XXX XXXX"></div>
            <div class="full"><label for="email">Email address</label><input id="email" type="email" name="email" maxlength="150" required value="<?=profile_h($staff['email'])?>"></div>
            <div><label for="position">Position</label><input id="position" value="<?=profile_h($staff['position'] ?: $staff['role_name'])?>" disabled></div>
            <div><label for="department">Department</label><input id="department" value="<?=profile_h($staff['department_name'] ?: 'Not assigned')?>" disabled></div>
            <button class="profile-save-btn full" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save personal information</button>
        </form>
        <p class="profile-readonly">Your assigned role, position, and department are managed by the hospital administrator.</p>
    </section>

    <h3 class="profile-section-title">ACCOUNT & SECURITY</h3>
    <section class="profile-panel">
        <div class="profile-panel-head"><div class="menu-icon-box purple-bg"><i class="fa-solid fa-shield-halved"></i></div><div><h3>Change password</h3><p>Use your current password to set a new one.</p></div></div>
        <form class="profile-form" method="post" action="change_my_password.php">
            <input type="hidden" name="csrf_token" value="<?=profile_h($_SESSION['csrf_token'])?>">
            <div class="full"><label for="current_password">Current password</label><input id="current_password" type="password" name="current_password" autocomplete="current-password" required></div>
            <div><label for="new_password">New password</label><input id="new_password" type="password" name="new_password" minlength="8" autocomplete="new-password" required></div>
            <div><label for="confirm_password">Confirm new password</label><input id="confirm_password" type="password" name="confirm_password" minlength="8" autocomplete="new-password" required></div>
            <button class="profile-save-btn full" type="submit"><i class="fa-solid fa-key"></i> Update password</button>
        </form>
    </section>

    <h3 class="profile-section-title">LOGIN & ACCESS</h3>
    <section class="profile-panel" id="passkey-panel" data-csrf="<?=profile_h($_SESSION['csrf_token'])?>">
        <div class="profile-panel-head">
            <div class="menu-icon-box teal-bg"><i class="fa-solid fa-fingerprint"></i></div>
            <div><h3>Passkey sign-in</h3><p>Use your device's fingerprint, face recognition, PIN, or security key.</p></div>
        </div>
        <div class="profile-notice" id="passkey-notice" role="status" aria-live="polite" style="display:none"></div>
        <div class="profile-menu-row">
            <div class="menu-item-text">
                <h4>Passkey sign-in status</h4>
                <span id="passkey-status-text"><?=!empty($staff['biometric_enabled'])?'Enabled':'Disabled'?> · <?=$activePasskeyCount?> active passkey<?= $activePasskeyCount===1?'':'s'?></span>
            </div>
            <label style="display:flex;align-items:center;gap:7px;font-size:11px;font-weight:700;color:#475569">
                <input id="passkey-enabled" type="checkbox" <?=!empty($staff['biometric_enabled'])?'checked':''?> style="width:18px;height:18px" <?= $activePasskeyCount===0?'disabled':'' ?>>
                Enabled
            </label>
        </div>
        <button class="profile-save-btn" id="register-passkey" type="button"><i class="fa-solid fa-plus"></i> Register this device</button>
        <div id="passkey-list" style="display:grid;gap:9px">
        <?php if (!$passkeyCredentials): ?>
            <p class="profile-readonly" id="no-passkeys">No passkeys have been registered yet.</p>
        <?php else: foreach ($passkeyCredentials as $passkey): ?>
            <div class="profile-menu-row passkey-item" data-passkey-id="<?= (int)$passkey['credential_record_id'] ?>">
                <div class="menu-icon-box teal-bg"><i class="fa-solid fa-key"></i></div>
                <div class="menu-item-text">
                    <h4><?=profile_h($passkey['device_name'] ?: 'Unnamed passkey')?></h4>
                    <span><?= $passkey['disabled_at'] === null ? 'Active' : 'Removed' ?> · Added <?=profile_h(date('M j, Y', strtotime($passkey['created_at'])))?></span>
                </div>
                <?php if ($passkey['disabled_at'] === null): ?>
                <button type="button" class="remove-passkey" data-id="<?= (int)$passkey['credential_record_id'] ?>" style="border:0;background:#fff1f2;color:#be123c;border-radius:8px;padding:8px;font-size:10px;font-weight:800">Remove</button>
                <?php endif; ?>
            </div>
        <?php endforeach; endif; ?>
        </div>
        <p class="profile-readonly">Your fingerprint or face data is never sent to MediQR. Your device stores and verifies it locally. Keep password sign-in available as a fallback.</p>
    </section>
    <section class="profile-panel">
        <div class="profile-menu-row">
            <div class="menu-icon-box blue-bg"><i class="fa-solid fa-bell"></i></div>
            <div class="menu-item-text"><h4>Unread notifications</h4><span><?=number_format($unreadCount)?> unread alert<?= $unreadCount===1?'':'s'?></span></div>
            <a href="../alerts/alerts.php" class="arrow-icon" aria-label="Open alerts"><i class="fa-solid fa-chevron-right"></i></a>
        </div>
        <div class="profile-menu-row">
            <div class="menu-icon-box purple-bg"><i class="fa-regular fa-calendar"></i></div>
            <div class="menu-item-text"><h4>Member since</h4><span><?=profile_h(date('F j, Y',strtotime($staff['created_at'])))?></span></div>
        </div>
    </section>
    <a href="../logout.php" class="profile-save-btn" style="display:block;text-align:center;text-decoration:none;background:#fff1f2;color:#be123c"><i class="fa-solid fa-right-from-bracket"></i> Sign out</a>
    <p class="profile-bottom-note">MediQR · Staff account profile</p>
</main>
<nav class="bottom-nav" aria-label="Bottom Navigation">
    <a href="../dashboard/dashboard.php" class="nav-item"><i class="fa-solid fa-house nav-icon"></i><span class="nav-text">Home</span></a>
    <a href="../patients/patients.php" class="nav-item"><i class="fa-solid fa-users nav-icon"></i><span class="nav-text">Patients</span></a>
    <a href="../qr_scanner/qr_scanner.html" class="nav-item scan-tab"><div class="scan-btn-wrapper"><i class="fa-solid fa-expand scan-icon"></i></div><span class="nav-text">Scan</span></a>
    <a href="../alerts/alerts.php" class="nav-item badge-item"><i class="fa-solid fa-bell nav-icon"></i><span class="nav-text">Alerts</span></a>
    <a href="staff_profile.php" class="nav-item active"><i class="fa-solid fa-user nav-icon"></i><span class="nav-text">Profile</span></a>
</nav>
</div></div>
<script src="passkey_profile.js"></script>
</body>
</html>
