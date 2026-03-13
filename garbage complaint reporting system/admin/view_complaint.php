<?php
require_once '../config.php';
requireRole('admin');

$id = $_GET['id'] ?? 0;

// Get complaint details with user information
$stmt = $pdo->prepare("
    SELECT c.*, 
           u.full_name, u.email, u.phone, u.address as user_address,
           u.profile_image as user_image
    FROM complaints c 
    JOIN users u ON c.user_id = u.id 
    WHERE c.id = ?
");
$stmt->execute([$id]);
$complaint = $stmt->fetch();

if (!$complaint) {
    redirect('all_complaints.php', 'Complaint not found', 'error');
}

// Get assignment details with worker info
$stmt = $pdo->prepare("
    SELECT ca.*, 
           w.full_name as worker_name, 
           w.worker_id, 
           w.phone as worker_phone,
           w.area_assigned as worker_area
    FROM complaint_assignments ca 
    JOIN workers w ON ca.worker_id = w.id 
    WHERE ca.complaint_id = ?
    ORDER BY ca.assigned_date DESC
");
$stmt->execute([$id]);
$assignments = $stmt->fetchAll();

// Get all updates with user info
$stmt = $pdo->prepare("
    SELECT cu.*, u.full_name, u.role
    FROM complaint_updates cu 
    JOIN users u ON cu.user_id = u.id 
    WHERE cu.complaint_id = ? 
    ORDER BY cu.created_at DESC
");
$stmt->execute([$id]);
$updates = $stmt->fetchAll();

// Get feedback if any
$stmt = $pdo->prepare("
    SELECT f.*, u.full_name 
    FROM feedback f
    JOIN users u ON f.user_id = u.id
    WHERE f.complaint_id = ?
");
$stmt->execute([$id]);
$feedback = $stmt->fetch();

// Handle status update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $new_status = $_POST['status'];
    $comment = $_POST['comment'] ?? '';
    
    try {
        $pdo->beginTransaction();
        
        // Update complaint status
        $stmt = $pdo->prepare("UPDATE complaints SET status = ? WHERE id = ?");
        $stmt->execute([$new_status, $id]);
        
        // Add update record
        $stmt = $pdo->prepare("
            INSERT INTO complaint_updates (complaint_id, user_id, status, comment) 
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$id, $_SESSION['user_id'], $new_status, $comment]);
        
        // If there's an active assignment, update it too
        if (!empty($assignments)) {
            $assignment_status = $new_status == 'resolved' ? 'completed' : 
                                ($new_status == 'in_progress' ? 'started' : $new_status);
            $stmt = $pdo->prepare("
                UPDATE complaint_assignments 
                SET status = ?,
                    completed_date = CASE WHEN ? = 'completed' THEN NOW() ELSE completed_date END
                WHERE complaint_id = ? AND status != 'completed'
            ");
            $stmt->execute([$assignment_status, $assignment_status, $id]);
        }
        
        // Send notification to user
        $message = "Your complaint #{$complaint['complaint_number']} status updated to: " . ucfirst($new_status);
        $stmt = $pdo->prepare("
            INSERT INTO notifications (user_id, title, message, type) 
            VALUES (?, 'Complaint Status Updated', ?, 'complaint_update')
        ");
        $stmt->execute([$complaint['user_id'], $message]);
        
        // Log activity
        $stmt = $pdo->prepare("
            INSERT INTO activity_logs (user_id, action, details, ip_address) 
            VALUES (?, 'Updated Complaint Status', ?, ?)
        ");
        $details = "Updated complaint #{$complaint['complaint_number']} status to $new_status";
        $stmt->execute([$_SESSION['user_id'], $details, $_SERVER['REMOTE_ADDR']]);
        
        $pdo->commit();
        
        redirect("view_complaint.php?id=$id", 'Status updated successfully', 'success');
    } catch(Exception $e) {
        $pdo->rollBack();
        $error = "Failed to update status: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Complaint #<?php echo $complaint['complaint_number']; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body {
            background: #f4f6f9;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .main-content {
            padding: 30px;
            margin-left: 280px;
        }
        .complaint-header {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        .complaint-number {
            font-size: 28px;
            font-weight: 700;
            color: #1e293b;
        }
        .status-badge-large {
            padding: 10px 25px;
            border-radius: 30px;
            font-size: 16px;
            font-weight: 600;
        }
        .info-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        .info-label {
            color: #64748b;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 5px;
        }
        .info-value {
            color: #1e293b;
            font-size: 16px;
            font-weight: 500;
        }
        .timeline {
            position: relative;
            padding-left: 40px;
        }
        .timeline-item {
            position: relative;
            padding-bottom: 35px;
        }
        .timeline-item:before {
            content: '';
            position: absolute;
            left: -30px;
            top: 0;
            width: 2px;
            height: 100%;
            background: #e2e8f0;
        }
        .timeline-item:last-child:before {
            display: none;
        }
        .timeline-dot {
            position: absolute;
            left: -36px;
            top: 0;
            width: 14px;
            height: 14px;
            border-radius: 50%;
            background: #667eea;
            border: 3px solid white;
            box-shadow: 0 0 0 2px #667eea;
        }
        .timeline-dot.completed {
            background: #10b981;
            box-shadow: 0 0 0 2px #10b981;
        }
        .timeline-content {
            background: #f8fafc;
            border-radius: 10px;
            padding: 20px;
        }
        .action-btn {
            padding: 12px 25px;
            border-radius: 8px;
            font-weight: 600;
            margin-right: 10px;
        }
        .attachment-image {
            max-width: 200px;
            max-height: 200px;
            border-radius: 8px;
            cursor: pointer;
            transition: transform 0.3s;
        }
        .attachment-image:hover {
            transform: scale(1.05);
        }
        .modal-image {
            max-width: 100%;
            max-height: 80vh;
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    
    <div class="main-content">
        <!-- Header -->
        <div class="complaint-header d-flex justify-content-between align-items-center">
            <div>
                <h2 class="complaint-number">#<?php echo $complaint['complaint_number']; ?></h2>
                <p class="text-muted mb-0">
                    <i class="far fa-calendar me-2"></i>Filed on <?php echo date('F j, Y \a\t g:i A', strtotime($complaint['created_at'])); ?>
                </p>
            </div>
            <div>
                <span class="status-badge-large status-<?php echo $complaint['status']; ?>">
                    <?php echo ucfirst($complaint['status']); ?>
                </span>
            </div>
        </div>

        <?php if (isset($error)): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>

        <?php if (isset($_SESSION['flash_message'])): ?>
            <div class="alert alert-<?php echo $_SESSION['flash_type'] ?? 'success'; ?>">
                <?php 
                echo $_SESSION['flash_message']; 
                unset($_SESSION['flash_message'], $_SESSION['flash_type']);
                ?>
            </div>
        <?php endif; ?>

        <!-- Action Buttons -->
        <div class="mb-4">
            <a href="all_complaints.php" class="btn btn-secondary action-btn">
                <i class="fas fa-arrow-left me-2"></i>Back to List
            </a>
            <a href="assign_complaint.php?id=<?php echo $id; ?>" class="btn btn-primary action-btn">
                <i class="fas fa-tasks me-2"></i>Assign to Worker
            </a>
            <button class="btn btn-warning action-btn" data-bs-toggle="modal" data-bs-target="#updateStatusModal">
                <i class="fas fa-edit me-2"></i>Update Status
            </button>
            <button class="btn btn-danger action-btn" onclick="confirmDelete()">
                <i class="fas fa-trash me-2"></i>Delete Complaint
            </button>
        </div>

        <div class="row">
            <!-- Complaint Details -->
            <div class="col-md-8">
                <div class="info-card">
                    <h5 class="mb-4">Complaint Details</h5>
                    <div class="row">
                        <div class="col-md-12 mb-4">
                            <div class="info-label">Title</div>
                            <div class="info-value"><?php echo htmlspecialchars($complaint['title']); ?></div>
                        </div>
                        <div class="col-md-12 mb-4">
                            <div class="info-label">Description</div>
                            <div class="info-value"><?php echo nl2br(htmlspecialchars($complaint['description'])); ?></div>
                        </div>
                        <div class="col-md-4 mb-4">
                            <div class="info-label">Category</div>
                            <div class="info-value">
                                <span class="badge bg-info">
                                    <?php echo str_replace('_', ' ', ucfirst($complaint['category'])); ?>
                                </span>
                            </div>
                        </div>
                        <div class="col-md-4 mb-4">
                            <div class="info-label">Priority</div>
                            <div class="info-value">
                                <span class="badge bg-<?php 
                                    echo $complaint['priority'] == 'urgent' ? 'danger' : 
                                        ($complaint['priority'] == 'high' ? 'warning' : 'secondary'); 
                                ?>">
                                    <?php echo ucfirst($complaint['priority']); ?>
                                </span>
                            </div>
                        </div>
                        <div class="col-md-4 mb-4">
                            <div class="info-label">Created On</div>
                            <div class="info-value"><?php echo date('d M Y', strtotime($complaint['created_at'])); ?></div>
                        </div>
                        <div class="col-md-12 mb-4">
                            <div class="info-label">Location</div>
                            <div class="info-value">
                                <i class="fas fa-map-marker-alt text-danger me-2"></i>
                                <?php echo htmlspecialchars($complaint['location_address']); ?>
                            </div>
                        </div>
                        <?php if($complaint['landmark']): ?>
                        <div class="col-md-12 mb-4">
                            <div class="info-label">Landmark</div>
                            <div class="info-value"><?php echo htmlspecialchars($complaint['landmark']); ?></div>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <?php if($complaint['image_path']): ?>
                    <div class="mt-4">
                        <div class="info-label mb-3">Attached Image</div>
                        <img src="../<?php echo $complaint['image_path']; ?>" 
                             class="attachment-image" 
                             onclick="showImage(this.src)"
                             alt="Complaint Image">
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Timeline/Updates -->
                <div class="info-card">
                    <h5 class="mb-4">Complaint Timeline</h5>
                    <div class="timeline">
                        <?php if(empty($updates)): ?>
                            <p class="text-muted">No updates yet</p>
                        <?php else: ?>
                            <?php foreach($updates as $update): ?>
                            <div class="timeline-item">
                                <div class="timeline-dot <?php echo $update['status'] == 'resolved' ? 'completed' : ''; ?>"></div>
                                <div class="timeline-content">
                                    <div class="d-flex justify-content-between mb-2">
                                        <h6 class="mb-0">
                                            <strong><?php echo ucfirst($update['status']); ?></strong>
                                            <?php if($update['role'] == 'admin'): ?>
                                                <span class="badge bg-danger ms-2">Admin</span>
                                            <?php elseif($update['role'] == 'worker'): ?>
                                                <span class="badge bg-primary ms-2">Worker</span>
                                            <?php endif; ?>
                                        </h6>
                                        <small class="text-muted">
                                            <?php echo date('d M Y H:i', strtotime($update['created_at'])); ?>
                                        </small>
                                    </div>
                                    <?php if($update['comment']): ?>
                                        <p class="mb-2"><?php echo nl2br(htmlspecialchars($update['comment'])); ?></p>
                                    <?php endif; ?>
                                    <?php if($update['image_path']): ?>
                                        <img src="../<?php echo $update['image_path']; ?>" 
                                             class="attachment-image" 
                                             onclick="showImage(this.src)"
                                             alt="Update Image">
                                    <?php endif; ?>
                                    <small class="text-muted d-block mt-2">
                                        by <?php echo $update['full_name']; ?>
                                    </small>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Sidebar -->
            <div class="col-md-4">
                <!-- User Information -->
                <div class="info-card">
                    <h5 class="mb-4">Reporter Information</h5>
                    <div class="text-center mb-4">
                        <div class="avatar-circle mx-auto mb-3">
                            <?php echo strtoupper(substr($complaint['full_name'], 0, 2)); ?>
                        </div>
                        <h6><?php echo $complaint['full_name']; ?></h6>
                        <span class="badge bg-secondary">Citizen</span>
                    </div>
                    <div class="mb-3">
                        <div class="info-label">Email</div>
                        <div class="info-value">
                            <a href="mailto:<?php echo $complaint['email']; ?>">
                                <?php echo $complaint['email']; ?>
                            </a>
                        </div>
                    </div>
                    <div class="mb-3">
                        <div class="info-label">Phone</div>
                        <div class="info-value">
                            <a href="tel:<?php echo $complaint['phone']; ?>">
                                <?php echo $complaint['phone']; ?>
                            </a>
                        </div>
                    </div>
                    <div class="mb-3">
                        <div class="info-label">Address</div>
                        <div class="info-value"><?php echo $complaint['user_address']; ?></div>
                    </div>
                </div>

                <!-- Assignment Details -->
                <?php if(!empty($assignments)): ?>
                <div class="info-card">
                    <h5 class="mb-4">Assignment Information</h5>
                    <?php foreach($assignments as $assignment): ?>
                    <div class="assignment-item mb-4">
                        <div class="d-flex align-items-center mb-3">
                            <div class="avatar-small me-3">
                                <?php echo strtoupper(substr($assignment['worker_name'], 0, 2)); ?>
                            </div>
                            <div>
                                <h6 class="mb-0"><?php echo $assignment['worker_name']; ?></h6>
                                <small class="text-muted">ID: <?php echo $assignment['worker_id']; ?></small>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-6 mb-2">
                                <div class="info-label">Assigned Date</div>
                                <div class="info-value"><?php echo date('d M Y', strtotime($assignment['assigned_date'])); ?></div>
                            </div>
                            <div class="col-6 mb-2">
                                <div class="info-label">Status</div>
                                <div class="info-value">
                                    <span class="badge bg-<?php 
                                        echo $assignment['status'] == 'completed' ? 'success' : 
                                            ($assignment['status'] == 'in_progress' ? 'info' : 'warning'); 
                                    ?>">
                                        <?php echo ucfirst($assignment['status']); ?>
                                    </span>
                                </div>
                            </div>
                            <?php if($assignment['expected_completion']): ?>
                            <div class="col-12 mb-2">
                                <div class="info-label">Expected Completion</div>
                                <div class="info-value"><?php echo date('d M Y', strtotime($assignment['expected_completion'])); ?></div>
                            </div>
                            <?php endif; ?>
                            <?php if($assignment['completed_date']): ?>
                            <div class="col-12 mb-2">
                                <div class="info-label">Completed On</div>
                                <div class="info-value"><?php echo date('d M Y H:i', strtotime($assignment['completed_date'])); ?></div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    <a href="assign_complaint.php?id=<?php echo $id; ?>" class="btn btn-primary btn-sm w-100">
                        <i class="fas fa-exchange-alt me-2"></i>Reassign
                    </a>
                </div>
                <?php endif; ?>

                <!-- Feedback -->
                <?php if($feedback): ?>
                <div class="info-card">
                    <h5 class="mb-4">User Feedback</h5>
                    <div class="text-center mb-3">
                        <?php for($i=1; $i<=5; $i++): ?>
                            <i class="fas fa-star fa-lg <?php echo $i <= $feedback['rating'] ? 'text-warning' : 'text-muted'; ?>"></i>
                        <?php endfor; ?>
                    </div>
                    <div class="mb-3">
                        <div class="info-label">Response Time Rating</div>
                        <div class="info-value">
                            <?php for($i=1; $i<=5; $i++): ?>
                                <i class="fas fa-star fa-sm <?php echo $i <= $feedback['response_time_rating'] ? 'text-warning' : 'text-muted'; ?>"></i>
                            <?php endfor; ?>
                        </div>
                    </div>
                    <div class="mb-3">
                        <div class="info-label">Quality Rating</div>
                        <div class="info-value">
                            <?php for($i=1; $i<=5; $i++): ?>
                                <i class="fas fa-star fa-sm <?php echo $i <= $feedback['quality_rating'] ? 'text-warning' : 'text-muted'; ?>"></i>
                            <?php endfor; ?>
                        </div>
                    </div>
                    <?php if($feedback['comment']): ?>
                    <div class="mb-3">
                        <div class="info-label">Comment</div>
                        <div class="info-value"><?php echo nl2br(htmlspecialchars($feedback['comment'])); ?></div>
                    </div>
                    <?php endif; ?>
                    <small class="text-muted">Submitted on <?php echo date('d M Y', strtotime($feedback['created_at'])); ?></small>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Update Status Modal -->
    <div class="modal fade" id="updateStatusModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Update Complaint Status</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">New Status</label>
                            <select class="form-select" name="status" required>
                                <option value="pending" <?php echo $complaint['status']=='pending'?'selected':''; ?>>Pending</option>
                                <option value="assigned" <?php echo $complaint['status']=='assigned'?'selected':''; ?>>Assigned</option>
                                <option value="in_progress" <?php echo $complaint['status']=='in_progress'?'selected':''; ?>>In Progress</option>
                                <option value="resolved" <?php echo $complaint['status']=='resolved'?'selected':''; ?>>Resolved</option>
                                <option value="rejected" <?php echo $complaint['status']=='rejected'?'selected':''; ?>>Rejected</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Comment / Reason</label>
                            <textarea class="form-control" name="comment" rows="4" placeholder="Add any comments or reason for status change..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="update_status" class="btn btn-primary">Update Status</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Image Modal -->
    <div class="modal fade" id="imageModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Complaint Image</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center">
                    <img src="" id="modalImage" class="modal-image" alt="Full size image">
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function showImage(src) {
            document.getElementById('modalImage').src = src;
            new bootstrap.Modal(document.getElementById('imageModal')).show();
        }

        function confirmDelete() {
            if(confirm('Are you sure you want to delete this complaint? This action cannot be undone.')) {
                window.location.href = 'delete_complaint.php?id=<?php echo $id; ?>';
            }
        }
    </script>

    <style>
        .avatar-circle {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 32px;
            font-weight: bold;
        }
        .avatar-small {
            width: 40px;
            height: 40px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 16px;
            font-weight: bold;
        }
        .status-pending { background: #fff3cd; color: #856404; }
        .status-assigned { background: #cce5ff; color: #004085; }
        .status-in_progress { background: #d1ecf1; color: #0c5460; }
        .status-resolved { background: #d4edda; color: #155724; }
        .status-rejected { background: #f8d7da; color: #721c24; }
    </style>
</body>
</html>