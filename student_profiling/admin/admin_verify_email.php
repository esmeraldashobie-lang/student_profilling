<?php
require_once '../config.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if (!isset($_SESSION['verify_admin_id'])) {
    header("Location: admin_register.php");
    exit();
}
$admin_id = (int)$_SESSION['verify_admin_id'];

// Fetch admin
$adminStmt = $pdo1->prepare("SELECT id, username, email, email_verified FROM admins WHERE id = ?");
$adminStmt->execute([$admin_id]);
$admin = $adminStmt->fetch();
if (!$admin) {
    header("Location: admin_register.php");
    exit();
}
if ((int)$admin['email_verified'] === 1) {
    unset($_SESSION['verify_admin_id']);
    header("Location: admin_login.php?verification=success");
    exit();
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

function mask_email_local(string $email): string {
    if (strpos($email, '@') === false) return $email;
    list($u,$d) = explode('@', $email, 2);
    $uMasked = (strlen($u) <= 2)
        ? substr($u, 0, 1) . '*'
        : substr($u, 0, 2) . str_repeat('*', max(1, strlen($u) - 3)) . substr($u, -1);
    return $uMasked . '@' . $d;
}

$error = $success = null;

// Verify code
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['verification_code'])) {
    $entered_code = preg_replace('/\D+/', '', trim($_POST['verification_code'] ?? ''));

    if (strlen($entered_code) !== 6) {
        $error = "Please enter the 6-digit code.";
    } else {
        $stmt = $pdo1->prepare("SELECT id, token, expires FROM verification_tokens_admins WHERE admin_id = ? ORDER BY created_at DESC LIMIT 1");
        $stmt->execute([$admin_id]);
        $tokenRow = $stmt->fetch();

        if ($tokenRow && strtotime($tokenRow['expires']) > time() && hash_equals($tokenRow['token'], $entered_code)) {
            try {
                $pdo1->beginTransaction();
                $pdo1->prepare("UPDATE admins SET email_verified = 1, verified_at = NOW() WHERE id = ?")->execute([$admin_id]);
                $pdo1->prepare("DELETE FROM verification_tokens_admins WHERE admin_id = ?")->execute([$admin_id]);
                $pdo1->commit();

                unset($_SESSION['verify_admin_id']);
                header("Location: admin_login.php?verification=success");
                exit();
            } catch (Throwable $e) {
                if ($pdo1->inTransaction()) $pdo1->rollBack();
                $error = "A database error occurred. Please try again.";
            }
        } else {
            $error = "Invalid or expired verification code. Please try again or resend a new one.";
        }
    }
}

