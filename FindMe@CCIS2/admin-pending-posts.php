<?php
require_once dirname(__FILE__) . '/includes/db_connect.php'; 
// check_login('Admin'); 

// 1. Function to get pending items
function get_pending_posts($db) {
    $stmt = $db->query("
        SELECT 
            i.item_id, i.name, LEFT(i.description, 30) AS description_snippet, i.description AS full_description,
            i.image_url, i.item_status, 
            DATE_FORMAT(i.date_reported, '%d-%m-%Y') AS date_reported_formatted, 
            i.last_known_location AS location, 
            u.full_name AS reporter_name, 
            u.phone_number AS reporter_phone,       /* <--- ADDED */
            u.email AS reporter_email,              /* <--- ADDED */
            co.course_code AS reporter_details,  
            c.name AS category
        FROM items i
        JOIN users u ON i.reported_by_user_id = u.user_id
        JOIN categories c ON i.category_id = c.category_id
        LEFT JOIN courses co ON u.course_id = co.course_id 
        WHERE i.verification_status = 'Pending'
        ORDER BY i.date_reported ASC
    ");
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$pending_posts = get_pending_posts($db);
$pending_count = count($pending_posts);

// Pass all details to JS for quick modal population without extra AJAX calls
$pending_posts_json = json_encode($pending_posts);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Pending Posts</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>

    <!-- CUSTOM HEADER -->
    <header class="navbar">
        <div class="logo-area">
            <img src="img/logo.png" alt="FindMe@CCIS Logo" class="logo-image">
            <div class="logo-text">
                <h1>FindMe@CCIS</h1>
                <h3>Lost and Found Management System</h3>
            </div>
        </div>
        <div class="user-area">
            <i class="fas fa-cog"></i>
            <i class="fas fa-user-circle"></i>
            <span>Admin User</span> 
        </div>
    </header>

    <!-- MAIN CONTENT WRAPPER -->
    <div class="main-content-wrapper">
        <div class="admin-list-container">
            
            <a href="admin-dashboard.php" class="back-link" style="margin-bottom: 10px; display: inline-flex;">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>

            <div class="page-header-text">
                <h2>PENDING POSTS</h2>
                <p>Review and approve/reject pending item reports.</p>
            </div>


            <!-- ADMIN ITEM LIST (PHP LOOP) -->
            <?php if ($pending_count === 0): ?>
                <p style="text-align: center; margin-top: 20px; color: #666;">No pending posts to review.</p>
            <?php else: ?>
                <?php foreach ($pending_posts as $post): 
                    $status_tag_class = strtolower($post['item_status']) == 'lost' ? 'tag-lost' : 'tag-found';
                ?>
                <div class="admin-item-card">
                    <div class="admin-item-details">
                        <div class="item-image-box">
                            <img src="<?php echo htmlspecialchars($post['image_url']); ?>" alt="<?php echo htmlspecialchars($post['name']); ?>">
                        </div>
                        <div class="item-details">
                            <h4><?php echo htmlspecialchars($post['name']); ?></h4>
                            <p><?php echo htmlspecialchars($post['category']); ?></p>
                            <p><?php echo htmlspecialchars($post['description_snippet']); ?></p>
                            <div class="item-meta">
                                <span><i class="fas fa-calendar-alt"></i> <?php echo htmlspecialchars($post['date_reported_formatted']); ?></span>
                                <span><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($post['location']); ?></span>
                            </div>
                            <p style="font-size: 0.9em; margin-top: 8px;">
                                Reported by: <strong><?php echo htmlspecialchars($post['reporter_name']); ?></strong> (<?php echo htmlspecialchars($post['reporter_details']); ?>)
                            </p>
                        </div>
                    </div>

                    <div class="admin-actions">
                        <span class="status-tag <?php echo $status_tag_class; ?>" style="min-width: 80px;"><?php echo htmlspecialchars($post['item_status']); ?></span>
                        
                        <!-- Buttons call JS functions with the dynamic Post ID -->
                        <button class="btn-view-details" onclick="showPostDetailsModal(<?php echo $post['item_id']; ?>)">View Details</button>
                        <button class="btn-approve" onclick="showApproveModal(<?php echo $post['item_id']; ?>, '<?php echo htmlspecialchars($post['name']); ?>')"><i class="fas fa-check"></i> Approved</button>
                        <button class="btn-reject" onclick="showRejectModal(<?php echo $post['item_id']; ?>, '<?php echo htmlspecialchars($post['name']); ?>')"><i class="fas fa-times"></i> Reject</button>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- FOOTER -->
    <footer class="footer">
        Lost and Found Management System 2025.
    </footer>

    <!-- MODALS AND JS -->
    <div id="postDetailsModal" class="modal-backdrop">
        <div class="modal-content modal-details">
            <div class="details-header">
                <h3>Post Details</h3>
                <i class="fas fa-times" style="cursor: pointer;" onclick="closeModal('postDetailsModal')"></i>
            </div>
            <div id="details-body">
                <p>Loading details...</p>
            </div>
        </div>
    </div>
    <div id="approveModal" class="modal-backdrop modal-confirmation">
        <div class="modal-content" style="max-width: 350px;">
            <i class="fas fa-times" style="position: absolute; top: 15px; right: 15px; cursor: pointer;" onclick="closeModal('approveModal')"></i>
            <h3>Confirmation</h3>
            <p id="approve-confirm-text">Are you sure you want to approve this post: "Item Name"?</p>
            <div class="modal-actions" style="justify-content: center;">
                <button class="btn-modal-ok" onclick="processAction('approve')">OK</button>
                <button class="btn-modal-exit" onclick="closeModal('approveModal')">Exit</button>
            </div>
            <input type="hidden" id="approve-post-id">
        </div>
    </div>
    <div id="rejectModal" class="modal-backdrop modal-confirmation modal-rejection-reason">
        <div class="modal-content" style="max-width: 400px;">
            <i class="fas fa-times" style="position: absolute; top: 15px; right: 15px; cursor: pointer;" onclick="closeModal('rejectModal')"></i>
            <h3>Confirmation</h3>
            <p id="reject-confirm-text">Are you sure you want to reject this post: "Item Name"?</p>
            
            <label for="rejection-reason" style="font-weight: bold;">Rejection Reason</label>
            <input type="text" id="rejection-reason" placeholder="Enter reason here" required>

            <div class="modal-actions" style="justify-content: center;">
                <button class="btn-modal-ok" onclick="processAction('reject')">OK</button>
                <button class="btn-modal-exit" onclick="closeModal('rejectModal')">Exit</button>
            </div>
            <input type="hidden" id="reject-post-id">
        </div>
    </div>

    <script>
        // Data is passed from PHP for fast modal population
        const pendingPostsData = <?php echo $pending_posts_json; ?>;
        
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }

        // --- Modals for Approve/Reject ---
        
        function showApproveModal(id, name) {
            document.getElementById('approve-post-id').value = id;
            document.getElementById('approve-confirm-text').innerHTML = `Are you sure you want to approve this post: "<strong>${name}</strong>"?`;
            document.getElementById('approveModal').style.display = 'flex';
        }

        function showRejectModal(id, name) {
            document.getElementById('reject-post-id').value = id;
            document.getElementById('reject-confirm-text').innerHTML = `Are you sure you want to reject this post: "<strong>${name}</strong>"?`;
            document.getElementById('rejection-reason').value = ''; 
            document.getElementById('rejectModal').style.display = 'flex';
        }

        // --- Post Details Modal (Uses local array for fast display) ---

        function showPostDetailsModal(id) {
            const post = pendingPostsData.find(p => p.item_id === id);
            const body = document.getElementById('details-body');
            
            if (!post) {
                body.innerHTML = '<p>Item details not found.</p>';
                document.getElementById('postDetailsModal').style.display = 'flex';
                return;
            }

            // Populate the modal content with dynamic data
                    body.innerHTML = `
            <div class="details-image" style="height: auto;">
                <img src="${post.image_url}" alt="${post.name}" style="max-height: 250px;">
            </div>
            <div class="details-content" style="padding-top: 15px;">
                <h4 style="font-size: 1.3em;">${post.name}</h4>
                <div class="detail-row"><i class="fas fa-folder"></i><span>Category: ${post.category}</span></div>
                <div class="detail-row"><i class="fas fa-calendar-alt"></i><span>Reported: ${post.date_reported_formatted}</span></div>
                <div class="detail-row"><i class="fas fa-map-marker-alt"></i><span>Location: ${post.location}</span></div>
                <div style="margin-top: 15px; border-top: 1px solid #eee; padding-top: 10px;">
                    <p style="font-weight: bold; margin-bottom: 5px;">Description:</p>
                    <span>${post.full_description}</span>
                </div>
                
                <div style="margin-top: 15px; border-top: 1px solid #eee; padding-top: 10px;">
                    <p style="font-weight: bold; margin-bottom: 5px;">Reported By:</p>
                    <span>${post.reporter_name} (${post.reporter_details})</span>
                    <div class="detail-row" style="margin-top: 5px;"><i class="fas fa-envelope"></i><span>Email: ${post.reporter_email}</span></div>
                    <div class="detail-row"><i class="fas fa-phone"></i><span>Phone: ${post.reporter_phone}</span></div>
                </div>
                
            </div>
        `;
            document.getElementById('postDetailsModal').style.display = 'flex';
        }


        // --- Final Action Processor (AJAX implementation) ---

        async function processAction(actionType) {
            let postId = (actionType === 'approve') ? 
                document.getElementById('approve-post-id').value : 
                document.getElementById('reject-post-id').value;
                
            let reason = (actionType === 'reject') ? document.getElementById('rejection-reason').value : '';

            if (actionType === 'reject' && !reason) {
                alert('Please enter a rejection reason.'); 
                return;
            }
            
            // Show a temporary visual indication that processing is happening
            const modalId = (actionType === 'approve') ? 'approveModal' : 'rejectModal';
            const actionButton = document.querySelector(`#${modalId} .btn-modal-ok`);
            actionButton.textContent = 'Processing...';
            actionButton.disabled = true;


            try {
                const response = await fetch('api/post_action.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({
                        id: postId,
                        action: actionType,
                        reason: reason
                    })
                });

                const result = await response.json();
                
                if (result.success) {
                    alert(`Success: Post ${postId} has been ${actionType}d.`);
                    // CRITICAL: Reload the page to remove the item from the pending list
                    window.location.reload(); 
                } else {
                    alert(`Error processing post: ${result.message}`);
                    actionButton.textContent = 'OK';
                    actionButton.disabled = false;
                }
                
            } catch (error) {
                alert(`Network error during action: ${error.message}`);
                window.location.reload(); 
            }
        }
    </script>
</body>
</html>