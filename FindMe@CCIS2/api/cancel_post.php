<?php
header('Content-Type: application/json');
require_once '../includes/db_connect.php';

$response = ['success' => false, 'message' => 'Invalid request.'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Ensure the request comes from a logged-in user
    if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'Student') {
        $response['message'] = 'Authentication required.';
        echo json_encode($response);
        exit;
    }
    
    $user_id = $_SESSION['user_id'];
    $data = json_decode(file_get_contents('php://input'), true);
    $itemId = $data['item_id'] ?? null;

    if (!$itemId) {
        $response['message'] = 'Missing item ID.';
        echo json_encode($response);
        exit;
    }

    try {
        // 1. Check if the item belongs to the user and is still in 'Pending' status
        $stmt_check = $db->prepare("
            SELECT verification_status 
            FROM items 
            WHERE item_id = :item_id AND reported_by_user_id = :user_id
        ");
        $stmt_check->bindParam(':item_id', $itemId, PDO::PARAM_INT);
        $stmt_check->bindParam(':user_id', $user_id, PDO::PARAM_INT);
        $stmt_check->execute();
        $current_status = $stmt_check->fetchColumn();

        if ($current_status !== 'Pending') {
            $response['message'] = "Post cannot be canceled because its current status is '{$current_status}'. Only 'Pending' posts can be deleted.";
        } else {
            // 2. CRITICAL FIX: Perform a HARD DELETE from the items table
            $stmt_delete = $db->prepare("
                DELETE FROM items 
                WHERE item_id = :item_id AND reported_by_user_id = :user_id AND verification_status = 'Pending'
            ");
            $stmt_delete->bindParam(':item_id', $itemId, PDO::PARAM_INT);
            $stmt_delete->bindParam(':user_id', $user_id, PDO::PARAM_INT);
            $stmt_delete->execute();

            if ($stmt_delete->rowCount() > 0) {
                $response['success'] = true;
                $response['message'] = 'Post successfully deleted.';
            } else {
                $response['message'] = 'Post not found or could not be deleted.';
            }
        }

    } catch (PDOException $e) {
        $response['message'] = "Database error: " . $e->getMessage();
    }
}

echo json_encode($response);
?>