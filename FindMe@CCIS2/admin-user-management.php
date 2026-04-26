<?php
require_once dirname(__FILE__) . '/includes/db_connect.php';
// check_login('Admin'); 

// Check for show archived parameter
$show_archived = isset($_GET['show']) && $_GET['show'] === 'all';

// Function to fetch users based on mode
function get_all_users($db, $show_archived) {
    
    // Base WHERE clause: only include students
    $where_clause = "WHERE u.user_role = 'Student'";
    
    // Conditionally add the 'Active' filter
    if (!$show_archived) {
         $where_clause .= " AND u.user_status = 'Active'"; 
    }

    $stmt = $db->query("
        SELECT 
            u.user_id AS id, 
            u.full_name, 
            co.course_code AS course_code, 
            u.student_id,
            u.email,            
            u.phone_number,     
            u.section_name,
            u.user_status       /* Fetch status to display it */
        FROM users u
        LEFT JOIN courses co ON u.course_id = co.course_id 
        {$where_clause}
        ORDER BY u.full_name ASC
    ");
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$system_users = get_all_users($db, $show_archived);
$user_count = count($system_users);

// Pass all user data to JS for quick modal population
$system_users_json = json_encode($system_users);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - User Management</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>

    <div class="main-content-wrapper">
        <div class="admin-list-container">
            
            <a href="admin-dashboard.php" class="back-link" style="margin-bottom: 25px; display: inline-flex;">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>

            <div class="page-header-text" style="margin-bottom: 10px;">
                <h2>USER MANAGEMENT</h2>
                <p>Manage system users. (<?php echo $show_archived ? 'Showing All Users' : 'Showing Active Users Only'; ?>)</p>
            </div>
            
            <div class="user-management-controls" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px;">
                <div class="user-count-tag"><?php echo $user_count; ?> Users</div>
                
                <div style="display: flex; gap: 15px; align-items: center;">
                    <?php if ($show_archived): ?>
                        <a href="admin-user-management.php" class="btn-view-details" style="text-decoration: none; padding: 8px 15px;">
                             <i class="fas fa-eye-slash"></i> Hide Archived
                        </a>
                    <?php else: ?>
                        <a href="admin-user-management.php?show=all" class="btn-view-details" style="text-decoration: none; padding: 8px 15px;">
                             <i class="fas fa-box-archive"></i> View Archived Users
                        </a>
                    <?php endif; ?>
                    <div class="search-box" style="position: relative;">
                         <input type="text" placeholder="Search User" style="padding: 8px 15px; border-radius: 20px; border: 1px solid #ccc; width: 200px;">
                    </div>
                </div>
            </div>


            <?php if ($user_count === 0): ?>
                <p style="text-align: center; margin-top: 20px; color: #666;">No users found.</p>
            <?php else: ?>
                <?php foreach ($system_users as $user): 
                    $is_archived = ($user['user_status'] === 'Archived');
                    $status_color = $is_archived ? 'color: var(--color-red); font-weight: bold;' : '';
                ?>
                <div class="user-card" style="<?php echo $is_archived ? 'opacity: 0.6; border: 1px dashed #cc0000;' : ''; ?>">
                    <div class="user-info">
                        <div class="user-icon-box">
                            <i class="fas fa-user-circle" style="<?php echo $status_color; ?>"></i>
                        </div>
                        <div class="user-details-text">
                            <h4 style="<?php echo $status_color; ?>"><?php echo htmlspecialchars($user['full_name']); ?> <?php echo $is_archived ? '(ARCHIVED)' : ''; ?></h4>
                            <p>Course: <?php echo htmlspecialchars($user['course_code'] ?? 'N/A'); ?></p> 
                            <p>Student ID: <strong><?php echo htmlspecialchars($user['student_id']); ?></strong></p>
                        </div>
                    </div>
                    
                    <div class="user-actions" style="flex-direction: row; gap: 10px;">
                         <button class="btn-view-details" style="width: 100px; padding: 5px 10px;" onclick="showUserInfoModal(<?php echo $user['id']; ?>)">View Info</button>

                        <button class="btn-delete-user" onclick="showDeleteConfirmation(<?php echo $user['id']; ?>, '<?php echo htmlspecialchars($user['full_name']); ?>', <?php echo $is_archived ? 'true' : 'false'; ?>)" 
                            style="<?php echo $is_archived ? 'color: #444; cursor: default; opacity: 0.5;' : ''; ?>" 
                            <?php echo $is_archived ? 'disabled' : ''; ?>>
                            <i class="fas fa-trash-alt"></i>
                        </button>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <div id="deleteConfirmationModal" class="modal-backdrop modal-confirmation">
        <div class="modal-content" style="max-width: 350px;">
            <i class="fas fa-times" style="position: absolute; top: 15px; right: 15px; cursor: pointer;" onclick="closeModal('deleteConfirmationModal')"></i>
            <h3>Confirmation</h3>
            <p id="delete-confirm-text">Are you sure you want to delete this user?</p>
            <div class="modal-actions" style="justify-content: center;">
                <button class="btn-delete-final" onclick="processDelete()">Archive</button>
                <button class="btn-modal-exit" onclick="closeModal('deleteConfirmationModal')">Cancel</button>
            </div>
            <input type="hidden" id="delete-user-id">
        </div>
    </div>

    <div id="userInfoModal" class="modal-backdrop">
        <div class="modal-content modal-details" style="max-width: 450px;">
            <div class="details-header">
                <h3>User Information</h3>
                <i class="fas fa-times" style="cursor: pointer;" onclick="closeModal('userInfoModal')"></i>
            </div>
            <div id="user-details-body">
                <p>Loading user details...</p>
            </div>
        </div>
    </div>


    <script>
        const systemUsersData = <?php echo $system_users_json; ?>;
        
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }
        
        function getUserDetailsById(id) {
             return systemUsersData.find(user => String(user.id) === String(id));
        }

        // --- User Archive Logic ---
        function showDeleteConfirmation(id, name, isArchived) {
            if (isArchived) {
                alert(`Cannot archive ${name}. The account is already disabled.`);
                return;
            }
            document.getElementById('delete-user-id').value = id;
            document.getElementById('delete-confirm-text').innerHTML = `Are you sure you want to archive (disable) this user? Their reports and claims will be preserved. (${name})`;
            document.getElementById('deleteConfirmationModal').style.display = 'flex';
        }

        async function processDelete() {
            let userId = document.getElementById('delete-user-id').value;

            closeModal('deleteConfirmationModal');
            
            try {
                const response = await fetch('api/user_action.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json' 
                    },
                    body: JSON.stringify({
                        id: userId,
                        action: 'delete'
                    })
                });

                const result = await response.json();
                
                if (result.success) {
                    alert(`User ID ${userId} successfully archived.`);
                    window.location.reload(); 
                } else {
                    alert(`Error archiving user: ${result.message}`);
                    window.location.reload(); 
                }
                
            } catch (error) {
                alert(`Network error during archiving: ${error.message}`);
                window.location.reload(); 
            }
        }
        
        // --- View User Info Logic ---
        function showUserInfoModal(id) {
            const user = getUserDetailsById(id);
            const body = document.getElementById('user-details-body');

            if (!user) {
                body.innerHTML = '<p>User details not found.</p>';
                document.getElementById('userInfoModal').style.display = 'flex';
                return;
            }
            
            // Determine status display
            const statusTag = user.user_status === 'Archived' ? 
                              '<span style="color: #cc0000; font-weight: bold;">(ARCHIVED - Cannot Login)</span>' : 
                              '<span style="color: var(--color-green-button-dark); font-weight: bold;">(ACTIVE)</span>';

            // Populate the modal content with all user details
            body.innerHTML = `
                <div class="details-content" style="padding-top: 15px;">
                    <h4 style="font-size: 1.3em;">${user.full_name} ${statusTag}</h4>
                    <div class="detail-row"><i class="fas fa-id-card"></i><span>Student ID: <strong>${user.student_id}</strong></span></div>
                    
                    <h4 style="margin-top: 15px; border-top: 1px solid #eee; padding-top: 10px;">Academic Details</h4>
                    <div class="detail-row"><span>Course: ${user.course_code ?? 'N/A'}</span></div>
                    <div class="detail-row"><span>Year/Section: ${user.section_name ?? 'N/A'}</span></div>
                    
                    <h4 style="margin-top: 15px; border-top: 1px solid #eee; padding-top: 10px;">Contact Information</h4>
                    <div class="detail-row"><i class="fas fa-envelope"></i><span>Email: ${user.email ?? 'N/A'}</span></div>
                    <div class="detail-row"><i class="fas fa-phone"></i><span>Phone: ${user.phone_number ?? 'N/A'}</span></div>
                </div>
            `;

            document.getElementById('userInfoModal').style.display = 'flex';
        }
    </script>
</body>
</html>