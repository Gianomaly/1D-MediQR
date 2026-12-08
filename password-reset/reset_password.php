<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/../db.php';

if (empty($_SESSION['password_reset_csrf'])) {
    $_SESSION['password_reset_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['password_reset_csrf'];
$token = trim((string)($_POST['token'] ?? $_GET['token'] ?? ''));
$error = '';
$success = false;

function validResetToken(PDO $pdo, string $token): ?array {
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) return null;
    $stmt = $pdo->prepare(
        "SELECT prt.reset_id, prt.staff_id
         FROM password_reset_tokens prt
         INNER JOIN staff_accounts sa ON sa.staff_id = prt.staff_id
         WHERE prt.token_hash = :token_hash
           AND prt.is_used = 0
           AND prt.expires_at > NOW()
           AND sa.account_status = 'Active'
         LIMIT 1"
    );
    $stmt->execute(['token_hash' => hash('sha256', $token)]);
    return $stmt->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedCsrf = (string)($_POST['csrf_token'] ?? '');
    $password = (string)($_POST['new_password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');

    if (!hash_equals($csrf, $postedCsrf)) {
        $error = 'Your session expired. Please reopen the reset link from your email.';
    } elseif (strlen($password) < 8) {
        $error = 'Your new password must be at least 8 characters long.';
    } elseif ($password !== $confirm) {
        $error = 'The passwords do not match.';
    } else {
        try {
            $reset = validResetToken($pdo, $token);
            if (!$reset) {
                $error = 'This reset link is invalid, expired, or has already been used. Request a new link.';
            } else {
                $pdo->beginTransaction();
                $update = $pdo->prepare("UPDATE staff_accounts SET password = :password WHERE staff_id = :staff_id");
                $update->execute([
                    'password' => password_hash($password, PASSWORD_DEFAULT),
                    'staff_id' => $reset['staff_id']
                ]);

                $consume = $pdo->prepare("UPDATE password_reset_tokens SET is_used = 1 WHERE staff_id = :staff_id");
                $consume->execute(['staff_id' => $reset['staff_id']]);

                $log = $pdo->prepare(
                    "INSERT INTO activity_logs (staff_id, activity_type, description)
                     VALUES (:staff_id, 'Password Reset Completed', 'The staff account password was reset successfully.')"
                );
                $log->execute(['staff_id' => $reset['staff_id']]);
                $pdo->commit();

                $success = true;
                $token = '';
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('MediQR password reset completion error: ' . $e->getMessage());
            $error = 'We could not update your password right now. Please try again.';
        }
    }
} elseif (!$token || !validResetToken($pdo, $token)) {
    $error = 'This reset link is invalid, expired, or has already been used. Request a new link.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>MediQR - Choose New Password</title>
  <link rel="stylesheet" href="password-reset.css">
  <script src="https://kit.fontawesome.com/464eb7faeb.js" crossorigin="anonymous"></script>
</head>
<body>
  <div class="auth-container">
    <header class="auth-header">
      <div class="logo-image-wrapper"><img src="../logo/logo.png" alt="MediQR Logo" class="brand-logo-img"></div>
      <h1 class="brand-name">MediQR</h1>
      <p class="brand-subtitle">SECURE PATIENT INFORMATION SYSTEM</p>
    </header>
    <main class="auth-form-section">
      <h2 class="welcome-heading"><?= $success ? 'Password Updated' : 'Choose a New Password' ?></h2>
      <p class="welcome-subtext"><?= $success ? 'Your MediQR password has been changed successfully. You can now sign in with your new password.' : 'Create a new password for your MediQR staff account.' ?></p>

      <?php if ($error): ?>
        <p role="alert" style="background:#fef3f2;color:#b42318;padding:12px;border-radius:10px;font-size:13px;margin-bottom:18px"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
      <?php endif; ?>

      <?php if ($success): ?>
        <a class="submit-btn" style="display:flex;align-items:center;justify-content:center;text-decoration:none" href="../index/index.html">Return to Sign In</a>
      <?php elseif ($token && !$error): ?>
        <form class="auth-form" method="POST" action="reset_password.php">
          <input type="hidden" name="token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
          <div class="form-group">
            <label for="new-password">NEW PASSWORD</label>
            <div class="input-wrapper"><i class="fa-solid fa-lock field-icon"></i><input id="new-password" type="password" name="new_password" minlength="8" autocomplete="new-password" placeholder="At least 8 characters" required></div>
          </div>
          <div class="form-group">
            <label for="confirm-password">CONFIRM NEW PASSWORD</label>
            <div class="input-wrapper"><i class="fa-solid fa-lock field-icon"></i><input id="confirm-password" type="password" name="confirm_password" minlength="8" autocomplete="new-password" placeholder="Re-enter your new password" required></div>
          </div>
          <button type="submit" class="submit-btn">Update Password</button>
        </form>
      <?php else: ?>
        <a class="submit-btn" style="display:flex;align-items:center;justify-content:center;text-decoration:none" href="password-reset.php">Request a New Reset Link</a>
      <?php endif; ?>
      <div class="alternative-action" style="margin-top:24px"><p><a href="../index/index.html" class="auth-link">Back to Sign In</a></p></div>
    </main>
    <footer class="auth-footer"><i class="fa-solid fa-shield-halved security-icon"></i><span class="security-text">Multi-factor security protocols active.</span></footer>
  </div>
</body>
</html>
