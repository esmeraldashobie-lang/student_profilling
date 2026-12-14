<?php
session_start();

if (!isset($_POST['email'])) {
    unset($_SESSION['password_verified']); // Force access password verification on each visit, except during login attempts
}

include("../db.php");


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
            float: left;  /* positions it to the left side */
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
            <a href="../logins.php" class="exit-btn">
    <i class="fas fa-sign-out-alt"></i> Exit
</a>

        </form>
    </div>
    </body>
    </html>
    <?php
    exit();
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['email'])) {
    $email = trim($_POST['email']);
    $password = $_POST['password'];

    $stmt = $conn->prepare("SELECT id, pass, email_verified FROM admins WHERE email=?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $stmt->store_result();
    $stmt->bind_result($id, $hashed_password, $email_verified);
    if ($stmt->num_rows > 0) {
        $stmt->fetch();
        if (password_verify($password, $hashed_password)) {
            if ((int)$email_verified !== 1) {
                $_SESSION['verify_admin_id'] = $id;
                header("Location: admin_login.php?error=not_verified");
                exit();
            }
            $_SESSION['admin_id'] = $id;
            $_SESSION['admin_username'] = $email;
            header("Location: admin_dashboard.php");
            exit();
        } else {
            $error = "Invalid password!";
        }
    } else {
        $error = "No admin found with that email!";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Admin Login</title>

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
    <h2><i class="fas fa-user-shield"></i> Admin Login</h2>

    <?php if (!empty($_GET['verification']) && $_GET['verification']==='success'): ?>
        <div class="message success">Email verified successfully! You can now login.</div>
    <?php endif; ?>
    <?php if (!empty($_GET['error']) && $_GET['error']==='not_verified'): ?>
        <div class="message warn">Please verify your email first. <a href="admin_verify_email.php">Enter code</a>.</div>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
        <div class="message error"><?php echo $error; ?></div>
    <?php endif; ?>

    <form method="post">
        <div class="form-group">
            <label><i class="fas fa-envelope"></i> Gmail</label>
            <input type="email" name="email" required>
        </div>
        <div class="form-group">
            <label><i class="fas fa-lock"></i> Password</label>
            <input type="password" name="password" required>
        </div>
        <button type="submit"><i class="fas fa-sign-in-alt"></i> Login</button>
    </form>

    <a href="admin_register.php" class="link-btn"><i class="fas fa-user-plus"></i> Register as Admin</a>
    
</div>
</body>
</html>