<?php
header('Content-Type: application/json');
require_once '../includes/db_connect.php'; 

$response = ['success' => false, 'data' => []];

// Check if the user is logged in
if (!isset($_SESSION['user_id'])) {
    $response['message'] = "Authentication required.";
    echo json_encode($response);
    exit;
}

$user_id = $_SESSION['user_id'];

try {
    // UNION QUERY: Fetches notifications based on status changes for the user's reports and claims.
    // NOTE: This query only fetches items/claims that have been fully processed (not 'Pending').

    $stmt = $db->prepare("
        -- 1. Notifications related to ITEMS reported by the user (status changes: Approved/Rejected)
        SELECT 
            'POST_STATUS' AS type, 
            i.item_id AS id, 
            i.name AS item_name, 
            i.verification_status AS status,
            i.verification_status AS status_code,
            i.verification_status AS detail_status,
            i.rejection_reason AS reason,
            i.date_reported AS date
        FROM items i 
        WHERE i.reported_by_user_id = :user_id 
          AND i.verification_status IN ('Approved', 'Rejected')

        UNION ALL

        -- 2. Notifications related to CLAIMS made by the user (Claim status changes: Verified/Rejected/Resolved)
        SELECT 
            'CLAIM_STATUS' AS type, 
            c.claim_id AS id, 
            i.name AS item_name, 
            c.claim_status AS status,
            c.claim_status AS status_code,
            NULL AS detail_status,
            NULL AS reason,
            c.claim_date AS date
        FROM claims c 
        JOIN items i ON c.item_id = i.item_id
        WHERE c.claimed_by_user_id = :user_id 
          AND c.claim_status IN ('Verified', 'Rejected', 'Resolved')
        
        ORDER BY date DESC
        LIMIT 10
    ");

    $stmt->bindParam(':user_id', $user_id);
    $stmt->execute();
    
    $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $response['success'] = true;
    $response['data'] = $notifications;

} catch (PDOException $e) {
    $response['message'] = "Database error: " . $e->getMessage();
}

echo json_encode($response);
?>