<?php
// CRITICAL FIX: Universal pathing
require_once dirname(__FILE__) . '/includes/db_connect.php'; 

$error_message = '';
$success_message = '';
$student_id_input = '';

// Check if a registration success message exists in the session
if (isset($_SESSION['registration_success'])) {
    $success_message = $_SESSION['registration_success'];
    unset($_SESSION['registration_success']); // Clear it after retrieval
}

// CHECK FOR ARCHIVED FORCE-LOGOUT MESSAGE
if (isset($_SESSION['archived_message'])) {
    $error_message = $_SESSION['archived_message']; // Display as an error message
    unset($_SESSION['archived_message']); // Clear it after retrieval
}

// Check if user is already logged in, and redirect them if so.
if (isset($_SESSION['user_id'])) {
    header("Location: " . strtolower($_SESSION['user_role']) . "-dashboard.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $student_id = trim($_POST['student_id']);
    $password = $_POST['password'];
    $student_id_input = $student_id; // Keep value for sticky form

    if (empty($student_id) || empty($password)) {
        $error_message = "Please enter both Student ID and password.";
    } else {
        try {
            // FIX: Check for user_status = 'Active' to block archived users
            $stmt = $db->prepare("SELECT user_id, full_name, password_hash, user_role FROM users WHERE student_id = :id AND user_status = 'Active'");
            $stmt->bindParam(':id', $student_id);
            $stmt->execute();
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user && password_verify($password, $user['password_hash'])) {
                $_SESSION['user_id'] = $user['user_id'];
                $_SESSION['user_name'] = $user['full_name'];
                $_SESSION['user_role'] = $user['user_role'];
                
                $redirect_page = strtolower($user['user_role']) . '-dashboard.php';
                header("Location: {$redirect_page}");
                exit();
            } else {
                $error_message = "Invalid Student ID or password.";
            }
            
        } catch (PDOException $e) {
            $error_message = "Database error: Unable to process login.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FindMe@CCIS - Login</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>

    <div class="form-wrapper">
        <div class="logo-header">
            <img src="img/logo.png" alt="Map Pin Icon" class="logo-icon">
            <h1>FindMe@CCIS</h1>
            <p>Lost and Found Management System</p>
        </div>

        <div class="form-title">System Login</div>
        
        <?php if ($success_message): ?>
            <p style="color: var(--color-green-button-light); text-align: center; margin-bottom: 15px; font-weight: bold;"><?php echo htmlspecialchars($success_message); ?></p>
        <?php endif; ?>

        <?php if ($error_message): ?>
            <p style="color: var(--color-red); text-align: center; margin-bottom: 15px; font-weight: bold;"><?php echo htmlspecialchars($error_message); ?></p>
        <?php endif; ?>

        <form action="index.php" method="POST">
            <input type="hidden" name="action" value="login">

            <div class="form-group">
                <label for="student_id_input">User ID</label>
                <input 
                    type="text" 
                    id="student_id_input" 
                    name="student_id" 
                    placeholder="XX-XXXXXX" 
                    required 
                    value="<?php echo htmlspecialchars($student_id_input); ?>"
                >
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required>
            </div>
            
            <div class="login-options">
                <div>
                    <input type="checkbox" id="remember" name="remember">
                    <label for="remember">Remember Me</label>
                </div>
                <a href="forgot-password.php">Forgot Password?</a>
            </div>

            <div class="register-link" style="text-align: center; margin-top: 25px; margin-bottom: 20px; font-size: 0.9em;">
                New Student? <a href="student-register.php">Register Here</a>
            </div>

            <button type="submit" class="btn btn-login" style="color: var(--color-white);">LOG IN</button>
        </form>
    </div>

    <footer class="footer">
        Lost and Found Management System 2025.
    </footer>

    <script>
        // No client-side validation logic needed here.
    </script>
</body>
</html>