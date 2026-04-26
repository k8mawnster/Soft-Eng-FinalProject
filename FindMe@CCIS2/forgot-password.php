<?php
require_once dirname(__FILE__) . '/includes/db_connect.php';

$message = '';
$email_or_id = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email_or_id = trim($_POST['email_or_id']);

    if (empty($email_or_id)) {
        $message = "Please enter your Student ID or Email address.";
    } else {
        // --- Backend Logic Placeholder ---
        // 1. Search the 'users' table for the provided email or student_id.
        // 2. If found, generate a secure unique token (e.g., UUID).
        // 3. Store the token and its expiry time in a new database table (e.g., 'password_resets').
        // 4. Send an email to the user with a link containing the token (e.g., reset.php?token=...)
        
        // --- For development/placeholder purposes: Assume success and provide feedback ---
        $message = "If your account is found, a password reset link has been sent to your email.";
        // In a real application, you would add logic here to handle the email sending.
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FindMe@CCIS - Forgot Password</title>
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
        
        <a href="index.php" class="back-link">
            <i class="fas fa-arrow-left"></i> Back to Login
        </a>

        <div class="form-title">Forgot Password</div>
        
        <p style="text-align: center; margin-bottom: 20px; color: #666; font-size: 0.9em;">
            Enter your Student ID or registered Email to receive a password reset link.
        </p>

        <?php if ($message): ?>
            <p style="color: <?php echo strpos($message, 'link') !== false ? 'var(--color-green-button-light)' : 'var(--color-red)'; ?>; text-align: center; margin-bottom: 15px; font-weight: bold;"><?php echo htmlspecialchars($message); ?></p>
        <?php endif; ?>

        <form action="forgot-password.php" method="POST">
            <div class="form-group">
                <label for="email_or_id">Student ID or Email</label>
                <input 
                    type="text" 
                    id="email_or_id" 
                    name="email_or_id" 
                    placeholder="XX-XXXXXX or email@example.com" 
                    required 
                    value="<?php echo htmlspecialchars($email_or_id); ?>"
                >
            </div>

            <button type="submit" class="btn btn-login">SEND RESET LINK</button>
        </form>
    </div>

    <footer class="footer">
        Lost and Found Management System 2025.
    </footer>

</body>
</html>