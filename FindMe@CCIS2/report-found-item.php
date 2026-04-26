<?php
require_once 'includes/db_connect.php';
check_login('Student'); 

$user_id = $_SESSION['user_id'];
$message = '';
$success_flag = false;
$categories = [];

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


// 1. Fetch categories for the select box
try {
    // UPDATED SQL QUERY to force 'Other' to the end of the list
    $stmt = $db->query("
        SELECT category_id, name FROM categories 
        ORDER BY 
            CASE 
                WHEN name = 'Other' THEN 1 
                ELSE 0 
            END, 
            name
    ");
    $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // Handle error gracefully
}

// 2. Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $item_name = trim($_POST['item-name']);
    $category_id = $_POST['category'];
    $description = trim($_POST['description']);
    $date_reported = $_POST['date-reported']; // dd/mm/yy format
    $location_found = trim($_POST['location-found']);
    
    $image_url = 'uploads/default_item.png'; // Default if no upload or upload fails
    
    // --- START REAL FILE UPLOAD HANDLING (FIXED LOGIC) ---
    if (isset($_FILES['fileUpload']) && $_FILES['fileUpload']['error'] === UPLOAD_ERR_OK) {
        $file_tmp_path = $_FILES['fileUpload']['tmp_name'];
        $file_name = basename($_FILES['fileUpload']['name']);
        $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        $allowed_exts = ['jpg', 'jpeg', 'png'];

        if (in_array($file_ext, $allowed_exts)) {
            // Generate unique filename and define path
            $new_file_name = uniqid('found_item_', true) . '.' . $file_ext;
            $upload_path = 'uploads/' . $new_file_name;

            if (move_uploaded_file($file_tmp_path, $upload_path)) {
                $image_url = $upload_path;
            } else {
                $message = "Error saving uploaded file. Check folder permissions.";
            }
        } else {
             $message = "Invalid file type. Only JPG and PNG are allowed.";
        }
    }
    // --- END REAL FILE UPLOAD HANDLING ---


    // Convert date from dd/mm/yy to YYYY-MM-DD for MySQL
    $date_parts = explode('/', $date_reported);
    if (count($date_parts) === 3) {
        $mysql_date = date('Y-m-d', strtotime("20{$date_parts[2]}-{$date_parts[1]}-{$date_parts[0]}"));
    } else {
        $mysql_date = date('Y-m-d'); // Default to today if format is bad
    }

    // Basic Validation
    if ($message || empty($item_name) || empty($category_id) || empty($description) || empty($date_reported) || empty($location_found)) {
         if (!$message) $message = "Please fill in all required fields.";
    } else {
        try {
            // Insert item into items table (setting item_status to Found)
            $stmt = $db->prepare("INSERT INTO items (name, category_id, description, image_url, date_reported, last_known_location, item_status, verification_status, reported_by_user_id) VALUES (:name, :cat_id, :desc, :url, :date, :loc, 'Found', 'Pending', :user_id)");
            
            $stmt->bindParam(':name', $item_name);
            $stmt->bindParam(':cat_id', $category_id);
            $stmt->bindParam(':desc', $description);
            $stmt->bindParam(':url', $image_url);
            $stmt->bindParam(':date', $mysql_date);
            $stmt->bindParam(':loc', $location_found);
            $stmt->bindParam(':user_id', $user_id);
            
            if ($stmt->execute()) {
                $message = "Your found item report has been submitted and is now pending verification.";
                $success_flag = true;
            } else {
                $message = "Failed to submit report due to a database issue.";
            }
        } catch (PDOException $e) {
            $message = "Database Error: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FindMe@CCIS - Report Found Item</title>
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
         <a href="student-dashboard.php" class="back-link">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>
                    <div class="form-header-content" style="padding-top: 50px; max-width: 600px; margin: 0 auto; width: 90%;">
                <h2>REPORT FOUND ITEM</h2>
                <p>Help us return a found item to its owner.</p>
            </div>

        <div class="report-container">


            <div class="report-form-wrapper">

            <form id="foundItemForm" method="POST" action="report-found-item.php" enctype="multipart/form-data">
                
                <div class="form-group">
                    <label>Upload Photo</label>
                    <div class="upload-box" onclick="document.getElementById('fileUpload').click();">
                        <i class="fas fa-cloud-upload-alt"></i>
                        <p id="filenameDisplay">Click to upload a photo of your lost item (JPG or PNG)</p>
                        <input type="file" id="fileUpload" name="fileUpload" accept=".jpg, .jpeg, .png" style="display: none;" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="item-name">Item Name</label>
                        <input type="text" id="item-name" name="item-name" placeholder="Name" required>
                    </div>
                    <div class="form-group">
                        <label for="category">Category</label>
                        <select id="category" name="category" required>
                            <option value="" disabled selected>Select Category</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?php echo htmlspecialchars($cat['category_id']); ?>"><?php echo htmlspecialchars($cat['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="description">Description</label>
                    <textarea id="description" name="description" placeholder="Provide detailed description of your lost item (color, brand, distinguishing marks, etc.)" style="resize: none;" required></textarea>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="date-reported">Date Found</label>
                        <div style="position: relative;">
                             <input type="text" id="date-reported" name="date-reported" placeholder="dd/mm/yy" maxlength="8" inputmode="numeric" style="padding-right: 30px;" required>
                             <i class="fas fa-calendar-alt" style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); color: #666;"></i>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="location">Location Found</label>
                        <input type="text" id="location-found" name="location-found" placeholder="Location" required>
                    </div>
                </div>
            
                <div class="form-actions">
                    <button type="submit" class="btn-submit" onclick="return showConfirmationModal()">Submit Report</button>
                    <button type="button" class="btn-cancel">Cancel</button>
                </div>
            </form>
            </div>

        </div>
        </div>
    </div>

    <footer class="footer">
        Lost and Found Management System 2025.
    </footer>

    <div id="confirmationModal" class="modal-backdrop modal-confirmation">
        <div class="modal-content">
            <i class="fas fa-times" style="position: absolute; top: 15px; right: 15px; cursor: pointer;" onclick="closeModal('confirmationModal')"></i>
            <h3>Confirmation</h3>
            <p>Are you sure with the item details?</p>
            <div class="modal-actions">
                <button class="btn-modal-ok" onclick="document.getElementById('foundItemForm').submit();">OK</button>
                <button class="btn-modal-exit" onclick="closeModal('confirmationModal')">Exit</button>
            </div>
        </div>
    </div>

    <div id="successModal" class="modal-backdrop modal-success" style="display: <?php echo $success_flag ? 'flex' : 'none'; ?>;">
        <div class="modal-content">
            <div class="icon-circle">
                <i class="fas fa-check"></i>
            </div>
            <p><?php echo $message ?: 'Your found item report has been submitted and is now pending verification.'; ?></p>
        </div>
    </div>

    <script>
        // Auto-format the Date Found input as dd/mm/yy while typing
        (function() {
            const el = document.getElementById('date-reported');
            if (!el) return;

            // helper to format digits into dd/mm/yy
            function formatDateDigits(digits) {
                if (!digits) return '';
                if (digits.length <= 2) return digits;
                if (digits.length <= 4) return digits.slice(0,2) + '/' + digits.slice(2);
                return digits.slice(0,2) + '/' + digits.slice(2,4) + '/' + digits.slice(4,6);
            }

            // on input, remove non-digits, limit to 6 digits (ddmmyy), and reformat
            el.addEventListener('input', function(e) {
                const selectionStart = el.selectionStart;
                const oldValue = el.value;
                const digits = oldValue.replace(/\D/g, '').slice(0,6);
                const formatted = formatDateDigits(digits);
                el.value = formatted;

                // attempt to keep the caret at a reasonable position
                if (selectionStart === oldValue.length) {
                    el.selectionStart = el.selectionEnd = el.value.length;
                }
            });

            // handle paste: format pasted numeric dates
            el.addEventListener('paste', function(e) {
                e.preventDefault();
                const text = (e.clipboardData || window.clipboardData).getData('text');
                const digits = text.replace(/\D/g, '').slice(0,6);
                el.value = formatDateDigits(digits);
            });

            // small UX: when focusing, place caret at end
            el.addEventListener('focus', function() {
                el.selectionStart = el.selectionEnd = el.value.length;
            });
        })();

        // FIX: Display filename when a file is selected
        document.getElementById('fileUpload').addEventListener('change', function(e) {
            const fileNameDisplay = document.getElementById('filenameDisplay');
            if (e.target.files.length > 0) {
                fileNameDisplay.textContent = 'File selected: ' + e.target.files[0].name;
            } else {
                fileNameDisplay.textContent = 'Click to upload a photo of your lost item (JPG or PNG)';
            }
        });


        // Shows the confirmation dialog
        function showConfirmationModal() {
            // Check HTML validity first
            if (document.getElementById('foundItemForm').checkValidity()) {
                document.getElementById('confirmationModal').style.display = 'flex';
                return false; // Prevent immediate form submission
            }
            return true; // Let browser handle invalid fields
        }

        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }
        
        // Auto-hide the success modal if it appears on page load
        if (<?php echo $success_flag ? 'true' : 'false'; ?>) {
             setTimeout(() => {
                closeModal('successModal');
            }, 3000); 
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