// Resend code with throttle
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['resend'])) {
    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        $error = "Invalid request. Please refresh the page and try again.";
    } else {
        $now  = time();
        $last = (int)($_SESSION['last_resend_at_admin'] ?? 0);
        if ($now - $last < 60) {
            $wait  = 60 - ($now - $last);
            $error = "Please wait {$wait}s before requesting a new code.";
        } else {
            $code    = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $expires = date('Y-m-d H:i:s', $now + 3600);

            $pdo1->prepare("INSERT INTO verification_tokens_admins (admin_id, token, expires, created_at) VALUES (?, ?, ?, NOW())")
                ->execute([$admin_id, $code, $expires]);

            if (sendVerificationEmail($admin['email'], $admin['username'], $code)) {
                $_SESSION['last_resend_at_admin'] = $now;
                $success = "A new verification code has been sent to your email.";
            } else {
                $error = "Failed to send the verification email. Please try again later.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Admin Email Verification</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        *{margin:0;padding:0;box-sizing:border-box;font-family:Arial,sans-serif}
        body{background-image:url('uploads/school.jpg');background-size:cover;background-position:center;background-repeat:no-repeat;background-attachment:fixed;min-height:100vh;display:flex;justify-content:center;align-items:center}
        .overlay{background:rgba(0,0,0,.6);width:100%;min-height:100vh;display:flex;justify-content:center;align-items:center;padding:20px}
        .box{background:#fff;padding:40px;border-radius:15px;box-shadow:0 10px 30px rgba(0,0,0,.3);width:100%;max-width:500px;border-top:5px solid #4e73df;text-align:center}
        .box h2{margin-bottom:20px;color:#2c3e50;font-size:28px;border-bottom:3px solid #4e73df;padding-bottom:15px}
        .icon{font-size:60px;color:#4e73df;margin-bottom:20px}
        .alert{padding:12px;border-radius:8px;margin-bottom:20px;border-left:4px solid}
        .error{background:#f8d7da;color:#721c24;border-color:#dc3545}
        .success{background:#d4edda;color:#155724;border-color:#28a745}
        .form-group{margin-bottom:20px;text-align:left}
        .form-group label{display:block;margin-bottom:8px;font-weight:bold;color:#2c3e50;font-size:15px}
        .form-group input{width:100%;padding:14px;border:2px solid #ddd;border-radius:8px;font-size:18px;text-align:center;letter-spacing:8px;font-weight:bold}
        .btn{width:100%;padding:15px;background:linear-gradient(135deg,#4e73df 0%,#6f42c1 100%);color:#fff;border:none;border-radius:8px;font-size:18px;font-weight:bold;cursor:pointer;transition:transform .3s,box-shadow .3s;margin-top:10px}
        .btn:hover{transform:translateY(-2px);box-shadow:0 5px 15px rgba(0,0,0,.3)}
        .btn-resend{background:linear-gradient(135deg,#36b9cc 0%,#1cc88a 100%);margin-top:15px}
        #cooldown{margin-top:10px;color:#666}
        @media (max-width:480px){.box{padding:30px 20px;margin:15px}.box h2{font-size:24px}.form-group input{padding:12px;font-size:16px;letter-spacing:6px}.btn{padding:14px;font-size:16px}}
    </style>
</head>
<body>
<div class="overlay">
  <div class="box">
    <div class="icon"><i class="fas fa-envelope"></i></div>
    <h2>Admin Email Verification</h2>

    <?php if ($error): ?><div class="alert error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>

    <p>We sent a 6-digit verification code to:</p>
    <p><strong><?php echo htmlspecialchars(mask_email_local($admin['email'])); ?></strong></p>
    <p>Enter the code below to verify your email.</p>

    <form method="post" autocomplete="off" novalidate>
      <div class="form-group">
        <label for="verification_code">Verification Code</label>
        <input type="text" id="verification_code" name="verification_code" maxlength="6" pattern="[0-9]{6}" inputmode="numeric" placeholder="000000" required />
      </div>
      <button type="submit" class="btn">Verify Email</button>
    </form>

    <form method="post" style="margin-top:12px;">
      <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION['csrf']); ?>">
      <button type="submit" name="resend" value="1" class="btn btn-resend"><i class="fas fa-paper-plane"></i> Resend Verification Code</button>
    </form>
    <p id="cooldown"></p>

    <p style="margin-top:12px;color:#666;">Didn’t receive it? Check your spam folder. If still nothing, try resending after the cooldown.</p>
  </div>
</div>
<script>
document.addEventListener('DOMContentLoaded',()=>{
  const code=document.getElementById('verification_code');
  code.focus();
  code.addEventListener('input',()=>{
    code.value=code.value.replace(/\D+/g,'').slice(0,6);
    if(code.value.length===6) code.form.submit();
  });
  const last=<?php echo json_encode((int)($_SESSION['last_resend_at_admin'] ?? 0)); ?>;
  const now=Math.floor(Date.now()/1000);
  let left=60-(now-last);
  const el=document.getElementById('cooldown');
  function tick(){
    if(left>0){el.textContent="You can request a new code in "+left+"s.";left--;setTimeout(tick,1000);}else{el.textContent="";}
  }
  if(left>0) tick();
});
</script>
</body>
</html>
