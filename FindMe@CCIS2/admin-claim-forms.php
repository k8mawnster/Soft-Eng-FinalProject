<?php
require_once dirname(__FILE__) . '/includes/db_connect.php';
// check_login('Admin'); 

// Function to fetch all PENDING claims
function get_pending_claims($db) {
    $stmt = $db->query("
        SELECT 
            c.claim_id, c.claim_date, c.proof_description, c.proof_photo_url,
            c.claimer_full_name, c.claim_status,
            
            i.item_id, i.name AS item_name, i.image_url AS item_image,
            i.item_status AS item_found_status, i.last_known_location,
            
            u.full_name AS claimant_name, u.student_id AS claimant_id, 
            u.email AS claimant_email, u.phone_number AS claimant_phone,
            u.section_name AS claimant_section, 
            co.course_code AS claimant_course

        FROM claims c
        JOIN items i ON c.item_id = i.item_id
        JOIN users u ON c.claimed_by_user_id = u.user_id
        LEFT JOIN courses co ON u.course_id = co.course_id

        -- CRITICAL FILTER: Only show claims that need verification
        WHERE c.claim_status = 'Pending' 
        ORDER BY c.claim_date ASC
    ");
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$pending_claims = get_pending_claims($db);
$pending_count = count($pending_claims);

// Pass data to JS for quick modal population
$pending_claims_json = json_encode($pending_claims);

// Mock data structure needed for JS modal population
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Claim Forms</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>

    <!-- CUSTOM HEADER -->
    <header class="navbar">
        <div class="logo-area">
            <img src="img/logo.png" alt="FindMe@CCIS Logo" class="logo-image">
            <div class="logo-text">
                <h1>FindMe@CCIS</h1>
                <h3>Lost and Found Management System</h3>
            </div>
        </div>
        <div class="user-area">
            <i class="fas fa-cog"></i>
            <i class="fas fa-user-circle"></i>
            <span>Admin User</span> 
        </div>
    </header>

    <!-- MAIN CONTENT WRAPPER -->
    <div class="main-content-wrapper">
        <div class="admin-list-container">
            
            <a href="admin-dashboard.php" class="back-link" style="margin-bottom: 25px; display: inline-flex;">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>

            <div class="page-header-text">
                <h2>CLAIM FORMS</h2>
                <p>Review and verify item claim requests</p>
            </div>


            <!-- CLAIM ITEM LIST (PHP LOOP) -->
            <?php if ($pending_count === 0): ?>
                <p style="text-align: center; margin-top: 20px; color: #666;">No pending claim forms to review.</p>
            <?php else: ?>
                <?php foreach ($pending_claims as $claim): ?>
                <div class="admin-item-card">
                    <div class="admin-item-details">
                        <div class="item-image-box">
                            <img src="<?php echo htmlspecialchars($claim['item_image']); ?>" alt="<?php echo htmlspecialchars($claim['item_name']); ?>">
                        </div>
                        <div class="item-details">
                            <h4><?php echo htmlspecialchars($claim['item_name']); ?></h4>
                            <p><?php echo htmlspecialchars($claim['item_category']); ?></p>
                            <!-- Claim specific details -->
                            <p style="margin-top: 8px;">Claimant: <strong><?php echo htmlspecialchars($claim['claimer_full_name']); ?></strong></p>
                            <p>E-mail: <?php echo htmlspecialchars($claim['claimer_email']); ?></p>
                            <p>Course: <?php echo htmlspecialchars($claim['claimant_course']); ?></p>
                            <div class="item-meta" style="margin-top: 5px;">
                                <span><i class="fas fa-calendar-alt"></i> <?php echo htmlspecialchars($claim['claim_date_formatted']); ?></span>
                            </div>
                        </div>
                    </div>

                    <div class="admin-actions">
                        <span class="status-tag tag-pending-verification" style="min-width: 150px;">Pending Verification</span>
                        
                        <!-- Buttons call JS functions with the dynamic Claim ID -->
                        <button class="btn-view-details" onclick="showClaimDetailsModal(<?php echo $claim['id']; ?>)">View Details</button>
                        <button class="btn-approve" onclick="showApproveConfirmation(<?php echo $claim['id']; ?>, '<?php echo htmlspecialchars($claim['item_name']); ?>', '<?php echo htmlspecialchars($claim['claimer_full_name']); ?>')"><i class="fas fa-check"></i> Approved</button>
                        <button class="btn-reject" onclick="showRejectConfirmation(<?php echo $claim['id']; ?>, '<?php echo htmlspecialchars($claim['item_name']); ?>', '<?php echo htmlspecialchars($claim['claimer_full_name']); ?>')"><i class="fas fa-times"></i> Reject</button>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- FOOTER -->
    <footer class="footer">
        Lost and Found Management System 2025.
    </footer>

    <!-- MODALS AND JS -->
    <div id="claimDetailsModal" class="modal-backdrop">
        <div class="modal-content modal-details">
            <div class="details-header">
                <h3>Claim Details</h3>
                <i class="fas fa-times" style="cursor: pointer;" onclick="closeModal('claimDetailsModal')"></i>
            </div>
            <div id="claim-details-body">
                <!-- Content Populated by JS -->
                <p>Loading claim details...</p>
            </div>
        </div>
    </div>
    
    <div id="approveConfirmationModal" class="modal-backdrop modal-confirmation">
        <div class="modal-content" style="max-width: 400px;">
            <i class="fas fa-times" style="position: absolute; top: 15px; right: 15px; cursor: pointer;" onclick="closeModal('approveConfirmationModal')"></i>
            <h3>Confirmation</h3>
            <p id="approve-claim-confirm-text">Are you sure you want to approve the claim for "Item Name" by Claimant Name?</p>
            <div class="modal-actions" style="justify-content: center;">
                <button class="btn-modal-ok btn-approve" onclick="confirmApprovalAndShowPickup()">Approve</button>
                <button class="btn-modal-exit" onclick="closeModal('approveConfirmationModal')">Cancel</button>
            </div>
            <input type="hidden" id="approve-claim-id">
        </div>
    </div>

    <div id="rejectConfirmationModal" class="modal-backdrop modal-confirmation">
        <div class="modal-content" style="max-width: 400px;">
            <i class="fas fa-times" style="position: absolute; top: 15px; right: 15px; cursor: pointer;" onclick="closeModal('rejectConfirmationModal')"></i>
            <h3>Confirmation</h3>
            <p id="reject-claim-confirm-text">Are you sure you want to reject the claim for "Item Name" by Claimant Name?</p>
            <div class="modal-actions" style="justify-content: center;">
                <button class="btn-modal-ok btn-reject" style="background-color: var(--color-red); flex: 1;" onclick="processClaimAction('reject')">Reject</button> 
                <button class="btn-modal-exit" onclick="closeModal('rejectConfirmationModal')">Cancel</button>
            </div>
            <input type="hidden" id="reject-claim-id">
        </div>
    </div>
    
    <div id="setPickupModal" class="modal-backdrop modal-set-pickup">
        <div class="modal-content">
            <i class="fas fa-times" style="position: absolute; top: 15px; right: 15px; cursor: pointer;" onclick="closeModal('setPickupModal')"></i>
            
            <div class="pickup-approval-banner">
                Approving Claim for: <strong id="pickup-item-name"></strong>
                <span>Claimant: <span id="pickup-claimant-name"></span></span>
            </div>

            <form id="pickupForm">
                <div class="pickup-details-box">
                    <div class="form-group">
                        <label>Pick-up Location</label>
                        <div class="static-info">Lost and Found Office, CCIS</div>
                    </div>
                    <div class="form-group">
                        <label for="pickup-date">Pick-up Date</label>
                        <input type="text" id="pickup-date" placeholder="dd/mm/yy" required maxlength="8" onkeyup="formatDate(this)">
                    </div>
                    <div class="form-group">
                        <label for="pickup-time">Pick-up Time</label>
                        <input type="text" id="pickup-time" placeholder="9:00 am - 10:00 am" value="9:00 am - 10:00 am" required>
                    </div>
                    <div class="form-group">
                        <label>Requirements</label>
                        <div class="static-info">School ID</div>
                    </div>
                </div>
                
                <div class="form-actions" style="justify-content: center;">
                    <button type="button" class="btn-approve-pickup" onclick="processClaimAction('set_pickup')">Approve & Set Pick-up</button>
                    <button type="button" class="btn-reject-pickup" onclick="closeModal('setPickupModal')">Cancel</button>
                </div>
            </form>
            <input type="hidden" id="pickup-claim-id">
        </div>
    </div>


    <script>
        const pendingClaimsData = <?php echo json_encode($pending_claims); ?>;
        
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }

        // JS for Date Formatting (reused from Report Lost Item page)
        function formatDate(input) {
            let value = input.value.replace(/\D/g, ''); // Remove non-digits
            let formatted = '';
            
            if (value.length >= 1) {
                formatted += value.substring(0, 2);
            }
            if (value.length >= 3) {
                formatted += '/' + value.substring(2, 4);
            }
            if (value.length >= 5) {
                formatted += '/' + value.substring(4, 6);
            }
            
            input.value = formatted;
        }

        function getClaimDetailsById(id) {
            return pendingClaimsData.find(c => c.id === id);
        }

        // --- Modals for Confirmation ---
        
        function showApproveConfirmation(id, item_name, claimant_name) {
            document.getElementById('approve-claim-id').value = id;
            document.getElementById('approve-claim-confirm-text').innerHTML = `Are you sure you want to approve the claim for "<strong>${item_name}</strong>" by ${claimant_name}?`;
            document.getElementById('approveConfirmationModal').style.display = 'flex';
        }

        function showRejectConfirmation(id, item_name, claimant_name) {
            document.getElementById('reject-claim-id').value = id;
            document.getElementById('reject-claim-confirm-text').innerHTML = `Are you sure you want to reject the claim for "<strong>${item_name}</strong>" by ${claimant_name}?`;
            document.getElementById('rejectConfirmationModal').style.display = 'flex';
        }

        function confirmApprovalAndShowPickup() {
            const claimId = parseInt(document.getElementById('approve-claim-id').value);
            const claim = getClaimDetailsById(claimId);
            
            if (!claim) return;

            closeModal('approveConfirmationModal');
            
            // Load dynamic data into pickup modal
            document.getElementById('pickup-claim-id').value = claimId;
            document.getElementById('pickup-item-name').textContent = claim.item_name;
            document.getElementById('pickup-claimant-name').textContent = claim.claimer_full_name;
            document.getElementById('setPickupModal').style.display = 'flex';
        }
        
        // --- Claim Details Modal (Uses local array for View Details) ---

        async function showClaimDetailsModal(id) {
            const claim = getClaimDetailsById(id);
            const body = document.getElementById('claim-details-body');
            
            if (!claim) {
                body.innerHTML = '<p>Claim details not found.</p>';
                document.getElementById('claimDetailsModal').style.display = 'flex';
                return;
            }

            body.innerHTML = `
                <div class="details-image" style="height: auto;">
                    <img src="${claim.item_image}" alt="${claim.item_name}" style="max-height: 250px;">
                </div>
                <div class="details-content" style="padding-top: 15px;">
                    <h4 style="font-size: 1.3em;">${claim.item_name}</h4>
                    <div class="detail-row"><i class="fas fa-folder"></i><span>Category: ${claim.item_category}</span></div>

                    <h4 style="margin-top: 15px; border-top: 1px solid #eee; padding-top: 10px;">Claimant Information</h4>
                    <div class="detail-row">Name: <strong>${claim.claimer_full_name}</strong></div>
                    <div class="detail-row">E-mail: ${claim.claimer_email}</div>
                    <div class="detail-row">Course: ${claim.claimant_course}</div>
                    <div class="detail-row">Claim Date: ${claim.claim_date_formatted}</div>

                    <h4 style="margin-top: 15px; border-top: 1px solid #eee; padding-top: 10px;">Proof of Ownership</h4>
                    <p>${claim.proof_description}</p>
                    <a href="${claim.proof_photo_url}" target="_blank" style="color: var(--color-blue-dark); text-decoration: underline; font-size: 0.9em;">View Proof Photo</a>
                </div>
            `;
            document.getElementById('claimDetailsModal').style.display = 'flex';
        }


        // --- Final Action Processor (AJAX implementation) ---

        async function processClaimAction(actionType) {
            let claimId = (actionType === 'set_pickup') ? 
                document.getElementById('pickup-claim-id').value : 
                document.getElementById('reject-claim-id').value;
            
            let pickupDate = '';
            let pickupTime = '';

            if (actionType === 'set_pickup') {
                pickupDate = document.getElementById('pickup-date').value;
                pickupTime = document.getElementById('pickup-time').value;

                if (!pickupDate || !pickupTime) {
                    alert('Please enter both pick-up date and time.');
                    return;
                }
                closeModal('setPickupModal');

            } else if (actionType === 'reject') {
                closeModal('rejectConfirmationModal');
            } else {
                return;
            }

            // Show 'Processing' state
            const modalId = (actionType === 'set_pickup') ? 'setPickupModal' : 'rejectConfirmationModal';
            const actionButton = document.querySelector(`#${modalId} .btn-approve-pickup, .btn-reject`);
            if (actionButton) {
                actionButton.textContent = 'Processing...';
                actionButton.disabled = true;
            }
            
            try {
                const response = await fetch('api/claim_action.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({
                        id: claimId,
                        action: actionType,
                        date: pickupDate,
                        time: pickupTime
                    })
                });

                const result = await response.json();

                if (result.success) {
                    alert(`Claim ${claimId} successfully processed.`);
                    window.location.reload(); 
                } else {
                    alert(`Error processing claim: ${result.message}`);
                    window.location.reload(); 
                }
            } catch (error) {
                alert(`Network error during claim action: ${error.message}`);
                window.location.reload(); 
            }
        }
    </script>
</body>
</html>