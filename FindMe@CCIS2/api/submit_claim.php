<?php
session_start();
require_once '../includes/db_connect.php';

header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'Student') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

$user_id = $_SESSION['user_id'];

// Get form data
$item_id = $_POST['item_id'] ?? null;
$claim_name = trim($_POST['claim_name'] ?? '');
$claim_email = trim($_POST['claim_email'] ?? '');
$claim_course = trim($_POST['claim_course'] ?? '');
$claim_proof_desc = trim($_POST['claim_proof_desc'] ?? '');

// Validate required fields
if (!$item_id || !$claim_name || !$claim_email || !$claim_course || !$claim_proof_desc) {
    echo json_encode(['success' => false, 'message' => 'All fields are required']);
    exit;
}

// Check if user has already claimed this item
try {
    $stmt = $db->prepare("
        SELECT claim_id FROM claims 
        WHERE item_id = :item_id 
        AND claimed_by_user_id = :user_id 
        AND claim_status IN ('Pending', 'Under Review', 'Verified')
    ");
    $stmt->bindParam(':item_id', $item_id);
    $stmt->bindParam(':user_id', $user_id);
    $stmt->execute();
    
    if ($stmt->rowCount() > 0) {
        echo json_encode(['success' => false, 'message' => 'You have already claimed this item']);
        exit;
    }
    
    // Check if item exists and is approved
    $stmt = $db->prepare("
        SELECT item_id FROM items 
        WHERE item_id = :item_id 
        AND verification_status = 'Approved'
        AND item_status = 'Found'
    ");
    $stmt->bindParam(':item_id', $item_id);
    $stmt->execute();
    
    if ($stmt->rowCount() === 0) {
        echo json_encode(['success' => false, 'message' => 'Item not available for claim']);
        exit;
    }
    
    // Handle file upload
    $proof_photo_url = null;
    if (isset($_FILES['claim_file']) && $_FILES['claim_file']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = '../uploads/proofs/';
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        $file_extension = pathinfo($_FILES['claim_file']['name'], PATHINFO_EXTENSION);
        $file_name = 'proof_' . time() . '_' . $user_id . '_' . $item_id . '.' . $file_extension;
        $file_path = $upload_dir . $file_name;
        
        // Validate file type
        $allowed_types = ['jpg', 'jpeg', 'png'];
        if (!in_array(strtolower($file_extension), $allowed_types)) {
            echo json_encode(['success' => false, 'message' => 'Only JPG, JPEG, and PNG files are allowed']);
            exit;
        }
        
        // Validate file size (max 5MB)
        if ($_FILES['claim_file']['size'] > 5 * 1024 * 1024) {
            echo json_encode(['success' => false, 'message' => 'File size must be less than 5MB']);
            exit;
        }
        
        if (move_uploaded_file($_FILES['claim_file']['tmp_name'], $file_path)) {
            $proof_photo_url = 'uploads/proofs/' . $file_name;
        }
    }
    
    // Insert claim into database
    $stmt = $db->prepare("
        INSERT INTO claims (
            item_id, 
            claimed_by_user_id, 
            claim_date, 
            claimer_full_name, 
            claimer_email, 
            claimer_course_section, 
            proof_description, 
            proof_photo_url, 
            claim_status
        ) VALUES (
            :item_id, 
            :user_id, 
            NOW(), 
            :claim_name, 
            :claim_email, 
            :claim_course, 
            :claim_proof_desc, 
            :proof_photo_url, 
            'Pending'
        )
    ");
    
    $stmt->bindParam(':item_id', $item_id);
    $stmt->bindParam(':user_id', $user_id);
    $stmt->bindParam(':claim_name', $claim_name);
    $stmt->bindParam(':claim_email', $claim_email);
    $stmt->bindParam(':claim_course', $claim_course);
    $stmt->bindParam(':claim_proof_desc', $claim_proof_desc);
    $stmt->bindParam(':proof_photo_url', $proof_photo_url);
    
    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Claim submitted successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to submit claim']);
    }
    
} catch (PDOException $e) {
    error_log("Error submitting claim: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}