<?php
require_once 'includes/db_connect.php';
// Optional: check_login('Admin'); 

// Fetch user name and course from session/DB (Assuming Admin ID 1 is default)
// For demonstration, we'll hardcode Admin data since session details aren't provided.
// In a live system, this should use $_SESSION['user_id']
$admin_id = $_SESSION['user_id'] ?? 1; // Use session or default to 1
$admin_name = $_SESSION['user_name'] ?? 'Admin User';
$admin_id_display = 'ADM-' . $admin_id; // Placeholder ID format

// Function to fetch dashboard counts from the database
function get_dashboard_counts($db) {
    $counts = [];
    
    // Total number of pending posts for review
    $counts['pending_posts'] = $db->query("SELECT COUNT(*) FROM items WHERE verification_status = 'Pending'")->fetchColumn();
    
    // Total number of approved posts (ready for searching/claiming)
    $counts['approved_posts'] = $db->query("SELECT COUNT(*) FROM items WHERE verification_status = 'Approved'")->fetchColumn();
    
    // Total number of rejected posts
    $counts['rejected_posts'] = $db->query("SELECT COUNT(*) FROM items WHERE verification_status = 'Rejected'")->fetchColumn();
    
    // Total number of pending claim requests for verification
    $counts['claim_forms'] = $db->query("SELECT COUNT(*) FROM claims WHERE claim_status = 'Pending'")->fetchColumn();
    
    // Total number of approved/verified claims that have not been marked resolved (ready for pickup)
    $counts['to_be_claimed'] = $db->query("SELECT COUNT(*) FROM claims WHERE claim_status = 'Verified'")->fetchColumn();
    
    // Total number of cases marked 'Resolved'
    $counts['resolved_cases'] = $db->query("SELECT COUNT(*) FROM claims WHERE claim_status = 'Resolved'")->fetchColumn();
    
    // Total number of student users
    $counts['user_management'] = $db->query("SELECT COUNT(*) FROM users WHERE user_role = 'Student'")->fetchColumn();
    
    return $counts;
}

$counts = get_dashboard_counts($db);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FindMe@CCIS Dashboard</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>

    <header class="navbar">
        <div class="logo-area">
            <img src="img/logo.png" alt="FindMe@CCIS Logo" class="logo-image">
            <div class="logo-text">
                <h1>FindMe@CCIS</h1>
                <h3>Lost and Found Management System</h3>
            </div>
        </div>
        <div class="user-area">
            <i class="fas fa-cog" style="cursor: pointer;" onclick="showAdminProfileModal()"></i>
            <i class="fas fa-user-circle"></i>
            <span><?php echo htmlspecialchars($admin_name); ?></span>
        </div>
    </header>

    <main class="dashboard-container">
        <div class="dashboard-header">
            <h2>Dashboard</h2>
        </div>

        <div class="dashboard-grid">
            
            <a href="admin-pending-posts.php" class="card-link">
                <div class="card card-yellow">
                    <div class="icon-box"><i class="fas fa-clock"></i></div>
                    <div class="text-box">Pending Posts (<?php echo $counts['pending_posts']; ?>)</div>
                </div>
            </a>

            <a href="admin-approved-posts.php" class="card-link">
                <div class="card card-green">
                    <div class="icon-box"><i class="fas fa-check"></i></div>
                    <div class="text-box">Approved Posts (<?php echo $counts['approved_posts']; ?>)</div>
                </div>
            </a>

            <a href="admin-rejected-posts.php" class="card-link">
                <div class="card card-red">
                    <div class="icon-box"><i class="fas fa-times"></i></div>
                    <div class="text-box">Rejected Posts (<?php echo $counts['rejected_posts']; ?>)</div>
                </div>
            </a>

            <a href="admin-claim-forms.php" class="card-link">
                <div class="card card-blue-dark">
                    <div class="icon-box"><i class="fas fa-file-alt"></i></div>
                    <div class="text-box">Claim Forms (<?php echo $counts['claim_forms']; ?>)</div>
                </div>
            </a>

            <a href="admin-to-be-claimed.php" class="card-link">
                <div class="card card-yellow-dark">
                    <div class="icon-box"><i class="fas fa-box-open"></i></div>
                    <div class="text-box">To be Claimed (<?php echo $counts['to_be_claimed']; ?>)</div>
                </div>
            </a>

            <a href="admin-resolved-cases.php" class="card-link">
                <div class="card card-blue-light">
                    <div class="icon-box"><i class="fas fa-trophy"></i></div>
                    <div class="text-box">Resolved Cases (<?php echo $counts['resolved_cases']; ?>)</div>
                </div>
            </a>

            <a href="admin-user-management.php" class="card-link">
                <div class="card card-grey">
                    <div class="icon-box"><i class="fas fa-users"></i></div>
                    <div class="text-box">User Management (<?php echo $counts['user_management']; ?>)</div>
                </div>
            </a>

        </div>
    </main>

    <footer class="footer">
        Lost and Found Management System 2025.
    </footer>

    <div id="adminProfileModal" class="modal-backdrop">
        <div class="modal-content modal-details" style="max-width: 400px; padding: 25px;">
            <div class="details-header">
                <h3>Admin Profile</h3>
                <i class="fas fa-times" style="cursor: pointer;" onclick="closeModal('adminProfileModal')"></i>
            </div>
            
            <div class="user-card" style="margin-top: 15px; box-shadow: none; border: none; padding: 0;">
                <div class="user-info" style="align-items: flex-start; gap: 20px;">
                    <div class="user-icon-box" style="margin-top: 5px;">
                        <i class="fas fa-user-shield" style="font-size: 2.5em;"></i>
                    </div>
                    <div class="user-details-text" style="text-align: left;">
                        <h4 style="font-size: 1.3em;"><?php echo htmlspecialchars($admin_name); ?></h4>
                        <p style="margin-top: 10px;">Admin ID: <strong><?php echo htmlspecialchars($admin_id_display); ?></strong></p>
                        <p>Credentials: **********</p>
                    </div>
                </div>
            </div>
            
            <div style="text-align: center; margin-top: 30px;">
                <a href="logout.php" class="btn btn-logout" style="width: 120px; font-weight: bold; background-color: var(--color-red);">
                    Log out
                </a>
            </div>

        </div>
    </div>
    <script>
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }

        function showAdminProfileModal() {
            document.getElementById('adminProfileModal').style.display = 'flex';
        }
    </script>
</body>
</html>