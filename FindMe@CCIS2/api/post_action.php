<?php
header('Content-Type: application/json');
require_once '../includes/db_connect.php'; // Connect to the database

$response = ['success' => false, 'message' => 'Invalid request method.'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);

    $postId = $data['id'] ?? null;
    $actionType = $data['action'] ?? null; // 'approve', 'reject', or 'restore'
    $reason = $data['reason'] ?? null; // Only used for reject

    if (!$postId || !in_array($actionType, ['approve', 'reject', 'restore'])) {
        $response['message'] = 'Missing or invalid post ID or action type.';
    } else {
        try {
            $sql = "";
            $params = [':id' => $postId];

            if ($actionType === 'approve') {
                $sql = "UPDATE items SET verification_status = 'Approved', rejection_reason = NULL WHERE item_id = :id AND verification_status = 'Pending'";
            } elseif ($actionType === 'reject') {
                if (empty($reason)) {
                    $response['message'] = 'Rejection reason is required.';
                    echo json_encode($response);
                    exit;
                }
                $sql = "UPDATE items SET verification_status = 'Rejected', rejection_reason = :reason_text WHERE item_id = :id";
                $params[':reason_text'] = $reason;
            } elseif ($actionType === 'restore') {
                // Move item from Rejected back to Pending
                $sql = "UPDATE items SET verification_status = 'Pending', rejection_reason = NULL WHERE item_id = :id AND verification_status = 'Rejected'";
            }

            $stmt = $db->prepare($sql);
            $stmt->execute($params);

            if ($stmt->rowCount() > 0) {
                $response['success'] = true;
                $response['message'] = "Post ID {$postId} successfully processed.";
            } else {
                $response['message'] = "Post ID {$postId} not found or status was incorrect for the action.";
            }

        } catch (PDOException $e) {
            $response['message'] = "Database error: " . $e->getMessage();
        }
    }
}

echo json_encode($response);
?>