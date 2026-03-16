<?php
// GRC Assignment System — One-click DB Installer
// DELETE this file after setup!
define('DB_HOST','localhost'); define('DB_USER','root'); define('DB_PASS',''); define('DB_PORT',3306);

$step=0; $msg=''; $type='info';
if ($_POST['step']??0 == 1) {
    $conn = new mysqli(DB_HOST,DB_USER,DB_PASS,'',DB_PORT);
    if ($conn->connect_error) { $msg='❌ Cannot connect: '.$conn->connect_error; $type='error'; }
    else {
        $conn->query("CREATE DATABASE IF NOT EXISTS `grc_assignment` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $conn->select_db('grc_assignment');
        $sql = file_get_contents(__DIR__.'/db/schema.sql');
        if (!$sql) { $msg='❌ db/schema.sql not found.'; $type='error'; }
        else {
            foreach (array_filter(array_map('trim',explode(';',$sql))) as $s) {
                if (!empty($s) && !str_starts_with(ltrim($s),'--')) $conn->query($s);
            }
            $hash = password_hash('password', PASSWORD_BCRYPT);
            $conn->query("UPDATE users SET password_hash='$hash' WHERE username IN ('admin','chair')");
            $msg = '✅ Database installed! Login: <strong>admin / password</strong> or <strong>chair / password</strong>';
            $type = 'success'; $step = 2;
        }
        $conn->close();
    }
}
?><!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>GRC Setup</title>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600&family=Crimson+Pro:wght@700&display=swap" rel="stylesheet">
<style>*{box-sizing:border-box;margin:0;padding:0}body{font-family:'DM Sans',sans-serif;background:#F8F7F7;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px}.card{background:#fff;border-radius:16px;padding:40px;max-width:520px;width:100%;box-shadow:0 8px 32px rgba(0,0,0,.1)}.logo{text-align:center;margin-bottom:28px}.emblem{width:64px;height:64px;background:#C41230;border-radius:14px;display:flex;align-items:center;justify-content:center;margin:0 auto 12px}h1{font-family:'Crimson Pro',serif;font-size:1.8rem;color:#1A1818;margin-bottom:6px;text-align:center}.sub{font-size:.85rem;color:#9A9494;text-align:center;margin-bottom:24px}.alert{padding:14px 16px;border-radius:8px;font-size:.86rem;margin-bottom:20px}.alert.success{background:#EDFBF4;border:1px solid #6EE7B7;color:#065F46}.alert.error{background:#FFF1F3;border:1px solid #EAB0BC;color:#7A0A1D}.btn{display:block;width:100%;padding:12px;background:#C41230;color:#fff;border:none;border-radius:8px;font-size:.95rem;font-weight:600;cursor:pointer}.btn:hover{background:#9B0E25}.links{text-align:center;margin-top:16px;font-size:.82rem;color:#9A9494}.links a{color:#C41230;text-decoration:none}</style>
</head><body><div class="card">
  <div class="logo">
    <div class="emblem"><svg viewBox="0 0 40 40" width="32" height="32"><text x="20" y="27" text-anchor="middle" font-family="Crimson Pro,serif" font-weight="700" font-size="16" fill="white">GRC</text></svg></div>
    <h1>GRC Assignment System</h1><p class="sub">Database Setup — Global Reciprocal Colleges</p>
  </div>
  <?php if($msg): ?><div class="alert <?=$type==='error'?'error':'success'?>"><?=$msg?></div><?php endif; ?>
  <?php if($step<2): ?>
  <form method="POST"><input type="hidden" name="step" value="1">
    <button type="submit" class="btn">🚀 Install Database Now</button>
  </form>
  <?php else: ?>
  <a href="index.php" class="btn" style="text-decoration:none;text-align:center;display:block;">→ Go to Login</a>
  <?php endif; ?>
  <div class="links" style="margin-top:16px;">v2.0.0 &bull; <a href="index.php">Back to Login</a></div>
</div></body></html>
