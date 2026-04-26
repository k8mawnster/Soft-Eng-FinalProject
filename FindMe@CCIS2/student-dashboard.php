<?php
require_once dirname(__FILE__) . '/includes/db_connect.php';
// Enforce user must be logged in as a Student
check_login('Student'); 

// Fetch user name and course from session/DB
$user_name = $_SESSION['user_name'] ?? 'Student';
$user_course = get_user_course_code($db); 
$user_id = $_SESSION['user_id'];

// Initial notification count (We run a quick count to check for the red dot)
$notification_count = 0;
try {
    $stmt = $db->prepare("
        SELECT COUNT(*) FROM (
            SELECT verification_status FROM items i WHERE i.reported_by_user_id = :user_id AND i.verification_status IN ('Approved', 'Rejected')
            UNION ALL
            SELECT claim_status FROM claims c WHERE c.claimed_by_user_id = :user_id AND c.claim_status IN ('Verified', 'Rejected', 'Resolved')
        ) AS notifications
    ");
    $stmt->bindParam(':user_id', $user_id);
    $stmt->execute();
    $notification_count = $stmt->fetchColumn();
} catch (PDOException $e) {
    $notification_count = 0; 
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FindMe@CCIS - Student Menu</title>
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
            <div id="notificationBellContainer" class="notification-bell-container" onclick="toggleNotifications()">
                <i class="fas fa-bell"></i>

                <div id="notificationDropdown" class="notification-dropdown">
                    <div class="notification-header">Notifications</div>
                    <div id="notification-list">
                        <div class="notification-item" style="text-align: center;">Loading...</div>
                    </div>
                </div>
            </div>
            <a href="student-settings.php" style="color: white; margin-right: 15px;">
                <i class="fas fa-cog" style="font-size: 1.3em;"></i>
            </a>
            
            <i class="fas fa-user-circle"></i>
            <span><?php echo htmlspecialchars($user_name); ?> (<?php echo htmlspecialchars($user_course); ?>)</span>
        </div>
    </header>

    <div class="main-content-wrapper">
        <div class="menu-container">
            
            <a href="report-lost-item.php" class="menu-card card-lost">
                <div class="icon-text">
                    <i class="fas fa-exclamation-triangle icon-lost"></i>
                    <div>
                        <h3>REPORT LOST ITEM</h3>
                        <p>Report a lost item</p>
                    </div>
                </div>
            </a>

            <a href="report-found-item.php" class="menu-card card-found">
                <div class="icon-text">
                    <i class="fas fa-search-plus icon-found"></i>
                    <div>
                        <h3>REPORT FOUND ITEM</h3>
                        <p>Report a found item</p>
                    </div>
                </div>
            </a>

            <a href="search-items.php" class="menu-card card-search">
                <div class="icon-text">
                    <i class="fas fa-eye icon-search"></i>
                    <div>
                        <h3>SEARCH & ITEM LISTS</h3>
                        <p>Browse all items</p>
                    </div>
                </div>
            </a>

            <a href="my-posts-claims.php" class="menu-card card-claims">
                <div class="icon-text">
                    <i class="fas fa-file-alt icon-claims"></i>
                    <div>
                        <h3>MY POSTS & CLAIMS</h3>
                        <p>View your activity</p>
                    </div>
                </div>
            </a>
        </div>
    </div>

    <footer class="footer">
        Lost and Found Management System 2025.
    </footer>
    
    <script>
        // --- Notification Logic ---
        let notificationsLoaded = false;
        
        function renderNotifications(data) {
            const list = document.getElementById('notification-list');
            list.innerHTML = ''; 

            if (data.length === 0) {
                list.innerHTML = '<div class="notification-item" style="text-align: center;">No new notifications.</div>';
                return;
            }

            data.forEach(notif => {
                const status = notif.status.toLowerCase();
                const isRejected = status === 'rejected';
                const isApproved = status === 'approved' || status === 'verified' || status === 'resolved';

                let title = '';
                let description = '';
                let statusColorClass = ''; // For the title color
                let dateDisplay = '';

                if (notif.type === 'POST_STATUS') {
                    title = `Post ${status === 'approved' ? 'Approved' : 'Rejected'}`;
                    description = `Report for '${notif.item_name}' has been ${status}.`;
                } else {
                    title = `Claim ${status === 'resolved' ? 'Resolved' : status === 'verified' ? 'Approved' : 'Rejected'}`;
                    description = `Claim on '${notif.item_name}' has been processed as ${status}.`;
                }
                
                // Determine color based on status for the <strong> tag
                if (isRejected) {
                    statusColorClass = 'var(--color-red)';
                } else if (isApproved) {
                    statusColorClass = 'var(--color-green-button-dark)'; 
                } else {
                    statusColorClass = 'var(--color-text-dark)';
                }

                // Format date from server timestamp
                if (notif.date) {
                    const dateObj = new Date(notif.date.replace(' ', 'T'));
                    dateDisplay = `${dateObj.getFullYear()}-${String(dateObj.getMonth() + 1).padStart(2, '0')}-${String(dateObj.getDate()).padStart(2, '0')} ${String(dateObj.getHours()).padStart(2, '0')}:${String(dateObj.getMinutes()).padStart(2, '0')}:${String(dateObj.getSeconds()).padStart(2, '0')}`;
                }


                // CRITICAL: This is the structure that uses the CSS classes for the boxed look.
                list.innerHTML += `
                    <div class="notification-item ${isRejected ? 'rejected' : ''}" onclick="window.location.href='my-posts-claims.php?view=${notif.type === 'POST_STATUS' ? 'posts' : 'claims'}';">
                        <strong style="color: ${statusColorClass};">${title}</strong>
                        <p>${description}</p>
                        <span style="font-size: 0.7em; color: #999; display: block; margin-top: 3px;">${dateDisplay}</span>
                    </div>
                `;
            });
            notificationsLoaded = true;
        }


        async function loadNotifications() {
            try {
                // Call the dedicated API endpoint
                const response = await fetch('api/notifications.php');
                const result = await response.json();

                if (result.success) {
                    renderNotifications(result.data);
                } else {
                    document.getElementById('notification-list').innerHTML = '<div class="notification-item" style="text-align: center; color: red;">Error loading notifications.</div>';
                }
            } catch (error) {
                 document.getElementById('notification-list').innerHTML = '<div class="notification-item" style="text-align: center; color: red;">Network Error.</div>';
            }
        }


        function toggleNotifications() {
            const dropdown = document.getElementById('notificationDropdown');

            if (dropdown.style.display === 'block') {
                dropdown.style.display = 'none';
            } else {
                dropdown.style.display = 'block';
                if (!notificationsLoaded) {
                    loadNotifications();
                }
            }
        }

        // Close dropdown when clicking anywhere outside of the bell container
        document.addEventListener('click', function(event) {
            const container = document.getElementById('notificationBellContainer');
            const dropdown = document.getElementById('notificationDropdown');
            
            // Check if the click is outside the container AND the dropdown is open
            if (container && dropdown && !container.contains(event.target) && dropdown.style.display === 'block') {
                dropdown.style.display = 'none';
            }
        });
    </script>
</body>
</html>