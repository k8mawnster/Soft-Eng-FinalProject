<?php
header('Content-Type: application/json');
require_once '../includes/db_connect.php';

$response = ['success' => false, 'message' => 'Invalid request method.'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);

    $claimId = $data['id'] ?? null;
    $actionType = $data['action'] ?? null; // 'set_pickup', 'reject', 'resolve'
    $date = $data['date'] ?? null;
    $time = $data['time'] ?? null;

    if (!$claimId || !in_array($actionType, ['set_pickup', 'reject', 'resolve'])) {
        $response['message'] = 'Missing or invalid claim ID or action type.';
        echo json_encode($response);
        exit;
    }

    try {
        $sql = "";
        $params = [':id' => $claimId];

        if ($actionType === 'set_pickup') {
            // Action 1: Verify Claim (Set Pick-up details)
            // NOTE: Additional columns would be needed in the 'claims' table to store pick_up_date/time
            $sql = "UPDATE claims SET claim_status = 'Verified' WHERE claim_id = :id AND claim_status = 'Pending'";
            // If you add pick_up_date/time columns to 'claims' table:
            // $sql = "UPDATE claims SET claim_status = 'Verified', pick_up_date = :date, pick_up_time = :time WHERE claim_id = :id AND claim_status = 'Pending'";
            
        } elseif ($actionType === 'reject') {
            // Action 2: Reject Claim
            $sql = "UPDATE claims SET claim_status = 'Rejected' WHERE claim_id = :id AND claim_status = 'Pending'";
            
        } elseif ($actionType === 'resolve') {
            // Action 3: Mark as Resolved (Claimant picked up item)
            $sql = "UPDATE claims SET claim_status = 'Resolved' WHERE claim_id = :id AND claim_status = 'Verified'";
            
        } else {
             $response['message'] = 'Invalid action.';
             echo json_encode($response);
             exit;
        }

        $stmt = $db->prepare($sql);
        $stmt->execute($params);

        if ($stmt->rowCount() > 0) {
            $response['success'] = true;
            $response['message'] = "Claim ID {$claimId} successfully marked as {$actionType}.";
        } else {
            $response['message'] = "Claim ID {$claimId} not found or status was incorrect.";
        }

    } catch (PDOException $e) {
        $response['message'] = "Database error: " . $e->getMessage();
    }
}

echo json_encode($response);
?>