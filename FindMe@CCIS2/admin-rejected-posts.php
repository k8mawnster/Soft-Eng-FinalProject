<?php
require_once dirname(__FILE__) . '/includes/db_connect.php';
// check_login('Admin'); 

// Function to fetch all REJECTED items (verification_status = 'Rejected')
function get_rejected_posts($db) {
    $stmt = $db->query("
        SELECT 
            i.item_id, i.name, LEFT(i.description, 30) AS description_snippet, i.description AS full_description,
            i.rejection_reason, i.image_url, i.item_status, 
            DATE_FORMAT(i.date_reported, '%d-%m-%Y') AS date_reported_formatted, 
            i.last_known_location AS location, 
            u.full_name AS reporter_name, 
            u.phone_number AS reporter_phone,       
            u.email AS reporter_email,              
            co.course_code AS reporter_details, 
            u.section_name AS reporter_section_name, /* <--- NEW: Get Poster's Section Name */
            c.name AS category
        FROM items i
        JOIN users u ON i.reported_by_user_id = u.user_id
        JOIN categories c ON i.category_id = c.category_id
        LEFT JOIN courses co ON u.course_id = co.course_id 
        WHERE i.verification_status = 'Rejected'
        ORDER BY i.date_reported DESC
    ");
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$rejected_posts = get_rejected_posts($db);
$rejected_count = count($rejected_posts);

// Pass data to JS for quick modal population
$rejected_posts_json = json_encode($rejected_posts);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Rejected Posts</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>

    <div class="main-content-wrapper">
        <div class="admin-list-container">
            
            <a href="admin-dashboard.php" class="back-link" style="margin-bottom: 25px; display: inline-flex;">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>

            <div class="page-header-text">
                <h2>REJECTED POSTS</h2>
                <p>View rejected item reports and their reasons</p>
            </div>

            <?php if ($rejected_count === 0): ?>
                <p style="text-align: center; margin-top: 20px; color: #666;">No rejected posts to display.</p>
            <?php else: ?>
                <?php foreach ($rejected_posts as $post): 
                    $status_tag_class = 'tag-rejected';
                ?>
                <div class="admin-item-card">
                    <div class="admin-item-details">
                        <div class="item-image-box">
                            <img src="<?php echo htmlspecialchars($post['image_url']); ?>" alt="<?php echo htmlspecialchars($post['name']); ?>">
                        </div>
                        <div class="item-details">
                            <h4><?php echo htmlspecialchars($post['name']); ?></h4>
                            <p><?php echo htmlspecialchars($post['category']); ?></p>
                            <p><?php echo htmlspecialchars($post['description_snippet']); ?></p>
                            <div class="item-meta">
                                <span><i class="fas fa-calendar-alt"></i> <?php echo htmlspecialchars($post['date_reported_formatted']); ?></span>
                                <span><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($post['location']); ?></span>
                            </div>
                            <p style="font-size: 0.9em; margin-top: 8px;">
                                Reported by: <strong><?php echo htmlspecialchars($post['reporter_name']); ?></strong> (<?php echo htmlspecialchars($post['reporter_details']); ?>)
                            </p>
                            
                            <div class="rejection-reason-box">
                                Rejection Reason: <strong><?php echo htmlspecialchars($post['rejection_reason']); ?></strong>
                            </div>
                        </div>
                    </div>

                    <div class="admin-actions">
                        <span class="status-tag tag-rejected" style="min-width: 80px;">Rejected</span>
                        
                        <button class="btn-view-details" onclick="showPostDetailsModal(<?php echo $post['item_id']; ?>)">View Details</button>
                        <button class="btn-restore" onclick="showRestoreModal(<?php echo $post['item_id']; ?>, '<?php echo htmlspecialchars($post['name']); ?>')"><i class="fas fa-undo"></i> Restore</button>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <div id="postDetailsModal" class="modal-backdrop">
        <div class="modal-content modal-details">
            <div class="details-header">
                <h3>Post Details</h3>
                <i class="fas fa-times" style="cursor: pointer;" onclick="closeModal('postDetailsModal')"></i>
            </div>
            <div id="details-body">
                <p>Loading details...</p>
            </div>
        </div>
    </div>

    <script>
        const rejectedPostsData = <?php echo json_encode($rejected_posts); ?>;
        
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }

        // --- Restore Modal (AJAX implementation) ... (REMAINS THE SAME)

        async function processRestore() {
            // ... (REMAINS THE SAME)
        }

        // --- Post Details Modal (Uses local array for fast display) ---
        
        function showPostDetailsModal(id) {
            const post = rejectedPostsData.find(p => p.item_id === id);
            const body = document.getElementById('details-body');

            if (!post) {
                body.innerHTML = '<p>Item details not found.</p>';
                document.getElementById('postDetailsModal').style.display = 'flex';
                return;
            }

            // Populate the modal content with dynamic data
            body.innerHTML = `
                <div class="details-image" style="height: auto;">
                    <img src="${post.image_url}" alt="${post.name}" style="max-height: 250px;">
                </div>
                <div class="details-content" style="padding-top: 15px;">
                    <h4 style="font-size: 1.3em;">${post.name}</h4>
                    <div class="detail-row"><i class="fas fa-folder"></i><span>Category: ${post.category}</span></div>
                    <div class="detail-row"><i class="fas fa-calendar-alt"></i><span>Reported: ${post.date_reported_formatted}</span></div>
                    <div class="detail-row"><i class="fas fa-map-marker-alt"></i><span>Location: ${post.location}</span></div>
                    <div style="margin-top: 15px; border-top: 1px solid #eee; padding-top: 10px;">
                        <p style="font-weight: bold; margin-bottom: 5px;">Rejection Reason:</p>
                        <span style="color: var(--color-red); font-weight: bold;">${post.rejection_reason}</span>
                    </div>
                    
                    <div style="margin-top: 15px; border-top: 1px solid #eee; padding-top: 10px;">
                        <p style="font-weight: bold; margin-bottom: 5px;">Reported By:</p>
                        <span>${post.reporter_name} (${post.reporter_details})</span>
                        <div class="detail-row"><span>Year/Section: ${post.reporter_section_name}</span></div> 
                        <div class="detail-row" style="margin-top: 5px;"><i class="fas fa-envelope"></i><span>Email: ${post.reporter_email}</span></div>
                        <div class="detail-row"><i class="fas fa-phone"></i><span>Phone: ${post.reporter_phone}</span></div>
                    </div>
                </div>
            `;

            document.getElementById('postDetailsModal').style.display = 'flex';
        }
    </script>
</body>
</html>