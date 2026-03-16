<?php
require_once 'Config.php';
require_once 'includes/Functions.php';

if (!empty($_SESSION['user_id'])) redirect('dashboard.php');

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    if (empty($username) || empty($password)) {
        $error = 'Please enter your username and password.';
    } elseif (!login($username, $password)) {
        $error = 'Invalid username or password. Please try again.';
    } else {
        redirect('dashboard.php');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Login — <?= APP_NAME ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Crimson+Pro:wght@400;600;700&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="style.css">
<style>
.dot-pattern{position:absolute;inset:0;background-image:radial-gradient(rgba(255,255,255,.15) 1.5px,transparent 1.5px);background-size:20px 20px;}
.version-tag{position:absolute;bottom:20px;right:24px;font-size:.7rem;color:rgba(255,255,255,.4);}
</style>
</head>
<body style="background:var(--surface)">
<div class="login-page">

  <!-- LEFT: Form -->
  <div class="login-left">
    <div class="login-logo">
      <div class="login-logo-emblem">
        <svg viewBox="0 0 40 40" fill="none"><rect width="40" height="40" rx="10" fill="#C41230"/><text x="20" y="28" text-anchor="middle" font-family="Crimson Pro,serif" font-weight="700" font-size="18" fill="white">GRC</text></svg>
      </div>
      <div class="login-school-name">Global Reciprocal Colleges</div>
      <div class="login-tagline">Teacher–Subject Assignment System</div>
    </div>

    <div class="login-form">
      <h2>Welcome back</h2>
      <p class="login-sub">Sign in with your faculty or admin account.</p>

      <?php if ($error): ?>
      <div class="alert alert-error" style="margin-bottom:16px;">
        <svg viewBox="0 0 20 20" fill="currentColor" width="16" height="16"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/></svg>
        <?= escape($error) ?>
      </div>
      <?php endif; ?>

      <form method="POST">
        <div class="form-group" style="margin-bottom:14px;">
          <label for="username">Username</label>
          <input type="text" id="username" name="username" placeholder="Enter your username"
                 value="<?= escape($_POST['username'] ?? '') ?>" autocomplete="username" required>
        </div>
        <div class="form-group" style="margin-bottom:20px;">
          <label for="password">Password</label>
          <input type="password" id="password" name="password" placeholder="Enter your password"
                 autocomplete="current-password" required>
        </div>
        <button type="submit" class="btn btn-primary btn-lg login-btn">Sign In</button>
      </form>

      <div class="login-footer">
        <strong>Default credentials:</strong> admin / password &nbsp;|&nbsp; chair / password
      </div>
    </div>
  </div>

  <!-- RIGHT: Brand panel -->
  <div class="login-right">
    <div class="dot-pattern"></div>
    <div class="login-right-content">
      <svg viewBox="0 0 80 80" fill="none" width="80" height="80" style="margin:0 auto 20px;display:block;opacity:.2">
        <rect width="80" height="80" rx="20" fill="white"/>
        <text x="40" y="54" text-anchor="middle" font-family="Crimson Pro,serif" font-weight="700" font-size="34" fill="#C41230">GRC</text>
      </svg>
      <div class="login-right-title">Smart Schedule.<br>Zero Conflicts.</div>
      <div class="login-right-sub">Automatically match the right teachers to the right subjects — by expertise, by availability, in minutes.</div>
      <div style="display:flex;gap:12px;justify-content:center;margin-top:32px;flex-wrap:wrap;">
        <?php foreach(['Expertise-First Matching','Auto Load Balancing','Manual Override','PDF & CSV Reports'] as $f): ?>
        <div style="background:rgba(255,255,255,.12);border-radius:8px;padding:12px 10px;text-align:center;min-width:90px;">
          <div style="font-size:.7rem;color:rgba(255,255,255,.85);font-weight:600;line-height:1.4;"><?= $f ?></div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="version-tag"><?= APP_NAME ?> v<?= APP_VERSION ?></div>
  </div>

</div>
</body>
</html>
