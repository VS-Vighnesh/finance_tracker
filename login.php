<?php
// login.php
session_start();
require_once "db.php";

$error = "";

// Redirect if already logged in
if (isset($_SESSION["user_id"])) {
    header("Location: index.php");
    exit;
}

// Handle Login
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action"]) && $_POST["action"] === "login") {
    $username = $_POST["username"] ?? "";
    $password = $_POST["password"] ?? "";

    if ($username && $password) {
        $stmt = mysqli_prepare($conn, "SELECT id, username, password FROM users WHERE username = ?");
        
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "s", $username);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            
            if ($row = mysqli_fetch_assoc($result)) {
                if (password_verify($password, $row["password"])) {
                    $_SESSION["user_id"] = $row["id"];
                    $_SESSION["username"] = $row["username"];
                    header("Location: index.php");
                    exit;
                } else {
                    $error = "Invalid username or password";
                }
            } else {
                $error = "Invalid username or password";
            }
            
            mysqli_stmt_close($stmt);
        }
    } else {
        $error = "Please enter both username and password";
    }
}

// Handle Registration
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action"]) && $_POST["action"] === "register") {
    $username = $_POST["username"] ?? "";
    $password = $_POST["password"] ?? "";
    $confirmPassword = $_POST["confirm_password"] ?? "";

    if ($username && $password && $confirmPassword) {
        if ($password !== $confirmPassword) {
            $error = "Passwords do not match";
        } else {
            // Check if username exists
            $stmt = mysqli_prepare($conn, "SELECT id FROM users WHERE username = ?");
            mysqli_stmt_bind_param($stmt, "s", $username);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            
            if (mysqli_fetch_assoc($result)) {
                $error = "Username already exists";
            } else {
                // Create new user
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                $stmt = mysqli_prepare($conn, "INSERT INTO users (username, password) VALUES (?, ?)");
                
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, "ss", $username, $hashedPassword);
                    
                    if (mysqli_stmt_execute($stmt)) {
                        $_SESSION["user_id"] = mysqli_insert_id($conn);
                        $_SESSION["username"] = $username;
                        header("Location: index.php");
                        exit;
                    } else {
                        $error = "Registration failed. Please try again.";
                    }
                    
                    mysqli_stmt_close($stmt);
                }
            }
        }
    } else {
        $error = "Please fill in all fields";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Finance Tracker</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="login-container">
    <div class="login-box">
        <h1>💰 Finance Tracker</h1>
        <p>Track your income and expenses with ease</p>

        <?php if ($error): ?>
            <div class="error-message">
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <div id="login-form">
            <form method="POST" class="login-form">
                <input type="hidden" name="action" value="login">

                <div class="field">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" 
                           placeholder="Enter your username" required autofocus>
                </div>

                <div class="field">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" 
                           placeholder="Enter your password" required>
                </div>

                <button type="submit" class="btn primary">Login</button>
            </form>

            <p style="text-align: center; margin-top: 20px; color: var(--text-secondary);">
                Don't have an account? 
                <a href="#" onclick="showRegister(); return false;" 
                   style="color: var(--balance-color); text-decoration: none; font-weight: 600;">
                    Register here
                </a>
            </p>
        </div>

        <div id="register-form" style="display: none;">
            <form method="POST" class="login-form">
                <input type="hidden" name="action" value="register">

                <div class="field">
                    <label for="reg_username">Username</label>
                    <input type="text" id="reg_username" name="username" 
                           placeholder="Choose a username" required>
                </div>

                <div class="field">
                    <label for="reg_password">Password</label>
                    <input type="password" id="reg_password" name="password" 
                           placeholder="Choose a password" required>
                </div>

                <div class="field">
                    <label for="confirm_password">Confirm Password</label>
                    <input type="password" id="confirm_password" name="confirm_password" 
                           placeholder="Confirm your password" required>
                </div>

                <button type="submit" class="btn primary">Register</button>
            </form>

            <p style="text-align: center; margin-top: 20px; color: var(--text-secondary);">
                Already have an account? 
                <a href="#" onclick="showLogin(); return false;" 
                   style="color: var(--balance-color); text-decoration: none; font-weight: 600;">
                    Login here
                </a>
            </p>
        </div>
    </div>
</div>

<script>
function showRegister() {
    document.getElementById('login-form').style.display = 'none';
    document.getElementById('register-form').style.display = 'block';
}

function showLogin() {
    document.getElementById('register-form').style.display = 'none';
    document.getElementById('login-form').style.display = 'block';
}

// Theme toggle for login page
document.addEventListener('DOMContentLoaded', function() {
    const savedTheme = localStorage.getItem('theme') || 'light';
    document.documentElement.setAttribute('data-theme', savedTheme);
});
</script>
</body>
</html>