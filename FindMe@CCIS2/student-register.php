<?php
// CRITICAL FIX: Universal pathing
require_once dirname(__FILE__) . '/includes/db_connect.php';

$message = '';
// ADDED: Initialize new variables for sticky form
$student_id_input = '';
$fullname_input = '';
$phone_number_input = '';
$email_input = '';
$year_level_input = ''; // <--- NEW: Sticky Year Level
$section_name_input = ''; // <--- NEW: Sticky Section

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $student_id = trim($_POST['student_id']); 
    $fullname = trim($_POST['fullname']);
    $email = trim($_POST['email']);
    $course_id = $_POST['course']; 
    $year_level = trim($_POST['year_level'] ?? ''); // <--- FETCH YEAR
    $section_name = trim($_POST['section'] ?? ''); // <--- FETCH SECTION
    $password = $_POST['password'];
    $phone_number = trim($_POST['phone_number']);

    // Sticky form data
    $student_id_input = $student_id;
    $fullname_input = $fullname;
    $phone_number_input = $phone_number;
    $email_input = $email;
    $year_level_input = $year_level; // <--- ADDED FOR STICKY FORM
    $section_name_input = $section_name; // <--- ADDED FOR STICKY FORM


    // 1. Validation
    // FIX: Include email, year_level, and section in required fields check
    if (empty($student_id) || empty($fullname) || empty($email) || empty($course_id) || empty($year_level) || empty($section_name) || empty($password) || empty($phone_number)) {
        $message = "All fields are required.";
    } elseif (!preg_match('/^\d{2}-\d{6}$/', $student_id)) {
        $message = "Invalid Student ID format. Must be XX-XXXXXX.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Invalid Email format.";
    } elseif (!preg_match('/^\+?\d{10,15}$/', $phone_number)) {
        $message = "Invalid Phone Number format. Must be 10-15 digits (optional starting '+').";
    } else {
        try {
            // 2. Check if student ID or Email already exists
            $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE student_id = :id OR email = :email");
            $stmt->bindParam(':id', $student_id);
            $stmt->bindParam(':email', $email);
            $stmt->execute();
            if ($stmt->fetchColumn() > 0) {
                $message = "Registration failed: This Student ID or Email is already registered.";
            } else {
                // 3. Hash the password
                $password_hash = password_hash($password, PASSWORD_DEFAULT);
                
                // Combine year and section for storage (e.g., "3-A")
                $full_section = "{$year_level}-{$section_name}"; 

                // 4. Insert new user, including email, section_name, and phone_number
                // NOTE: Requires 'email' and 'section_name' columns in the 'users' table
                $stmt = $db->prepare("INSERT INTO users (student_id, full_name, email, password_hash, course_id, section_name, user_role, phone_number) VALUES (:id, :fullname, :email, :passhash, :course_id, :section_name, 'Student', :phone_number)");
                
                $stmt->bindParam(':id', $student_id);
                $stmt->bindParam(':fullname', $fullname);
                $stmt->bindParam(':email', $email);
                $stmt->bindParam(':passhash', $password_hash);
                $stmt->bindParam(':course_id', $course_id, PDO::PARAM_INT);
                $stmt->bindParam(':section_name', $full_section); // <--- BIND YEAR AND SECTION COMBINED
                $stmt->bindParam(':phone_number', $phone_number); 
                
                if ($stmt->execute()) {
                    
                    // Redirect to login page after successful registration
                    $_SESSION['registration_success'] = "Registration successful! Please log in now.";
                    header("Location: index.php");
                    exit();

                } else {
                    $message = "Registration failed due to a database error.";
                }
            }
        } catch (PDOException $e) {
            // Check if the error is a duplicate key constraint
            if ($e->getCode() == '23000' || strpos($e->getMessage(), 'Duplicate entry') !== false) {
                 $message = "Registration failed: This Student ID or Email is already registered.";
            } else {
                 $message = "Database error: " . $e->getMessage();
            }
        }
    }
}

// Fetch available courses (id and code) for the select box
function get_courses_for_dropdown($db) {
    try {
        $stmt = $db->query("SELECT course_id, course_code FROM courses ORDER BY course_code");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return [];
    }
}
$courses = get_courses_for_dropdown($db);

