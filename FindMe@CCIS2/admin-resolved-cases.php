<?php
require_once dirname(__FILE__) . '/includes/db_connect.php';
// check_login('Admin'); 

// --- 1. Get Filters ---
$filter_period = $_GET['period'] ?? '';
$is_download = isset($_GET['action']) && $_GET['action'] === 'download';

// --- 2. Build WHERE and Date Range ---
$where_clause = "";
$date_from = "";

if (!empty($filter_period)) {
    // Calculate the date based on the filter period
    switch ($filter_period) {
        case 'day':
            $date_from = date('Y-m-d', strtotime('-1 day'));
            break;
        case 'week':
            $date_from = date('Y-m-d', strtotime('-7 days'));
            break;
        case 'month':
            $date_from = date('Y-m-d', strtotime('-30 days'));
            break;
    }
    
    // Use claim_date (TIMESTAMP) for filtering
    $where_clause = " AND c.claim_date >= '{$date_from}'";
}


// Function to fetch resolved cases (modified to use dynamic WHERE clause)
function get_resolved_cases($db, $where_clause) {
    // Uses the modified query from previous steps
    $stmt = $db->query("
        SELECT 
            c.claim_id AS id, 
            c.claimer_full_name AS claimant_name, 
            DATE_FORMAT(c.claim_date, '%d-%m-%Y') AS resolved_date,
            i.name AS item_name, 
            i.image_url AS item_image,
            i.last_known_location AS pick_up_location,
            cat.name AS item_category,
            u.email AS claimant_email,          /* NEW: Added contact for export */
            u.phone_number AS claimant_phone,    /* NEW: Added contact for export */
            u.section_name AS claimant_section_name, /* NEW: Added section for export */
            co.course_code AS claimant_course_code
        FROM claims c
        JOIN items i ON c.item_id = i.item_id
        JOIN categories cat ON i.category_id = cat.category_id
        JOIN users u ON c.claimed_by_user_id = u.user_id 
        LEFT JOIN courses co ON u.course_id = co.course_id 
        WHERE c.claim_status = 'Resolved' {$where_clause}
        ORDER BY c.claim_date DESC
    ");
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Function to generate and force download a CSV file
function generate_csv_download($data) {
    if (empty($data)) {
        header("Location: admin-resolved-cases.php?error=nodata");
        exit;
    }
    
    // Ensure the browser downloads the file
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=resolved_cases_' . date('Ymd_His') . '.csv');
    
    $output = fopen('php://output', 'w');
    
    // Write the CSV headers (adjust these column names as needed)
    $headers = array('ID', 'Item Name', 'Category', 'Claimant Name', 'Claimant Course', 'Claimant Section', 'Claimant Email', 'Claimant Phone', 'Pick-up Location', 'Resolved Date');
    fputcsv($output, $headers);

    // Write the data rows
    foreach ($data as $row) {
        fputcsv($output, array(
            $row['id'],
            $row['item_name'],
            $row['item_category'],
            $row['claimant_name'],
            $row['claimant_course_code'],
            $row['claimant_section_name'],
            $row['claimant_email'],
            $row['claimant_phone'],
            $row['pick_up_location'],
            $row['resolved_date']
        ));
    }
    
    fclose($output);
    exit;
}

// --- 3. Execute Query ---
$resolved_cases = get_resolved_cases($db, $where_clause);
$resolved_count = count($resolved_cases);

// --- 4. Trigger Download if requested ---
if ($is_download) {
    generate_csv_download($resolved_cases);
}

// Check for error message after a failed download
if (isset($_GET['error']) && $_GET['error'] === 'nodata') {
     $download_error = "No resolved cases found for the selected filter period to download.";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Resolved Cases</title>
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
                <h2>RESOLVED CASES</h2>
                <p>Successfully completed lost & found cases.</p>
            </div>
            
            <?php if (isset($download_error)): ?>
                 <div class="alert alert-rejected" style="max-width: 600px; margin: 10px auto 20px; font-size: 0.9em;"><?php echo $download_error; ?></div>
            <?php endif; ?>


            <form method="GET" action="admin-resolved-cases.php" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <div style="display: flex; gap: 15px; align-items: center;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <select name="period" id="period-filter" style="width: 150px; padding: 8px 15px; border-radius: 20px; border: 1px solid var(--color-input-border);">
                            <option value="" <?php echo empty($filter_period) ? 'selected' : ''; ?>>All Time</option>
                            <option value="day" <?php echo ($filter_period === 'day') ? 'selected' : ''; ?>>Last 24 Hours</option>
                            <option value="week" <?php echo ($filter_period === 'week') ? 'selected' : ''; ?>>Last 7 Days</option>
                            <option value="month" <?php echo ($filter_period === 'month') ? 'selected' : ''; ?>>Last 30 Days</option>
                        </select>
                    </div>
                    <button type="submit" class="btn-view-details" style="padding: 8px 15px;">
                        <i class="fas fa-filter"></i> Apply Filter
                    </button>
                </div>
                
                <button type="button" class="btn-approve" style="padding: 8px 15px; background-color: var(--color-blue-dark);" onclick="triggerDownload()">
                    <i class="fas fa-download"></i> Download CSV
                </button>
            </form>

            <div class="resolved-count-tag"><?php echo $resolved_count; ?> Resolved Cases <?php echo !empty($filter_period) ? "(Since " . htmlspecialchars($date_from) . ")" : ''; ?></div>

            <?php if ($resolved_count === 0): ?>
                <p style="text-align: center; margin-top: 20px; color: #666;">No cases have been resolved yet <?php echo !empty($filter_period) ? "since " . htmlspecialchars($date_from) : ''; ?>.</p>
            <?php else: ?>
                <?php foreach ($resolved_cases as $item): ?>
                <div class="admin-item-card" style="align-items: flex-start;">
                    <div class="admin-item-details" style="flex-direction: column; gap: 10px;">
                        <div class="item-info" style="align-items: flex-start;">
                            <div class="item-image-box" style="margin-top: 5px;">
                                <img src="<?php echo htmlspecialchars($item['item_image']); ?>" alt="<?php echo htmlspecialchars($item['item_name']); ?>">
                            </div>
                            <div class="item-details" style="margin-top: 5px;">
                                <h4><?php echo htmlspecialchars($item['item_name']); ?></h4>
                                <p><?php echo htmlspecialchars($item['item_category']); ?></p>
                            </div>
                        </div>
                        
                        <div style="font-size: 0.9em; padding-left: 100px;">
                            <p>Resolved by: <strong><?php echo htmlspecialchars($item['claimant_name']); ?></strong></p>
                            <p>Course/Section: <?php echo htmlspecialchars($item['claimant_course_code'] ?? 'N/A'); ?> / <?php echo htmlspecialchars($item['claimant_section_name'] ?? 'N/A'); ?></p>
                            <p>Resolved Date: <?php echo htmlspecialchars($item['resolved_date']); ?></p>
                            <p>Pick-up Location: <?php echo htmlspecialchars($item['pick_up_location']); ?></p>
                        </div>
                    </div>

                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <footer class="footer">
        Lost and Found Management System 2025.
    </footer>

    <script>
        /**
         * Triggers a form submission with the 'action=download' parameter
         * while keeping the current filter in place.
         */
        function triggerDownload() {
            const period = document.getElementById('period-filter').value;
            let url = 'admin-resolved-cases.php?action=download';
            
            if (period) {
                url += '&period=' + period;
            }
            
            window.location.href = url;
        }
    </script>
</body>
</html>