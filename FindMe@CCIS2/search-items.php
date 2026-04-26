<?php
require_once 'includes/db_connect.php';
// Enforce user must be logged in as a Student
check_login('Student');

// Get current user ID from session
$user_id = $_SESSION['user_id'] ?? null;
if (!$user_id) {
    // If user_id is somehow missing, redirect to login
    header("Location: index.php");
    exit();
}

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


// --- 1. Get Search Parameters ---
$search_query = trim($_GET['q'] ?? '');
$filter_category = $_GET['category'] ?? '';
$filter_status = $_GET['status'] ?? '';

// --- 2. Build Dynamic SQL Query ---
$sql = "
    SELECT 
        i.item_id, i.name, i.description, i.image_url, 
        i.reported_by_user_id AS reporter_user_id, /* CRITICAL: Used to hide Claim button for self-posts */
        DATE_FORMAT(i.date_reported, '%d-%m-%Y') AS date_reported_formatted, 
        i.last_known_location, i.item_status, c.name AS category,
        
        -- Reporter Details ADDED:
        u.full_name AS reporter_name,
        u.email AS reporter_email,
        u.phone_number AS reporter_phone,
        u.section_name AS reporter_section_name,
        co.course_code AS reporter_course_code,

        -- Check if user has already claimed this item
        EXISTS (
            SELECT 1 FROM claims cl 
            WHERE cl.item_id = i.item_id 
            AND cl.claimed_by_user_id = :user_id
            AND cl.claim_status IN ('Pending', 'Under Review', 'Verified')
        ) AS already_claimed
    FROM items i
    JOIN categories c ON i.category_id = c.category_id
    JOIN users u ON i.reported_by_user_id = u.user_id           
    LEFT JOIN courses co ON u.course_id = co.course_id          
    WHERE i.verification_status = 'Approved'
";
$params = [':user_id' => $user_id];

// Apply search query filter
if (!empty($search_query)) {
    // Searches item name or description
    $sql .= " AND (i.name LIKE :search OR i.description LIKE :search)";
    $params[':search'] = '%' . $search_query . '%';
}

// Apply category filter
if (!empty($filter_category)) {
    $sql .= " AND c.name = :category";
    $params[':category'] = $filter_category;
}

// Apply status filter
if (!empty($filter_status)) {
    $sql .= " AND i.item_status = :status";
    $params[':status'] = $filter_status;
}

// Exclude items that the user has already claimed
$sql .= " AND NOT EXISTS (
    SELECT 1 FROM claims cl 
    WHERE cl.item_id = i.item_id 
    AND cl.claimed_by_user_id = :user_id
    AND cl.claim_status IN ('Pending', 'Under Review', 'Verified')
)";

$sql .= " ORDER BY i.date_reported DESC";

// --- 3. Execute Query ---
try {
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $items = [];
    // Database error is suppressed in the live view but logged here
    error_log("Database error in search-items.php: " . $e->getMessage());
}

