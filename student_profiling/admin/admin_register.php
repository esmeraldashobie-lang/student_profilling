<?php
session_start();

if (!isset($_POST['username'])) {
    unset($_SESSION['password_verified']); // Force access password verification on each visit, except during registration attempts
}

require_once("../config.php");

$correct_password = 'admin'; // Change this to your desired password
$access_error = '';

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['access_password'])) {
    $input_password = $_POST['access_password'] ?? '';
    if ($input_password === $correct_password) {
        $_SESSION['password_verified'] = true;
    } else {
        $access_error = 'Incorrect access password. Please try again.';
    }
}

if (empty($_SESSION['password_verified']) || $_SESSION['password_verified'] !== true) {
    // Show access password form
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
    <meta charset="UTF-8" />
    <title>Admin Access Password</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
    <style>
        body {
            font-family: Arial, sans-serif;
            background: linear-gradient(135deg, #667eea, #764ba2);
            margin: 0;
            padding: 0;
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
        }
        .container {
            background: #fff;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 8px 20px rgba(0,0,0,0.2);
            width: 100%;
            max-width: 380px;
            text-align: center;
        }
        h2 {
            margin-bottom: 20px;
            color: #333;
            font-weight: 700;
        }
        input[type="password"] {
            width: 100%;
            padding: 10px;
            border: 1px solid #bbb;
            border-radius: 6px;
            font-size: 14px;
            margin-bottom: 15px;
            transition: border-color 0.3s ease;
        }
        input[type="password"]:focus {
            border-color: #667eea;
            outline: none;
            box-shadow: 0 0 5px rgba(102,126,234,0.5);
        }
        button {
            width: 100%;
            padding: 10px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            border: none;
            color: #fff;
            font-weight: 600;
            font-size: 14px;
            border-radius: 6px;
            cursor: pointer;
            transition: background 0.3s ease, box-shadow 0.3s ease;
        }
        button:hover {
            background: linear-gradient(135deg, #5a6edb, #653f9e);
            box-shadow: 0 6px 15px rgba(102,126,234,0.6);
        }
        .error {
            background: #fdecea;
            color: #b71c1c;
            border-left: 4px solid #b71c1c;
            padding: 12px;
            border-radius: 6px;
            margin-bottom: 15px;
            font-size: 14px;
            text-align: left;
        }
        .exit-btn {
            display: inline-block;
            padding: 10px 18px;
            background: #dc3545; /* red */
            color: #fff;
            text-decoration: none;
            border-radius: 6px;
            font-size: 14px;
            font-weight: bold;
            transition: background 0.3s ease;
            
            margin-top: 10px;
        }
        .exit-btn:hover {
            background: #b02a37; /* darker red on hover */
        }
        .exit-btn i {
            margin-right: 5px; /* space between icon and text */
        }
    </style>
    </head>
    <body>
    <div class="container">
        <h2><i class="fas fa-lock"></i> Enter Access Admin</h2>
        <?php if ($access_error): ?>
            <div class="error"><?php echo htmlspecialchars($access_error); ?></div>
        <?php endif; ?>
    <form method="post" action="">
        <input type="password" name="access_password" placeholder="Enter access password" required autofocus />
        <button type="submit"><i class="fas fa-unlock-alt"></i> Submit</button>
        <a href="logins.php" class="exit-btn">
<i class="fas fa-sign-out-alt"></i> Exit
</a>
    </form>
</div>
<script>
document.querySelector('form').addEventListener('submit', function(e) {
    const usernameInput = this.querySelector('input[name="username"]');
    if (!usernameInput) return;
    const fullName = usernameInput.value.trim();
    const parts = fullName.split(/\s+/);
    if (parts.length < 3) {
        e.preventDefault();
        // Remove existing error message if any
        let existingError = document.querySelector('.client-error');
        if (existingError) existingError.remove();
        // Create error message element
        const errorDiv = document.createElement('div');
        errorDiv.className = 'message error client-error';
        errorDiv.textContent = 'Please enter your full name including your first name middle name and surname';
        // Insert error message above the form
        const container = document.querySelector('.container');
        container.insertBefore(errorDiv, container.firstChild);
        usernameInput.focus();
    }
});
</script>
    </div>
    </body>
    </html>
    <?php
    exit();
}

$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $passwordPlain = $_POST['password'] ?? '';

    // Validate required fields
    $nameParts = preg_split('/\s+/', $username, -1, PREG_SPLIT_NO_EMPTY);
    if (count($nameParts) < 3) {
        $error = "Please enter your full name, including your first name, middle name, and surname.";
    } elseif ($email === '' || $passwordPlain === '') {
        $error = "Please fill in all required fields: email and password.";
    } else {
        $password = password_hash($passwordPlain, PASSWORD_DEFAULT);

        // Check if username already exists
        $check_stmt = $pdo1->prepare("SELECT id FROM admins WHERE username = ?");
        $check_stmt->execute([$username]);
        $result = $check_stmt->fetch();
        
        if ($result) {
            $error = "Username already exists. Please choose a different username.";
        } else {
            // Check if email already exists
            $check_email_stmt = $pdo1->prepare("SELECT id FROM admins WHERE email = ?");
            $check_email_stmt->execute([$email]);
            $email_result = $check_email_stmt->fetch();
            
            if ($email_result) {
                $error = "Email already exists. Please use a different email address.";
            } else {
                // Insert new admin with email_verified=0
                $stmt = $pdo1->prepare("INSERT INTO admins (username, email, pass, email_verified, created_at) VALUES (?, ?, ?, 0, NOW())");
                $stmt->execute([$username, $email, $password]);

                if ($stmt->rowCount() > 0) {
                    $adminId = $pdo1->lastInsertId();

                    try {
                        $code    = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                        $expires = date('Y-m-d H:i:s', time() + 3600);

                        // Insert verification token (table pre-created in SQL)
                        $ins = $pdo1->prepare("INSERT INTO verification_tokens_admins (admin_id, token, expires, created_at) VALUES (?, ?, ?, NOW())");
                        $ins->execute([$adminId, $code, $expires]);

                        // send email
                        if (sendVerificationEmail($email, $username, $code)) {
                            $_SESSION['verify_admin_id'] = $adminId;
                            header("Location: admin_verify_email.php");
                            exit();
                        } else {
                            $error = "Failed to send verification email. Please try again later.";
                        }
                    } catch (Throwable $e) {
                        $error = "Error preparing verification. Please contact support.";
                    }
                } else {
                    $error = "Error creating admin account. Please try again.";
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Admin Registration</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            font-family: Arial, sans-serif;
            background: linear-gradient(135deg, #667eea, #764ba2);
            margin: 0;
            padding: 0;
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
        }
        .container {
            background: #fff;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 8px 20px rgba(0,0,0,0.2);
            width: 100%;
            max-width: 380px;
        }
        h2 {
            text-align: center;
            margin-bottom: 20px;
            color: #333;
            font-weight: 700;
        }
        .form-group {
            margin-bottom: 15px;
        }
        label {
            display: block;
            font-weight: 600;
            margin-bottom: 6px;
            color: #444;
        }
        input {
            width: 100%;
            padding: 10px;
            border: 1px solid #bbb;
            border-radius: 6px;
            font-size: 14px;
            transition: border-color 0.3s ease;
        }
        input:focus {
            border-color: #667eea;
            outline: none;
            box-shadow: 0 0 5px rgba(102,126,234,0.5);
        }
        button {
            width: 100%;
            padding: 10px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            border: none;
            color: #fff;
            font-weight: 600;
            font-size: 14px;
            border-radius: 6px;
            cursor: pointer;
            transition: background 0.3s ease, box-shadow 0.3s ease;
        }
        button:hover {
            background: linear-gradient(135deg, #5a6edb, #653f9e);
            box-shadow: 0 6px 15px rgba(102,126,234,0.6);
        }
        .link-btn {
            margin-top: 12px;
            display: block;
            text-align: center;
            text-decoration: none;
            padding: 10px;
            background: #e7e9f7;
            border-radius: 6px;
            color: #4e73df;
            font-weight: 600;
            transition: background 0.3s ease;
        }
        .link-btn:hover {
            background: #d0d4f7;
        }
        .message {
            margin-bottom: 15px;
            padding: 12px;
            border-radius: 6px;
            font-size: 14px;
        }
        .error {
            background: #fdecea;
            color: #b71c1c;
            border-left: 4px solid #b71c1c;
        }
        .warn {
            background: #fff3cd;
            color: #856404;
            border-left: 4px solid #ffc107;
        }
        .success {
            background: #e9f9ee;
            color: #2b7a0b;
            border-left: 4px solid #2b7a0b;
        }
    </style>
</head>
<body>
<div class="container">
    <h2><i class="fas fa-user-shield"></i> Admin Registration</h2>

    <?php if (!empty($success)): ?>
        <div class="message success"><?php echo $success; ?></div>
    <?php elseif (!empty($error)): ?>
        <div class="message error"><?php echo $error; ?></div>
    <?php endif; ?>

    <form method="post">
        <div class="form-group">
            <label><i class="fas fa-user"></i> Username</label>
            <input type="text" name="username" placeholder="Please complete fullName" required>
        </div>
        <div class="form-group">
            <label><i class="fas fa-envelope"></i> Email</label>
            <input type="email" name="email" required>
        </div>
        <div class="form-group">
            <label><i class="fas fa-lock"></i> Password</label>
            <input type="password" name="password" required>
        </div>
        <button type="submit"><i class="fas fa-user-plus"></i> Register</button>
    </form>

    
    <!-- Button to Admin Login -->
    <a href="admin_login.php" class="link-btn"><i class="fas fa-sign-in-alt"></i> Login as Admin</a>
</div>
</body>
</html>