<?php
session_start();
if (empty($_SESSION['password_reset_csrf'])) {
    $_SESSION['password_reset_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['password_reset_csrf'];
$sent = isset($_GET['sent']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>MediQR - Reset Password</title>
  <link rel="stylesheet" href="password-reset.css?v=mobile2026">
  <script src="https://kit.fontawesome.com/464eb7faeb.js" crossorigin="anonymous"></script>
</head>
<body>
  <div class="auth-container">
    <header class="auth-header">
      <div class="logo-image-wrapper">
        <img src="../logo/logo.png" alt="MediQR Logo" class="brand-logo-img">
      </div>
      <h1 class="brand-name">MediQR</h1>
      <p class="brand-subtitle">SECURE PATIENT INFORMATION SYSTEM</p>
    </header>

    <main class="auth-form-section">
      <h2 class="welcome-heading">Reset Password</h2>
      <p class="welcome-subtext">Enter your Staff ID and registered email address. If the details match an active account, we will send a secure reset link.</p>

      <?php if ($sent): ?>
        <p role="status" style="background:#ecfdf3;color:#027a48;padding:12px;border-radius:10px;font-size:13px;margin-bottom:18px">
          If the details match an active account, a password reset link has been sent. Please check your inbox and spam folder.
        </p>
      <?php endif; ?>

      <form class="auth-form" action="request_reset.php" method="POST">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
        <div class="form-group">
          <label for="recovery-staffid">STAFF ID</label>
          <div class="input-wrapper">
            <i class="fa-solid fa-id-card field-icon"></i>
            <input type="text" id="recovery-staffid" name="employee_id" placeholder="Enter your staff ID (e.g., STF-1234)" autocomplete="username" required>
          </div>
        </div>
        <div class="form-group">
          <label for="recovery-email">REGISTERED EMAIL</label>
          <div class="input-wrapper">
            <i class="fa-solid fa-envelope field-icon"></i>
            <input type="email" id="recovery-email" name="email" placeholder="Enter your registered email address" autocomplete="email" required>
          </div>
        </div>
        <button type="submit" class="submit-btn">Send Reset Link</button>
      </form>

      <div class="form-divider"><span>OR</span></div>
      <div class="alternative-action">
        <p>Remembered your credentials? <a href="../index/index.html" class="auth-link">Back to Sign In</a></p>
      </div>
      <p class="notice-text">Reset links expire after 30 minutes and can only be used once.</p>
    </main>

    <footer class="auth-footer">
      <i class="fa-solid fa-shield-halved security-icon"></i>
      <span class="security-text">Multi-factor security protocols active.</span>
    </footer>
  </div>
</body>
</html>