// Get categories for filter dropdowns
function get_categories_for_dropdown($db) {
    // Ensure 'Other' is last
    $stmt = $db->query("
        SELECT name FROM categories 
        ORDER BY 
            CASE 
                WHEN name = 'Other' THEN 1 
                ELSE 0 
            END, 
            name
    ");
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}
$categories = get_categories_for_dropdown($db);

// Prepare the data to be used in JavaScript (for modal population)
$items_json = json_encode($items); 
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FindMe@CCIS - Search Items</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* CSS STYLES FOR ANIMATION AND NOTIFICATIONS (kept for context) */
        .item-card {
            transition: all 0.5s ease;
        }
        
        .btn-submit:disabled {
            opacity: 0.7;
            cursor: not-allowed;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .modal-success {
            animation: fadeIn 0.3s ease-out;
        }
        
        .notification-toast {
            position: fixed;
            top: 20px;
            right: 20px;
            background: #4CAF50;
            color: white;
            padding: 15px 20px;
            border-radius: 5px;
            display: flex;
            align-items: center;
            gap: 10px;
            z-index: 9999;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
            animation: slideIn 0.3s ease-out;
        }
        
        .notification-toast.error {
            background: #f44336;
        }
        
        @keyframes slideIn {
            from { transform: translateX(100%); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }
        
        .notification-toast i.fa-times {
            cursor: pointer;
            opacity: 0.8;
        }
        
        .notification-toast i.fa-times:hover {
            opacity: 1;
        }
    </style>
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
                    <div class="notification-footer">View all activity in My Posts & Claims</div>
                </div>
            </div>
            <a href="student-settings.php" style="color: white; margin-right: 5px;">
                <i class="fas fa-cog"></i>
            </a>
            <i class="fas fa-user-circle"></i>
            <span><?php echo $_SESSION['user_name'] ?? 'Student'; ?></span>
        </div>
    </header>

    <div class="main-content-wrapper">
        <div class="list-page-container">
            
            <a href="student-dashboard.php" class="back-link" style="margin-bottom: 25px; display: inline-flex;">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>

            <div class="page-header-text">
                <h2>SEARCH & ITEM LISTS</h2>
                <p>Browse and search for lost and found items.</p>
            </div>

            <form method="GET" action="search-items.php" class="filter-bar-form">
                <div class="filter-bar">
                    <div class="form-group">
                        <input type="text" name="q" placeholder="Search Items...." value="<?php echo htmlspecialchars($search_query); ?>">
                    </div>
                    <div class="form-group">
                        <select name="category" onchange="this.form.submit()">
                            <option value="" <?php echo empty($filter_category) ? 'selected' : ''; ?>>Category</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?php echo htmlspecialchars($cat); ?>" <?php echo ($filter_category === $cat) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cat); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <select name="status" onchange="this.form.submit()">
                            <option value="" <?php echo empty($filter_status) ? 'selected' : ''; ?>>Status</option>
                            <option value="Lost" <?php echo ($filter_status === 'Lost') ? 'selected' : ''; ?>>Lost</option>
                            <option value="Found" <?php echo ($filter_status === 'Found') ? 'selected' : ''; ?>>Found</option>
                        </select>
                    </div>
                    <button type="submit" style="display: none;"></button>
                </div>
            </form>

            <div class="item-list">

                <?php if (empty($items)): ?>
                    <p style="text-align: center; margin-top: 20px; color: #666;">No items matched your criteria.</p>
                <?php else: ?>
                    <?php foreach ($items as $item): 
                        $status_tag_class = strtolower($item["item_status"]) == "lost" ? "tag-lost" : "tag-found";
                        $display_status = htmlspecialchars($item["item_status"]);
                        
                        // CRITICAL FIX: Logic to hide Claim button for self-posts
                        $is_found = strtolower($item["item_status"]) == "found";
                        $is_reporter = $item['reporter_user_id'] == $user_id;
                        
                        $description_snippet = htmlspecialchars(substr($item["description"], 0, 30)) . (strlen($item["description"]) > 30 ? '...' : '');
                    ?>
                        <div class="item-card" id="item-card-<?php echo $item['item_id']; ?>">
                            <div class="item-info">
                                <div class="item-image-box">
                                    <img src="<?php echo htmlspecialchars($item["image_url"]); ?>" alt="<?php echo htmlspecialchars($item["name"]); ?>">
                                </div>
                                <div class="item-details">
                                    <h4><?php echo htmlspecialchars($item["name"]); ?></h4>
                                    <p><?php echo htmlspecialchars($item["category"]); ?></p>
                                    <p><?php echo $description_snippet; ?></p>
                                    <div class="item-meta">
                                        <span><i class="fas fa-calendar-alt"></i> <?php echo htmlspecialchars($item["date_reported_formatted"]); ?></span>
                                        <span><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($item["last_known_location"]); ?></span>
                                    </div>
                                </div>
                            </div>
                            <div class="item-actions" style="flex-direction: row; gap: 10px; align-items: center;">
                                <span class="status-tag <?php echo $status_tag_class; ?>" style="width: auto;"><?php echo $display_status; ?></span>
                                
                                <button class="btn-view-details" onclick="showItemDetailsModal(<?php echo $item['item_id']; ?>, '<?php echo $display_status; ?>')">View Details</button>
                                
                                <?php if ($is_reporter): ?>
                                    <span class="status-tag tag-lost" style="background-color: var(--color-green-button-dark); color: white; width: auto;">Your Post</span>
                                <?php else: 
                                    // Determine if Claim Button should be visible (Must be Found AND Not Reporter)
                                    $claim_btn_display = ($is_found) ? 'inline-block' : 'none'; 
                                ?>
                                    <button class="btn-claim-item" style="display: <?php echo $claim_btn_display; ?>;" 
                                        onclick="showClaimModal(<?php echo $item['item_id']; ?>, '<?php echo htmlspecialchars(addslashes($item["name"])); ?>', '<?php echo htmlspecialchars(addslashes($item["description"])); ?>')">
                                        Claim Item
                                    </button>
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


    <div id="itemDetailsModal" class="modal-backdrop">
        <div class="modal-content modal-details">
            <div class="details-header">
                <h3>Item Details</h3>
                <i class="fas fa-times" style="cursor: pointer;" onclick="closeModal('itemDetailsModal')"></i>
            </div>
            <div id="details-body">
                <p>Loading...</p>
            </div>
            <div id="claim-button-wrapper" style="text-align: center; margin-top: 20px;">
                </div>
        </div>
    </div>

    <div id="claimModal" class="modal-backdrop modal-claim-form">
        <div class="modal-content">
            <div class="details-header">
                <h3>Claim Item</h3>
                <i class="fas fa-times" style="cursor: pointer;" onclick="closeModal('claimModal')"></i>
            </div>

            <div class="claim-item-title">
                <span id="claim-item-title"></span> <span><span id="claim-item-description"></span></span>
            </div>

            <form id="claimForm">
                <input type="hidden" name="item_id" id="claim-item-id">
                <input type="hidden" name="user_id" value="<?php echo $user_id; ?>"> 
                
                <div class="claim-form-group">
                    <label for="claim-name">Full Name</label>
                    <input type="text" id="claim-name" name="claim_name" placeholder="Enter your Full Name" value="<?php echo $_SESSION['user_name'] ?? ''; ?>" required>
                </div>

                <div class="claim-form-group">
                    <label for="claim-email">E-mail</label>
                    <input type="email" id="claim-email" name="claim_email" placeholder="Enter your E-mail address" required>
                </div>

                <div class="claim-form-group">
                    <label for="claim-course">Course & Section</label>
                    <input type="text" id="claim-course" name="claim_course" placeholder="e.g., BSIT - 3A" required>
                </div>

                <div class="claim-form-group">
                    <label for="claim-proof-desc">Proof of Ownership (Description)</label>
                    <textarea id="claim-proof-desc" name="claim_proof_desc" placeholder="Describe how you can prove this item belongs to you..." required></textarea>
                </div>

                <div class="claim-form-group">
                    <label for="claim-proof-photo">Upload Proof (Photo)</label>
                    <div class="upload-box" onclick="document.getElementById('claimFile').click();" style="border: 1px dashed #ccc; padding: 20px;">
                        <i class="fas fa-cloud-upload-alt"></i>
                        <p id="upload-text" style="font-size: 0.9em;">Click to upload photo proof</p>
                        <input type="file" id="claimFile" name="claim_file" accept=".jpg, .jpeg, .png" style="display: none;">
                    </div>
                </div>

                <div class="form-actions" style="justify-content: center; margin-top: 25px;">
                    <button type="button" class="btn-submit" onclick="submitClaimForm()">Submit Claim</button>
                    <button type="button" class="btn-cancel" onclick="closeModal('claimModal')">Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <div id="claimConfirmationModal" class="modal-backdrop modal-confirmation">
        <div class="modal-content">
            <i class="fas fa-times" style="position: absolute; top: 15px; right: 15px; cursor: pointer;" onclick="closeModal('claimConfirmationModal')"></i>
            <h3>Confirmation</h3>
            <p>Are you sure with all the inputted information?</p>
            <div class="modal-actions">
                <button class="btn-modal-ok" onclick="confirmClaimSubmission()">OK</button>
                <button class="btn-modal-exit" onclick="closeModal('claimConfirmationModal')">Exit</button>
            </div>
        </div>
    </div>

    <div id="claimSuccessModal" class="modal-backdrop modal-success">
        <div class="modal-content" style="border: 3px solid #6aa84f; max-width: 300px;">
            <div class="icon-circle">
                <i class="fas fa-check"></i>
            </div>
            <p>Your Claim is under Admin's verification.</p>
        </div>
    </div>


    <script>
        // Data populated by PHP to avoid excessive mock details
        const itemData = <?php echo $items_json; ?>;
        const currentUserId = <?php echo $user_id; ?>; /* Renamed to be explicit in JS */

        function getItemDetailsById(id) {
            // Find item in the JSON data passed by PHP
            return itemData.find(item => item.item_id == id);
        }

        function showItemDetailsModal(itemId, status) {
            const item = getItemDetailsById(itemId);
            const body = document.getElementById('details-body');
            
            // Populate the modal content
            body.innerHTML = `
                <div class="details-image">
                    <img id="details-img" src="${item.image_url}" alt="${item.name}">
                </div>
                <div class="detail-tag-wrapper" style="text-align: right; margin-bottom: 15px;">
                    <span id="details-status-tag" class="status-tag ${status.toLowerCase() === 'lost' ? 'tag-lost' : 'tag-found'}" style="width: auto;">${status}</span>
                </div>
                
                <div class="details-content">
                    <h4 id="details-title">${item.name}</h4>
                    
                    <div class="detail-row">
                        <i class="fas fa-folder"></i>
                        <span id="details-category">${item.category}</span>
                    </div>
                    <div class="detail-row">
                        <i class="fas fa-calendar-alt"></i>
                        <span id="details-date">${item.date_reported_formatted}</span>
                    </div>
                    <div class="detail-row">
                        <i class="fas fa-map-marker-alt"></i>
                        <span id="details-location">${item.last_known_location}</span>
                    </div>

                    <div class="detail-desc">
                        <p style="font-weight: bold; margin-bottom: 5px;">Description</p>
                        <span id="details-description">${item.description}</span>
                    </div>
                    
                    <div style="margin-top: 15px; border-top: 1px solid #eee; padding-top: 10px;">
                        <p style="font-weight: bold; margin-bottom: 5px;">Reported By:</p>
                        <span>${item.reporter_name} (${item.reporter_course_code})</span>
                        <div class="detail-row"><span>Year/Section: ${item.reporter_section_name}</span></div>
                        <div class="detail-row" style="margin-top: 5px;"><i class="fas fa-envelope"></i><span>Email: ${item.reporter_email}</span></div>
                        <div class="detail-row"><i class="fas fa-phone"></i><span>Phone: ${item.reporter_phone}</span></div>
                    </div>
                </div>
            `;
            
            const claimWrapper = document.getElementById('claim-button-wrapper');
            claimWrapper.innerHTML = '';
            
            // If the item is 'Found' AND NOT reported by the current user, show the claim button in the modal.
            if (item.item_status === 'Found' && item.reporter_user_id != currentUserId) {
                 claimWrapper.innerHTML = `
                    <button class="btn-claim-item" style="width: 80%; max-width: 250px;" 
                        onclick="showClaimModal(${item.item_id}, '${item.name}', '${item.description}')">
                        Claim Item
                    </button>
                 `;
            }
            
            document.getElementById('itemDetailsModal').style.display = 'flex';
        }

        function showClaimModal(itemId, name, description) {
            closeModal('itemDetailsModal');
            document.getElementById('claim-item-id').value = itemId;
            document.getElementById('claim-item-title').textContent = name;
            // Clean description for display (simple method)
            const cleanDescription = description.replace(/'/g, "\\'").replace(/"/g, '\\"');
            document.getElementById('claim-item-description').textContent = cleanDescription;
            
            // Reset form fields
            document.getElementById('claim-name').value = '<?php echo $_SESSION['user_name'] ?? ''; ?>';
            document.getElementById('claim-email').value = '';
            document.getElementById('claim-course').value = '';
            document.getElementById('claim-proof-desc').value = '';
            document.getElementById('upload-text').textContent = 'Click to upload photo proof';
            document.getElementById('claimFile').value = '';
            
            document.getElementById('claimModal').style.display = 'flex';
        }

        function submitClaimForm() {
            const form = document.getElementById('claimForm');
            
            // Validate required fields
            if (!form.checkValidity()) {
                form.reportValidity();
                return;
            }
            
            // Show confirmation modal
            document.getElementById('claimConfirmationModal').style.display = 'flex';
        }

        function confirmClaimSubmission() {
            closeModal('claimConfirmationModal');
            
            const form = document.getElementById('claimForm');
            const formData = new FormData(form);
            const itemId = document.getElementById('claim-item-id').value;
            
            // Show loading state
            const submitBtn = document.querySelector('#claimModal .btn-submit');
            const originalText = submitBtn.textContent;
            submitBtn.textContent = 'Submitting...';
            submitBtn.disabled = true;
            
            // Submit via AJAX
            fetch('api/submit_claim.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Close claim modal
                    closeModal('claimModal');
                    
                    // Remove the claimed item from the view
                    removeItemFromView(itemId);
                    
                    // Show success message
                    showSuccessMessage();
                } else {
                    // Show error message
                    showNotification(data.message || 'Error submitting claim', 'error');
                    submitBtn.textContent = originalText;
                    submitBtn.disabled = false;
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showNotification('Network error. Please try again.', 'error');
                submitBtn.textContent = originalText;
                submitBtn.disabled = false;
            });
        }

        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }
        
        // Display filename when a file is selected in the claim modal
        document.getElementById('claimFile').addEventListener('change', function(e) {
            const uploadText = document.getElementById('upload-text');
            if (e.target.files.length > 0) {
                uploadText.textContent = 'File selected: ' + e.target.files[0].name;
            } else {
                uploadText.textContent = 'Click to upload photo proof';
            }
        });

        function removeItemFromView(itemId) {
            // Find and remove the item card from the DOM
            const itemCard = document.getElementById(`item-card-${itemId}`);
            if (itemCard) {
                // Animate removal
                itemCard.style.transition = 'all 0.5s';
                itemCard.style.opacity = '0';
                itemCard.style.height = '0';
                itemCard.style.margin = '0';
                itemCard.style.padding = '0';
                itemCard.style.overflow = 'hidden';
                
                // Remove from DOM after animation
                setTimeout(() => {
                    itemCard.remove();
                    
                    // Check if no items left
                    const remainingItems = document.querySelectorAll('.item-card').length;
                    if (remainingItems === 0) {
                        const itemList = document.querySelector('.item-list');
                        itemList.innerHTML = '<p style="text-align: center; margin-top: 20px; color: #666;">No items matched your criteria.</p>';
                    }
                }, 500);
            }
            
            // Also remove from itemData array
            const index = itemData.findIndex(item => item.item_id == itemId);
            if (index !== -1) {
                itemData.splice(index, 1);
            }
        }

        function showSuccessMessage() {
            const successModal = document.getElementById('claimSuccessModal');
            successModal.style.display = 'flex';
            
            setTimeout(() => {
                successModal.style.display = 'none';
            }, 3000);
        }
        
        function showNotification(message, type = 'success') {
            // Remove existing notifications
            const existingNotifications = document.querySelectorAll('.notification-toast');
            existingNotifications.forEach(notification => notification.remove());
            
            // Create notification element
            const notification = document.createElement('div');
            notification.className = `notification-toast ${type}`;
            notification.innerHTML = `
                <i class="fas ${type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'}"></i>
                <span>${message}</span>
                <i class="fas fa-times" onclick="this.parentElement.remove()"></i>
            `;
            
            document.body.appendChild(notification);
            
            // Auto remove after 5 seconds
            setTimeout(() => {
                if (notification.parentNode) {
                    notification.remove();
                }
            }, 5000);
        }

        // Check for success messages after submission (if using PHP redirect)
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('claim_status') === 'success') {
            // If coming from a redirect with success parameter, reload to update view
            window.location.href = window.location.pathname;
        }
        
        // --- Notification Logic (POPOVER) ---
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
    </script>
</body>
</html>