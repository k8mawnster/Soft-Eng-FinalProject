<?php
require_once 'includes/db_connect.php';
// Enforce user must be logged in as a Student
check_login('Student'); 

$user_id = $_SESSION['user_id'];

// Fetch current user details for the 'posts' view
$user_contact = [];
try {
    // NOTE: Requires 'email' and 'phone_number' columns in the users table.
    $stmt = $db->prepare("SELECT email, phone_number, section_name FROM users WHERE user_id = :id");
    $stmt->bindParam(':id', $user_id);
    $stmt->execute();
    $user_contact = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // Handle error
    $user_contact = ['email' => 'DB Error', 'phone_number' => 'DB Error', 'section_name' => 'N/A'];
}
$user_email = $user_contact['email'] ?? 'N/A';
$user_phone = $user_contact['phone_number'] ?? 'N/A';
$user_section_name = $user_contact['section_name'] ?? 'N/A'; // <--- NEW: FETCH SECTION NAME


// ADDED: Notification Count Logic for consistent header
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
// END ADDED Notification Count Logic


// --- Functions to get user-specific data ---

function get_user_posts($db, $user_id) {
    // Requires section_name on users table
    $stmt = $db->prepare("
        SELECT 
            i.item_id, i.name, i.description, i.image_url, i.last_known_location, i.item_status, i.verification_status,
            DATE_FORMAT(i.date_reported, '%d-%m-%Y') AS date_reported_formatted, 
            c.name AS category,
            u.section_name AS reporter_section_name /* <--- NEW: Get Poster's Section Name */
        FROM items i
        JOIN categories c ON i.category_id = c.category_id
        JOIN users u ON i.reported_by_user_id = u.user_id
        WHERE i.reported_by_user_id = :user_id
        ORDER BY i.date_reported DESC
    ");
    $stmt->bindParam(':user_id', $user_id);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}


function get_user_claims($db, $user_id) {
    $stmt = $db->prepare("
        SELECT 
            c.claim_id, c.claim_status, c.claim_date,
            i.item_id, i.name AS item_name, i.item_status AS item_found_status, i.image_url, 
            i.last_known_location,
            c.proof_description, c.proof_photo_url, c.claimer_full_name,
            u.email AS claimant_email,          
            u.phone_number AS claimant_phone,    
            u.section_name AS claimant_section_name, /* <--- NEW: Get Claimant's Section Name */
            co.course_code AS claimer_course_section 
        FROM claims c
        JOIN items i ON c.item_id = i.item_id
        JOIN users u ON c.claimed_by_user_id = u.user_id 
        LEFT JOIN courses co ON u.course_id = co.course_id 
        WHERE c.claimed_by_user_id = :user_id
        ORDER BY c.claim_date DESC
    ");
    $stmt->bindParam(':user_id', $user_id);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}


// --- Fetch data and set tab logic ---
$user_posts = get_user_posts($db, $user_id);
$user_claims = get_user_claims($db, $user_id);

// Logic for Tab Switching
$active_tab = isset($_GET['view']) && $_GET['view'] === 'claims' ? 'claims' : 'posts';
$display_list = ($active_tab === 'posts') ? $user_posts : $user_claims;

// Function to map status to CSS class
function get_status_tag_class($status_value) {
    $status = strtolower($status_value);
    switch ($status) {
        case 'pending': return 'tag-pending';
        case 'approved':
        case 'verified':
        case 'resolved': return 'tag-approved';
        case 'under review': return 'tag-under-review';
        case 'rejected': return 'tag-lost-indicator'; // Red color for rejection
        default: return 'tag-under-review';
    }
}

// Prepare data for JavaScript
$user_posts_json = json_encode($user_posts);
$user_claims_json = json_encode($user_claims);
$user_course_code = get_user_course_code($db);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FindMe@CCIS - My Activity</title>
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
            <a href="student-settings.php" style="color: white; margin-right: 5px;">
                <i class="fas fa-cog"></i>
            </a>
            <i class="fas fa-user-circle"></i>
            <span><?php echo $_SESSION['user_name'] ?? 'Student'; ?></span>
        </div>
    </header>

    <div class="main-content-wrapper" style="justify-content: flex-start;">
        <div class="my-activity-container">
            
            <a href="student-dashboard.php" class="back-link" style="margin-bottom: 25px; display: inline-flex;">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>

            <div class="page-header-text">
                <h2>MY POSTS & CLAIMS</h2>
                <p>Track your reported items and claim requests</p>
            </div>

            <div class="tab-navigation">
                <a href="?view=posts" class="tab-button <?php echo ($active_tab === 'posts' ? 'active' : ''); ?>">Posts (<?php echo count($user_posts); ?>)</a>
                <a href="?view=claims" class="tab-button <?php echo ($active_tab === 'claims' ? 'active' : ''); ?>">Claims (<?php echo count($user_claims); ?>)</a>
            </div>

            <div class="activity-list">
                
                <?php if (empty($display_list)): ?>
                    <p style="text-align: center; margin-top: 50px;">
                        You have no <?php echo $active_tab; ?> to display yet.
                    </p>
                <?php else: ?>
                
                    <?php foreach ($display_list as $item): ?>
                    
                    <div class="activity-item-card">
                        <div class="activity-item-info">
                            <div class="activity-item-image-box">
                                <img src="<?php echo htmlspecialchars($item['image_url'] ?? 'placeholder_default.png'); ?>" alt="<?php echo htmlspecialchars($item['name'] ?? $item['item_name']); ?>">
                            </div>
                            <div class="activity-item-details">
                                <h4><?php echo htmlspecialchars($item['name'] ?? $item['item_name']); ?></h4>
                                
                                <?php if ($active_tab === 'posts'): ?>
                                    <p><?php echo htmlspecialchars($item['category'] ?? 'N/A'); ?></p>
                                    <p><?php echo htmlspecialchars(substr($item['description'], 0, 30) . '...'); ?></p>
                                    <div class="activity-item-meta">
                                        <span><i class="fas fa-calendar-alt"></i> <?php echo htmlspecialchars($item['date_reported_formatted']); ?></span>
                                        <span><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($item['last_known_location']); ?></span>
                                    </div>
                                <?php else: ?>
                                    <p>Item: <?php echo htmlspecialchars($item['item_name']); ?></p>
                                    <p>Claimant Info: <?php echo htmlspecialchars($item['claimer_full_name']); ?> (<?php echo htmlspecialchars($item['claimer_course_section']); ?>)</p>
                                    <div class="activity-item-meta">
                                        <span><i class="fas fa-calendar-alt"></i> Claimed: <?php echo htmlspecialchars(date('d-m-Y', strtotime($item['claim_date']))); ?></span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="activity-actions">
                            <?php if ($active_tab === 'posts'): 
                                // POSTS ACTIONS/STATUS
                                $status = $item['verification_status'];
                                $tag_class = get_status_tag_class($status);
                            ?>
                                <span class="status-label <?php echo $tag_class; ?>"><?php echo htmlspecialchars($status); ?></span>
                                <button class="btn-view-details" onclick="showDetailsModal(<?php echo $item['item_id']; ?>, 'posts')" style="margin-top: 5px;">View Details</button>
                                
                                <?php if ($status === 'Pending'): ?>
                                    <button class="btn-reject" style="background-color: #888; color: white; margin-top: 5px;" 
                                            onclick="showCancelConfirmation(<?php echo $item['item_id']; ?>, '<?php echo htmlspecialchars($item['name']); ?>')">
                                        <i class="fas fa-times-circle"></i> Cancel Post
                                    </button>
                                <?php endif; ?>
                                
                            <?php else: 
                                $claim_status = $item['claim_status'];
                                $item_status = $item['item_found_status'];
                                $claim_tag = get_status_tag_class($claim_status);
                                $item_tag = strtolower($item_status) == 'lost' ? 'tag-lost-indicator' : 'tag-found-indicator';
                            ?>
                                <span class="status-label <?php echo $claim_tag; ?>"><?php echo htmlspecialchars($claim_status); ?></span>
                                <span class="status-label <?php echo $item_tag; ?>" style="min-width: unset;"><?php echo htmlspecialchars($item_status); ?></span>
                                <button class="btn-view-details" onclick="showDetailsModal(<?php echo $item['claim_id']; ?>, 'claims')" style="margin-top: 5px;">View Details</button>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <footer class="footer">
        Lost and Found Management System 2025.
    </footer>

    <div id="detailsModal" class="modal-backdrop">
        <div class="modal-content modal-details" style="max-width: 500px;">
            <div class="details-header">
                <h3 id="modal-title">Post Details</h3>
                <i class="fas fa-times" style="cursor: pointer;" onclick="closeModal('detailsModal')"></i>
            </div>
            <div id="modal-details-body">
                <p>Loading details...</p>
            </div>
        </div>
    </div>
    <div id="cancelConfirmationModal" class="modal-backdrop modal-confirmation">
        <div class="modal-content" style="max-width: 350px;">
            <i class="fas fa-times" style="position: absolute; top: 15px; right: 15px; cursor: pointer;" onclick="closeModal('cancelConfirmationModal')"></i>
            <h3>Cancel Post</h3>
            <p id="cancel-confirm-text">Are you sure you want to cancel this post? This cannot be undone.</p>
            <div class="modal-actions" style="justify-content: center;">
                <button class="btn-reject" onclick="processCancel()" style="background-color: var(--color-red); color: white;">Yes, Cancel</button>
                <button class="btn-modal-exit" onclick="closeModal('cancelConfirmationModal')">Keep Post</button>
            </div>
            <input type="hidden" id="cancel-item-id">
        </div>
    </div>
    <script>
        // Data passed from PHP for quick access
        const postsData = <?php echo $user_posts_json; ?>;
        const claimsData = <?php echo $user_claims_json; ?>;
        
        // Data passed from PHP for current user's contact info
        const currentEmail = '<?php echo htmlspecialchars($user_email); ?>';
        const currentPhone = '<?php echo htmlspecialchars($user_phone); ?>';
        const currentCourseCode = '<?php echo htmlspecialchars($user_course_code); ?>';
        const currentSectionName = '<?php echo htmlspecialchars($user_section_name); ?>';

        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }

        /**
         * Finds item/claim data by ID and type.
         */
        function getDataById(id, type) {
            if (type === 'posts') {
                return postsData.find(item => String(item.item_id) === String(id));
            } else if (type === 'claims') {
                return claimsData.find(item => String(item.claim_id) === String(id));
            }
            return null;
        }

        /**
         * Populates and displays the generic details modal.
         */
        function showDetailsModal(id, type) {
            const data = getDataById(id, type);
            const body = document.getElementById('modal-details-body');
            const modalTitle = document.getElementById('modal-title');
            
            if (!data) {
                body.innerHTML = '<p>Details not found for this entry.</p>';
                document.getElementById('detailsModal').style.display = 'flex';
                return;
            }
            
            // Set Modal Title based on type
            modalTitle.textContent = type === 'posts' ? 'Item Report Details' : 'Claim Request Details';
            
            let contentHtml;

            if (type === 'posts') {
                // Formatting content for POSTS (Reported Items)
                // Use current user's course and section data
                contentHtml = `
                    <div class="details-image" style="height: auto;">
                        <img src="${data.image_url}" alt="${data.name}" style="max-height: 250px; width: auto;">
                    </div>
                    <div class="details-content">
                        <h4 style="font-size: 1.3em;">${data.name}</h4>
                        <div class="detail-row"><i class="fas fa-folder"></i><span>Category: ${data.category}</span></div>
                        <div class="detail-row"><i class="fas fa-calendar-alt"></i><span>Reported: ${data.date_reported_formatted}</span></div>
                        <div class="detail-row"><i class="fas fa-map-marker-alt"></i><span>Location: ${data.last_known_location}</span></div>
                        <div class="detail-row"><i class="fas fa-eye"></i><span>Status: <strong>${data.verification_status}</strong></span></div>
                        
                        <div style="margin-top: 15px; border-top: 1px solid #eee; padding-top: 10px;">
                            <p style="font-weight: bold; margin-bottom: 5px;">Description:</p>
                            <span>${data.description}</span>
                        </div>

                        <div style="margin-top: 15px; border-top: 1px solid #eee; padding-top: 10px;">
                            <p style="font-weight: bold; margin-bottom: 5px;">Your Contact Info</p>
                            <div class="detail-row"><span>Course: ${currentCourseCode}</span></div>
                            <div class="detail-row"><span>Year/Section: ${currentSectionName}</span></div>
                            <div class="detail-row" style="margin-top: 5px;"><i class="fas fa-envelope"></i><span>Email: ${currentEmail}</span></div>
                            <div class="detail-row"><i class="fas fa-phone"></i><span>Phone: ${currentPhone}</span></div>
                        </div>
                    </div>
                `;
            } else {
                // Formatting content for CLAIMS (Claim Requests)
                // Claim data already includes email/phone/section_name
                contentHtml = `
                    <div class="details-image" style="height: auto;">
                        <img src="${data.image_url}" alt="${data.item_name}" style="max-height: 250px; width: auto;">
                    </div>
                    <div class="details-content">
                        <h4 style="font-size: 1.3em;">Claim for: ${data.item_name}</h4>
                        <div class="detail-row"><i class="fas fa-eye"></i><span>Claim Status: <strong>${data.claim_status}</strong></span></div>
                        <div style="margin-top: 15px; border-top: 1px solid #eee; padding-top: 10px;">
                            <p style="font-weight: bold; margin-bottom: 5px;">Your Claimant Information</p>
                            <div class="detail-row">Name: <strong>${data.claimer_full_name}</strong></div>
                            <div class="detail-row">Course: ${data.claimer_course_section}</div>
                            <div class="detail-row">Year/Section: ${data.claimant_section_name}</div>
                            
                            <div class="detail-row" style="margin-top: 5px;"><i class="fas fa-envelope"></i><span>Email: ${data.claimant_email}</span></div>
                            <div class="detail-row"><i class="fas fa-phone"></i><span>Phone: ${data.claimant_phone}</span></div>
                        </div>

                        <div style="margin-top: 15px; border-top: 1px solid #eee; padding-top: 10px;">
                            <p style="font-weight: bold; margin-bottom: 5px;">Proof of Ownership</p>
                            <p>${data.proof_description}</p>
                            <a href="${data.proof_photo_url}" target="_blank" style="color: var(--color-blue-dark); text-decoration: underline; font-size: 0.9em; display: ${data.proof_photo_url ? 'block' : 'none'};">View Proof Photo</a>
                        </div>
                    </div>
                `;
            }

            body.innerHTML = contentHtml;
            document.getElementById('detailsModal').style.display = 'flex';
        }
        
        // --- Notification Logic (REMAINS THE SAME) ---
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
                let statusColorClass = ''; 
                let dateDisplay = '';

                if (notif.type === 'POST_STATUS') {
                    title = `Post ${status === 'approved' ? 'Approved' : 'Rejected'}`;
                    description = `Report for '${notif.item_name}' has been ${status}.`;
                } else {
                    title = `Claim ${status === 'resolved' ? 'Resolved' : status === 'verified' ? 'Approved' : 'Rejected'}`;
                    description = `Claim on '${notif.item_name}' has been processed as ${status}.`;
                }
                
                if (isRejected) {
                    statusColorClass = 'var(--color-red)';
                } else if (isApproved) {
                    statusColorClass = 'var(--color-green-button-dark)'; 
                } else {
                    statusColorClass = 'var(--color-text-dark)';
                }

                if (notif.date) {
                    const dateObj = new Date(notif.date.replace(' ', 'T'));
                    dateDisplay = `${dateObj.getFullYear()}-${String(dateObj.getMonth() + 1).padStart(2, '0')}-${String(dateObj.getDate()).padStart(2, '0')} ${String(dateObj.getHours()).padStart(2, '0')}:${String(dateObj.getMinutes()).padStart(2, '0')}:${String(dateObj.getSeconds()).padStart(2, '0')}`;
                }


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

        document.addEventListener('click', function(event) {
            const container = document.getElementById('notificationBellContainer');
            const dropdown = document.getElementById('notificationDropdown');
            
            if (container && dropdown && !container.contains(event.target) && dropdown.style.display === 'block') {
                dropdown.style.display = 'none';
            }
        });
        // --- END NOTIFICATION LOGIC ---

        // Inside the <script> block in my-posts-claims.php

        function showCancelConfirmation(id, name) {
            document.getElementById('cancel-item-id').value = id;
            document.getElementById('cancel-confirm-text').innerHTML = `Are you sure you want to cancel the post for <strong>${name}</strong>? This will permanently remove it from public view.`;
            document.getElementById('cancelConfirmationModal').style.display = 'flex';
        }

        async function processCancel() {
            let itemId = document.getElementById('cancel-item-id').value;

            closeModal('cancelConfirmationModal');
            
            try {
                const response = await fetch('api/cancel_post.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({ item_id: itemId })
                });

                const result = await response.json();
                
                if (result.success) {
                    alert(result.message);
                    window.location.reload(); 
                } else {
                    alert(`Cancellation failed: ${result.message}`);
                }
            } catch (error) {
                alert(`Network error during cancellation: ${error.message}`);
            }
        }

        // ... (Rest of the script remains the same)
    </script>
</body>
</html>