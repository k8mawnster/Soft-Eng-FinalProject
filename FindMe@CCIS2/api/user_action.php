<?php
header('Content-Type: application/json');
require_once '../includes/db_connect.php';

$response = ['success' => false, 'message' => 'Invalid request method.'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);

    $userId = $data['id'] ?? null;
    $actionType = $data['action'] ?? null; // 'delete' now triggers 'archive'

    if (!$userId || $actionType !== 'delete') {
        $response['message'] = 'Missing or invalid user ID or action type.';
    } else {
        try {
            // CRITICAL FIX: Change from DELETE to UPDATE to 'Archive' the user.
            // This preserves historical data and avoids foreign key errors.
            $stmt = $db->prepare("
                UPDATE users 
                SET user_status = 'Archived' 
                WHERE user_id = :id 
                AND user_role = 'Student'
                AND user_status = 'Active'
            ");
            $stmt->bindParam(':id', $userId, PDO::PARAM_INT);
            $stmt->execute();

            if ($stmt->rowCount() > 0) {
                $response['success'] = true;
                $response['message'] = "User ID {$userId} successfully archived (disabled). Reports are preserved.";
            } else {
                $response['message'] = "User ID {$userId} not found, already archived, or is an Admin (cannot archive).";
            }

        } catch (PDOException $e) {
            $response['message'] = "Database error: Failed to archive user. " . $e->getMessage();
        }
    }
}

echo json_encode($response);
?>