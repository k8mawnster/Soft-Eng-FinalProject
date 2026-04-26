<?php
// Database connection parameters for the NEW database
$host = 'localhost';//sql100.infinityfree.com
$dbname = 'findme_ccis_new'; // <--- UPDATED DATABASE NAME if0_40590068_
$user = 'root';//if0_40590068
$pass = '';//QjRkEsOgyfUOAp

try {
    // Establish PDO connection
    $db = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $user, $pass);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Start session management
    if (session_status() == PHP_SESSION_NONE) {
        session_start();
    }
    
} catch (PDOException $e) {
    // In case of connection failure
    die("Database Connection Error: Could not connect to {$dbname}. Please ensure MySQL is running and database exists. Error: " . $e->getMessage());
}

/**
 * Ensures the user is logged in and has the required role to access the page.
 * Also forces logout if the user's account status has been set to 'Archived'.
 * @param string $required_role 'Student' or 'Admin'
 */
function check_login($required_role = 'Student') {
    global $db; // Access the global database connection

    // 1. Check if user is logged in
    if (!isset($_SESSION['user_id'])) {
        // Redirect to index (login) if not logged in
        header("Location: index.php");
        exit();
    }
    
    $user_id = $_SESSION['user_id'];

    // 2. CHECK FOR ARCHIVED STATUS (THE FORCE LOGOUT MECHANISM)
    try {
        $stmt = $db->prepare("SELECT user_status FROM users WHERE user_id = :id");
        $stmt->bindParam(':id', $user_id);
        $stmt->execute();
        $status = $stmt->fetchColumn();

        if ($status === 'Archived') {
            // Account is archived, force logout!
            $_SESSION = array();
            session_destroy();
            // Set a message for the login page
            $_SESSION['archived_message'] = "Your account has been disabled. Please contact the administrator.";
            header("Location: index.php");
            exit();
        }

    } catch (PDOException $e) {
        // Log error but allow page load to prevent a system halt if the status check fails
        // In a real system, you might redirect to a generic error page here.
        error_log("DB Error checking user status for ID {$user_id}: " . $e->getMessage());
    }


    // 3. Check if user has the required role
    if ($_SESSION['user_role'] !== $required_role) {
        // Redirect to their own dashboard if they are logged in but on the wrong page
        header("Location: " . strtolower($_SESSION['user_role']) . "-dashboard.php");
        exit();
    }
}

/**
 * Fetches the course code (e.g., BSIT) for a logged-in user.
 */
function get_user_course_code($db) {
    if (!isset($_SESSION['user_id'])) return 'N/A';
    
    try {
        $stmt = $db->prepare("SELECT co.course_code FROM users u JOIN courses co ON u.course_id = co.course_id WHERE u.user_id = :id");
        $stmt->bindParam(':id', $_SESSION['user_id']);
        $stmt->execute();
        return $stmt->fetchColumn() ?: 'N/A';
    } catch (PDOException $e) {
        return 'DB Error';
    }
}
?>