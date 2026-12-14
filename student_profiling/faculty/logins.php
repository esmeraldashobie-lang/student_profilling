<?php include '../config.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Faculty Login</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="login.css">
</head>
<body>
<div class="login-overlay"><div class="container"><div class="form-container">
    <h2>Faculty Login</h2>

    <?php if (!empty($_GET['registration']) && $_GET['registration']==='success'): ?>
        <div class="msg success">Registration successful. You may now log in.</div>
    <?php endif; ?>
    <?php if (!empty($_GET['error']) && $_GET['error']==='invalid'): ?>
        <div class="msg error">Invalid email or password.</div>
    <?php endif; ?>
    <?php if (!empty($_GET['error']) && $_GET['error']==='database_error'): ?>
        <div class="msg error">Unexpected error. Please try again.</div>
    <?php endif; ?>

    <form action="process_login.php" method="POST" autocomplete="off">
        <div class="form-group">
            <label for="username">Username / Email / ID:</label>
            <input id="username" name="username" type="text" required placeholder="Enter your username, email, or ID" autocomplete="username" autofocus>
        </div>
        <div class="form-group">
            <label for="password">Password:</label>
            <div class="password-container">
                <input id="password" name="password" type="password" required placeholder="Enter your password" autocomplete="current-password">
                <span class="toggle-password" id="togglePassword"><i class="fas fa-eye"></i></span>
            </div>
        </div>
    <button type="submit" class="btn">Login</button>
    </form>
    <p>Login as Student? <a href="../logins.php">Login</a></p>
</div></div></div>

<script>
const t=document.getElementById('togglePassword'),p=document.getElementById('password');
t.addEventListener('click',()=>{
    p.type=p.type==='password'?'text':'password';
    t.querySelector('i').classList.toggle('fa-eye');
    t.querySelector('i').classList.toggle('fa-eye-slash');
});
</script>
</body>
</html>