// Pass variables to JS for sticky form rendering
$course_id_selected = $_POST['course'] ?? '';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FindMe@CCIS - Student Register</title>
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
            <i class="fas fa-arrow-left"></i> Back
        </a>

        <div class="form-title">Student Register</div>

        <?php if ($message): ?>
            <p style="color: <?php echo strpos($message, 'successful') !== false ? 'var(--color-green-button-light)' : 'var(--color-red)'; ?>; text-align: center; margin-bottom: 15px; font-weight: bold;"><?php echo $message; ?></p>
        <?php endif; ?>

        <form action="student-register.php" method="POST">
            <div class="form-group">
                <label for="student_id_input">Student ID</label>
                <input type="text" id="student_id_input" name="student_id" placeholder="XX-XXXXXX" maxlength="9" required value="<?php echo htmlspecialchars($student_id_input); ?>">
            </div>
            
            <div class="form-group">
                <label for="fullname">Full Name</label>
                <input type="text" id="fullname" name="fullname" required value="<?php echo htmlspecialchars($fullname_input); ?>">
            </div>
            
            <div class="form-group">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" placeholder="student@example.com" required value="<?php echo htmlspecialchars($email_input); ?>">
            </div>

            <div class="form-group">
                <label for="phone_number">Phone Number</label>
                <input type="tel" id="phone_number" name="phone_number" placeholder="+639XX XXX XXXX" required value="<?php echo htmlspecialchars($phone_number_input); ?>">
            </div>
            
            <div class="form-group">
                <label for="course">Course</label>
                <select id="course" name="course" required onchange="loadYearLevels(this.value)"> 
                    <option value="" disabled selected>Choose Course</option>
                    <?php foreach ($courses as $course): ?>
                        <option value="<?php echo htmlspecialchars($course['course_id']); ?>" <?php echo ($course_id_selected == $course['course_id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($course['course_code']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group" id="year-group" style="display: none;"> 
                <label for="year_level">Year Level</label>
                <select id="year_level" name="year_level" required onchange="loadSections()">
                     <option value="" disabled selected>Select Year</option>
                     </select>
            </div>

            <div class="form-group" id="section-group" style="display: none;"> 
                <label for="section">Section</label>
                <select id="section" name="section" required>
                    <option value="" disabled selected>Select Section</option>
                    </select>
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required>
            </div>

            <button type="submit" class="btn btn-register" style="color: var(--color-white);" >REGISTER</button>
        </form>
    </div>

    <footer class="footer">
        Lost and Found Management System 2025.
    </footer>

    <script>
        // --- DATA STRUCTURE FOR CASCADING DROPDOWNS ---
        const courseSectionData = {
            // IMPORTANT: Replace '1' and '2' with actual course_id values from your database
            // Example structure: [course_id]: { [year_level]: [section_names] }
            "1": { 
                "1": ["A", "B", "C"],            // 1st Year: Sections A, B
                "2": ["A", "B", "C"],       // 2nd Year: Sections A, B, C
                "3": ["A", "B", "C"],  // 3rd Year: Sections A, B, C, D
                "4": ["A", "B"]             // 4th Year: Sections A, B
            },
            "2": { 
                "1": ["A", "B", "C"],
                "2": ["A", "B"],
                "3": ["A"],
                "4": ["A"]
            }
        };

        const yearLevelMap = {
            "1": "1st Year", "2": "2nd Year", "3": "3rd Year", "4": "4th Year"
        };
        
        // PHP variables for sticky form data
        const stickyCourseId = '<?php echo $course_id_selected; ?>';
        const stickyYearLevel = '<?php echo $year_level_input; ?>';
        const stickySection = '<?php echo $section_name_input; ?>';


        /**
         * 1. Populates Year Level dropdown based on selected course.
         */
        function loadYearLevels(courseId) {
            const yearSelect = document.getElementById('year_level');
            const yearGroup = document.getElementById('year-group');
            
            // Reset dependent fields
            yearSelect.innerHTML = '<option value="" disabled selected>Select Year</option>';
            yearSelect.required = false;
            document.getElementById('section-group').style.display = 'none';
            document.getElementById('section').required = false;

            if (courseId && courseSectionData[courseId]) {
                yearGroup.style.display = 'block';
                yearSelect.required = true;
                
                const years = courseSectionData[courseId];
                for (const year in years) {
                    const option = document.createElement('option');
                    option.value = year;
                    option.textContent = yearLevelMap[year];
                    yearSelect.appendChild(option);
                }
            } else {
                yearGroup.style.display = 'none';
            }
            
            // Check for sticky data after loading options
            if (courseId === stickyCourseId && stickyYearLevel) {
                yearSelect.value = stickyYearLevel;
                // Pass the sticky section for the next step
                loadSections(stickySection); 
            } else {
                 loadSections();
            }
        }


        /**
         * 2. Populates Section dropdown based on selected course and year.
         */
        function loadSections(stickySectionValue = null) {
            const courseId = document.getElementById('course').value;
            const year = document.getElementById('year_level').value;
            const sectionSelect = document.getElementById('section');
            const sectionGroup = document.getElementById('section-group');

            sectionSelect.innerHTML = '<option value="" disabled selected>Select Section</option>';
            sectionSelect.required = false;

            if (courseId && year && courseSectionData[courseId] && courseSectionData[courseId][year]) {
                sectionGroup.style.display = 'block';
                sectionSelect.required = true;

                const sections = courseSectionData[courseId][year];
                sections.forEach(section => {
                    const option = document.createElement('option');
                    option.value = section;
                    option.textContent = section;
                    sectionSelect.appendChild(option);
                });
            } else {
                sectionGroup.style.display = 'none';
            }
            
            // Set sticky value if provided
            if (stickySectionValue) {
                sectionSelect.value = stickySectionValue;
            }
        }


        // --- INITIALIZATION ---
        (function() {
            const idInput = document.getElementById('student_id_input');
            const courseSelect = document.getElementById('course');

            if (!idInput) return;

            idInput.addEventListener('input', function(e) {
                let value = e.target.value.replace(/[^0-9]/g, ''); // Keep only digits

                if (value.length > 2) {
                    value = value.substring(0, 2) + '-' + value.substring(2, 8);
                }
                
                e.target.value = value;
            });
            
            // Trigger initial load for sticky form display on page load
            document.addEventListener('DOMContentLoaded', () => {
                if (stickyCourseId) {
                    loadYearLevels(stickyCourseId);
                }
            });
        })();
    </script>
</body>
</html>