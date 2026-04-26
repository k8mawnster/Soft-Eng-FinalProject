<?php
require_once dirname(__FILE__) . '/includes/db_connect.php';
// Enforce user must be logged in as a Student
check_login('Student'); 

// Fetch current user data and contact info
$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['user_name'];
$user_course_code = get_user_course_code($db); // Function from db_connect

$user_data = [];
// Fetch ALL necessary user data (ID, Course ID, Email, Phone, Section)
try {
    $stmt = $db->prepare("SELECT student_id, course_id, email, phone_number, section_name FROM users WHERE user_id = :id");
    $stmt->bindParam(':id', $user_id);
    $stmt->execute();
    $user_data = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // Error handling
    $user_data = ['student_id' => 'DB Error', 'course_id' => null, 'email' => 'DB Error', 'phone_number' => 'DB Error', 'section_name' => 'N/A'];
}

$student_id = $user_data['student_id'] ?? 'N/A';
$current_course_id = $user_data['course_id'];
$current_email = $user_data['email'] ?? 'N/A';
$current_phone = $user_data['phone_number'] ?? 'N/A';
$current_section = $user_data['section_name'] ?? 'N/A'; // NEW

// Fetch all courses for the dropdown
function get_all_courses($db) {
    try {
        $stmt = $db->query("SELECT course_id, course_code FROM courses ORDER BY course_code");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return [];
    }
}
$all_courses = get_all_courses($db);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FindMe@CCIS - Profile Settings</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* Style to hide the edit form by default */
        .hidden-edit {
            display: none;
        }
        /* Style to separate the password section */
        #passwordEditForm {
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #eee;
        }
        .btn-edit-save {
            background-color: var(--color-green-button-light); 
            color: var(--color-white); 
            border: none; 
            padding: 8px 15px; 
            border-radius: 20px; 
            font-size: 0.9em;
            width: 120px; 
            height: 35px;
        }
        .btn-logout {
            width: 120px; 
           /* font-weight: bold;*/
            color: var(--color-white); 
            background-color: var(--color-red);
            padding: 8px 15px;
            border-radius: 20px;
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
             <div class="notification-bell-container" style="margin-right: 15px;">
                <i class="fas fa-bell"></i>
            </div>
            <i class="fas fa-cog" style="color: #ffd966; margin-right: 15px;"></i>
            <i class="fas fa-user-circle"></i>
            <span><?php echo htmlspecialchars($user_name); ?></span>
        </div>
    </header>

    <div class="main-content-wrapper" style="justify-content: flex-start;">
        <div class="admin-list-container" style="max-width: 600px; margin-top: 20px;">
            
            <a href="student-dashboard.php" class="back-link" style="margin-bottom: 25px; display: inline-flex;">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>

            <div class="profile-card">
                <div class="page-header-text" style="padding-left: 15px;">
                    <span class="pending-count-tag" style="background-color: var(--color-green-button-light); color: var(--color-white); min-width: 80px;">
                        Profile
                    </span>
                </div>
                
                <div id="profileDisplay" class="user-card" style="margin-top: 10px; box-shadow: none; justify-content: space-between;">
                    <div class="user-info" style="align-items: flex-start; gap: 25px;">
                        <div class="user-icon-box" style="margin-top: 5px;">
                            <i class="fas fa-user-circle"></i>
                        </div>
                        <div class="user-details-text">
                            <h4><?php echo htmlspecialchars($user_name); ?></h4>
                            <p style="margin-top: 10px;">Student ID: <strong><?php echo htmlspecialchars($student_id); ?></strong></p>
                            <p>Course: <strong><?php echo htmlspecialchars($user_course_code); ?></strong>, Section: <strong><?php echo htmlspecialchars($current_section); ?></strong></p>
                            <p>Email: <strong><?php echo htmlspecialchars($current_email); ?></strong></p>
                            <p>Phone: <strong><?php echo htmlspecialchars($current_phone); ?></strong></p>
                            <p>Password: ********** <button type="button" class="btn-view-details" style="width: 140px; height: 40px; margin-left: 10px;" onclick="showPasswordModal()">Change Password</button>
                            </p>
                        </div>
                    </div>
                    
                    <button type="button" class="btn-view-details" style="width: 80px; height: 30px; margin-top: 0;" onclick="toggleEditView(true)">Edit</button>
                </div>

                <div id="profileEditForm" class="user-card hidden-edit" style="margin-top: 10px; box-shadow: none; align-items: flex-start; flex-direction: column; width: 100%;">
                    
                    <form id="editProfileForm" onsubmit="handleProfileUpdate(event)" style="width: 100%; display: flex; flex-direction: column; gap: 15px;">
                        
                        <div class="form-group">
                            <label for="edit-name">Full Name</label>
                            <input type="text" id="edit-name" name="name" value="<?php echo htmlspecialchars($user_name); ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="edit-email">Email</label>
                            <input type="email" id="edit-email" name="email" value="<?php echo htmlspecialchars($current_email); ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="edit-phone">Phone Number</label>
                            <input type="tel" id="edit-phone" name="phone_number" value="<?php echo htmlspecialchars($current_phone); ?>" required>
                        </div>
                        
                        <div class="form-row">
                             <div class="form-group" style="flex: 2;">
                                <label for="edit-course">Course</label>
                                <select id="edit-course" name="course_id" required>
                                    <?php foreach ($all_courses as $course): ?>
                                        <option value="<?php echo htmlspecialchars($course['course_id']); ?>" <?php echo ($current_course_id == $course['course_id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($course['course_code']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group" style="flex: 1;">
                                <label for="edit-section">Section</label>
                                <input type="text" id="edit-section" name="section_name" placeholder="e.g., 3A" value="<?php echo htmlspecialchars($current_section); ?>" required>
                            </div>
                        </div>
                        
                        <div class="form-actions" style="justify-content: space-between; margin-top: 10px;">
                            <button type="submit" class="btn-edit-save">Save</button> 
                            <button type="button" class="btn-cancel" style="width: 120px;" onclick="toggleEditView(false)">Cancel</button>
                        </div>
                    </form>
                </div>
                </div>
            
            <div style="text-align: right; margin-top: 30px;">
                <a href="logout.php" class="btn btn-logout">
                    Log out
                </a>
            </div>
            
        </div>
    </div>

    <footer class="footer">
        Lost and Found Management System 2025.
    </footer>
    
    <div id="passwordModal" class="modal-backdrop modal-confirmation">
        <div class="modal-content" style="max-width: 400px; padding: 30px;">
            <i class="fas fa-times" style="position: absolute; top: 15px; right: 15px; cursor: pointer;" onclick="closeModal('passwordModal')"></i>
            <h3>Change Password</h3>
            
            <form id="editPasswordForm" onsubmit="handlePasswordUpdate(event)">
                
                <div class="form-group">
                    <label for="edit-pass">New Password</label>
                    <input type="password" id="edit-pass" name="password" placeholder="Enter new password" required>
                </div>

                <div class="form-group">
                    <label for="edit-repass">Re-enter New Password</label>
                    <input type="password" id="edit-repass" name="re_password" placeholder="Confirm new password" required>
                </div>
                
                <div class="modal-actions" style="justify-content: center; margin-top: 20px;">
                    <button type="submit" class="btn-edit-save">Save</button>
                    <button type="button" class="btn-cancel" onclick="closeModal('passwordModal')">Cancel</button>
                </div>
            </form>
        </div>
    </div>
    <script>
        /**
         * Toggles between the read-only profile view and the edit form.
         * @param {boolean} showEdit - True to show the edit form, false to show the profile display.
         */
        function toggleEditView(showEdit) {
            const display = document.getElementById('profileDisplay');
            const editForm = document.getElementById('profileEditForm');

            if (showEdit) {
                display.classList.add('hidden-edit');
                editForm.classList.remove('hidden-edit');
            } else {
                editForm.classList.add('hidden-edit');
                display.classList.remove('hidden-edit');
            }
        }
        
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }
        
        function showPasswordModal() {
            document.getElementById('passwordModal').style.display = 'flex';
        }


        // --- Profile Details Update (Name, Email, Phone, Course, Section) ---
        async function handleProfileUpdate(event) {
            event.preventDefault();

            const form = event.target;
            const formData = new FormData(form);
            const data = Object.fromEntries(formData.entries());
            
            // Basic Phone validation check (reusing regex from register page)
            if (!/^\+?\d{10,15}$/.test(data.phone_number)) {
                alert("Error: Invalid Phone Number format.");
                return;
            }

            try {
                // Submit to the general update API
                const response = await fetch('api/update_profile.php?action=details', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify(data)
                });
                const result = await response.json();

                if (result.success) {
                    alert("Profile details updated successfully!");
                    // Reload the page to display the new info
                    window.location.reload(); 
                } else {
                    alert(`Update failed: ${result.message}`);
                }
            } catch (error) {
                alert("Network error: Could not connect to the update service.");
            }
        }
        
        // --- Password Update (Separate Function) ---
        async function handlePasswordUpdate(event) {
            event.preventDefault();

            const newPass = document.getElementById('edit-pass').value;
            const rePass = document.getElementById('edit-repass').value;

            if (newPass !== rePass) {
                alert("Error: New password and re-entered password do not match.");
                return;
            }
            if (newPass.length < 6) {
                 alert("Error: Password must be at least 6 characters long.");
                 return;
            }
            
            closeModal('passwordModal');

            try {
                // Submit to the general update API with password data
                const response = await fetch('api/update_profile.php?action=password', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({
                        password: newPass
                    })
                });
                const result = await response.json();

                if (result.success) {
                    alert("Password updated successfully! You may need to log in again.");
                    // Clear fields
                    document.getElementById('edit-pass').value = '';
                    document.getElementById('edit-repass').value = '';
                } else {
                    alert(`Password update failed: ${result.message}`);
                }
            } catch (error) {
                alert("Network error: Could not connect to the update service.");
            }
        }
    </script>
</body>
</html>