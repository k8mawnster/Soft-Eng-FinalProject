

-- --- 1. COURSES TABLE ---
-- Stores academic courses (e.g., BSIT, BSCS)
CREATE TABLE IF NOT EXISTS courses (
    course_id INT AUTO_INCREMENT PRIMARY KEY,
    course_code VARCHAR(10) NOT NULL UNIQUE,
    course_name VARCHAR(100) NOT NULL
);

-- Inserting sample courses
INSERT INTO courses (course_code, course_name) VALUES
('BSIT', 'Bachelor of Science in Information Technology'),
('BSCS', 'Bachelor of Science in Computer Science');


-- --- 2. USERS TABLE ---
-- Stores both Admin and Student accounts, including new fields
CREATE TABLE IF NOT EXISTS users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    student_id VARCHAR(10) NOT NULL UNIQUE,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    phone_number VARCHAR(15) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    course_id INT NULL,
    
    -- Stores the combined year and section (e.g., '3-A')
    section_name VARCHAR(20) NULL,
    
    user_role ENUM('Student', 'Admin') NOT NULL DEFAULT 'Student',
    
    -- Status for soft-delete/archiving (ensures data preservation)
    user_status ENUM('Active', 'Archived') NOT NULL DEFAULT 'Active',
    
    FOREIGN KEY (course_id) REFERENCES courses(course_id) ON DELETE SET NULL
);


-- --- 3. CATEGORIES TABLE ---
-- Stores categories for lost/found items
CREATE TABLE IF NOT EXISTS categories (
    category_id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL UNIQUE
);

-- Inserting standard categories, ensuring 'Other' is available
INSERT INTO categories (name) VALUES
('ID Cards'), ('Wallets'), ('Phones'), ('Books'), ('Keys'), ('Clothing'), ('Gadgets'), ('Other');


-- --- 4. ITEMS TABLE ---
-- Stores reported lost or found items
CREATE TABLE IF NOT EXISTS items (
    item_id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description TEXT NOT NULL,
    image_url VARCHAR(255) NULL,
    date_reported DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_known_location VARCHAR(255) NULL,
    
    -- Item Status tracks if it is LOST or FOUND
    item_status ENUM('Lost', 'Found') NOT NULL, 
    
    -- Verification status handles admin review
    verification_status ENUM('Pending', 'Approved', 'Rejected') NOT NULL DEFAULT 'Pending',
    rejection_reason VARCHAR(255) NULL,
    
    -- Linking to reporter and category
    reported_by_user_id INT NOT NULL,
    category_id INT NOT NULL,
    
    FOREIGN KEY (reported_by_user_id) REFERENCES users(user_id) ON DELETE RESTRICT,
    FOREIGN KEY (category_id) REFERENCES categories(category_id) ON DELETE RESTRICT
);


-- --- 5. CLAIMS TABLE ---
-- Stores user claims made against found items
CREATE TABLE IF NOT EXISTS claims (
    claim_id INT AUTO_INCREMENT PRIMARY KEY,
    item_id INT NOT NULL,
    claimed_by_user_id INT NOT NULL,
    claimer_full_name VARCHAR(100) NOT NULL,
    claim_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    proof_description TEXT NOT NULL,
    proof_photo_url VARCHAR(255) NULL,
    
    -- Claim status handles verification and resolution
    claim_status ENUM('Pending', 'Under Review', 'Verified', 'Rejected', 'Resolved') NOT NULL DEFAULT 'Pending',
    
    FOREIGN KEY (item_id) REFERENCES items(item_id) ON DELETE CASCADE,
    FOREIGN KEY (claimed_by_user_id) REFERENCES users(user_id) ON DELETE RESTRICT
);