<?php
require_once '../config.php';
requireRole('worker');

$complaint_id = $_GET['id'] ?? 0;

// Get worker details
$stmt = $pdo->prepare("SELECT * FROM workers WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$worker = $stmt->fetch();

if (!$worker) {
    redirect('dashboard.php', 'Worker profile not found', 'error');
}

// Get assignment details
$stmt = $pdo->prepare("
    SELECT ca.*, c.*, u.full_name, u.phone, u.address, u.email
    FROM complaint_assignments ca
    JOIN complaints c ON ca.complaint_id = c.id
    JOIN users u ON c.user_id = u.id
    WHERE ca.complaint_id = ? AND ca.worker_id = ?
");
$stmt->execute([$complaint_id, $worker['id']]);
$assignment = $stmt->fetch();

if (!$assignment) {
    redirect('dashboard.php', 'Complaint not found or not assigned to you', 'error');
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $status = $_POST['status'];
    $comment = $_POST['comment'] ?? '';
    $work_notes = $_POST['work_notes'] ?? '';
    $image_path = null;

    // Handle image upload
    if (isset($_FILES['work_image']) && $_FILES['work_image']['error'] === UPLOAD_ERR_OK) {
        $allowed_types = ['image/jpeg', 'image/png', 'image/jpg', 'image/gif'];
        $file_type = $_FILES['work_image']['type'];
        
        if (in_array($file_type, $allowed_types)) {
            $upload_dir = '../uploads/work_updates/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            $file_extension = pathinfo($_FILES['work_image']['name'], PATHINFO_EXTENSION);
            $file_name = 'work_' . $complaint_id . '_' . time() . '.' . $file_extension;
            $target_path = $upload_dir . $file_name;
            
            if (move_uploaded_file($_FILES['work_image']['tmp_name'], $target_path)) {
                $image_path = 'uploads/work_updates/' . $file_name;
            }
        } else {
            $error = "Invalid file type. Only JPG, PNG and GIF are allowed.";
        }
    }

    try {
        $pdo->beginTransaction();

        // Update assignment status
        $completed_date = ($status == 'completed') ? date('Y-m-d H:i:s') : null;
        
        $stmt = $pdo->prepare("
            UPDATE complaint_assignments 
            SET status = ?, completed_date = ?, notes = CONCAT(notes, '\n', ?)
            WHERE complaint_id = ? AND worker_id = ?
        ");
        $stmt->execute([$status, $completed_date, $work_notes, $complaint_id, $worker['id']]);

        // Update complaint status
        $complaint_status = $status == 'completed' ? 'resolved' : 
                           ($status == 'started' ? 'in_progress' : $status);
        
        $stmt = $pdo->prepare("UPDATE complaints SET status = ? WHERE id = ?");
        $stmt->execute([$complaint_status, $complaint_id]);

        // Add update record
        $update_comment = $comment;
        if ($work_notes) {
            $update_comment .= "\n\nWork Notes: " . $work_notes;
        }
        
        $stmt = $pdo->prepare("
            INSERT INTO complaint_updates (complaint_id, user_id, status, comment, image_path) 
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([$complaint_id, $_SESSION['user_id'], $status, $update_comment, $image_path]);

        // Send notification to user
        $message = "Your complaint #{$assignment['complaint_number']} has been updated to: " . ucfirst($status);
        if ($comment) {
            $message .= "\n\nUpdate: " . $comment;
        }
        
        $stmt = $pdo->prepare("
            INSERT INTO notifications (user_id, title, message, type) 
            VALUES (?, 'Complaint Update', ?, 'complaint_update')
        ");
        $stmt->execute([$assignment['user_id'], $message]);

        // If completed, send completion notification
        if ($status == 'completed') {
            $feedback_message = "Your complaint #{$assignment['complaint_number']} has been resolved. Please provide your feedback.";
            $stmt = $pdo->prepare("
                INSERT INTO notifications (user_id, title, message, type) 
                VALUES (?, 'Complaint Resolved', ?, 'feedback_request')
            ");
            $stmt->execute([$assignment['user_id'], $feedback_message]);
        }

        // Log activity
        $stmt = $pdo->prepare("
            INSERT INTO activity_logs (user_id, action, details, ip_address) 
            VALUES (?, 'Updated Complaint', ?, ?)
        ");
        $details = "Updated complaint #{$assignment['complaint_number']} status to $status";
        $stmt->execute([$_SESSION['user_id'], $details, $_SERVER['REMOTE_ADDR']]);

        $pdo->commit();

        $_SESSION['success'] = "Complaint updated successfully!";
        header("Location: dashboard.php");
        exit;

    } catch(Exception $e) {
        $pdo->rollBack();
        $error = "Failed to update complaint: " . $e->getMessage();
    }
}

// Get previous updates
$stmt = $pdo->prepare("
    SELECT * FROM complaint_updates 
    WHERE complaint_id = ? 
    ORDER BY created_at DESC
");
$stmt->execute([$complaint_id]);
$updates = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Update Complaint #<?php echo $assignment['complaint_number']; ?></title>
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
        .update-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        .info-label {
            color: #64748b;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 5px;
        }
        .info-value {
            color: #1e293b;
            font-size: 16px;
            font-weight: 500;
        }
        .status-badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
        }
        .update-timeline {
            max-height: 300px;
            overflow-y: auto;
            padding-right: 10px;
        }
        .timeline-item {
            padding: 15px;
            border-left: 3px solid #667eea;
            background: #f8fafc;
            margin-bottom: 15px;
            border-radius: 0 8px 8px 0;
        }
        .timeline-item.completed {
            border-left-color: #10b981;
        }
        .timeline-item.started {
            border-left-color: #f59e0b;
        }
        .timeline-time {
            font-size: 11px;
            color: #94a3b8;
            margin-bottom: 5px;
        }
        .timeline-status {
            font-weight: 600;
            margin-bottom: 5px;
        }
        .preview-image {
            max-width: 200px;
            max-height: 200px;
            border-radius: 8px;
            margin-top: 10px;
            cursor: pointer;
        }
        .action-btn {
            padding: 12px 30px;
            border-radius: 8px;
            font-weight: 600;
        }
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
        }
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102,126,234,0.4);
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    
    <div class="main-content">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="fas fa-edit me-2"></i>Update Complaint</h2>
            <a href="dashboard.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left me-2"></i>Back to Dashboard
            </a>
        </div>

        <?php if (isset($error)): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>

        <!-- Complaint Header -->
        <div class="complaint-header">
            <div class="row">
                <div class="col-md-8">
                    <h4 class="mb-3">Complaint #<?php echo $assignment['complaint_number']; ?></h4>
                    <h5 class="mb-3"><?php echo $assignment['title']; ?></h5>
                    <p class="text-muted"><?php echo nl2br($assignment['description']); ?></p>
                    
                    <div class="row mt-4">
                        <div class="col-md-4">
                            <div class="info-label">Category</div>
                            <div class="info-value"><?php echo ucfirst($assignment['category']); ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="info-label">Priority</div>
                            <div class="info-value">
                                <span class="badge bg-<?php 
                                    echo $assignment['priority'] == 'urgent' ? 'danger' : 
                                        ($assignment['priority'] == 'high' ? 'warning' : 'secondary'); 
                                ?>"><?php echo ucfirst($assignment['priority']); ?></span>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="info-label">Current Status</div>
                            <div class="info-value">
                                <span class="status-badge status-<?php echo $assignment['status']; ?>">
                                    <?php echo ucfirst($assignment['status']); ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card bg-light">
                        <div class="card-body">
                            <h6 class="card-title">User Information</h6>
                            <p class="mb-2"><i class="fas fa-user me-2"></i><?php echo $assignment['full_name']; ?></p>
                            <p class="mb-2"><i class="fas fa-phone me-2"></i><?php echo $assignment['phone']; ?></p>
                            <p class="mb-2"><i class="fas fa-envelope me-2"></i><?php echo $assignment['email']; ?></p>
                            <p class="mb-0"><i class="fas fa-map-marker-alt me-2"></i><?php echo $assignment['address']; ?></p>
                        </div>
                    </div>
                    
                    <div class="mt-3">
                        <div class="info-label">Location</div>
                        <div class="info-value"><?php echo $assignment['location_address']; ?></div>
                        <?php if($assignment['landmark']): ?>
                            <small class="text-muted">Landmark: <?php echo $assignment['landmark']; ?></small>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <!-- Update Form -->
            <div class="col-md-7">
                <div class="update-card">
                    <h5 class="mb-4"><i class="fas fa-pen me-2 text-primary"></i>Update Progress</h5>
                    
                    <form method="POST" enctype="multipart/form-data" id="updateForm">
                        <div class="mb-4">
                            <label class="form-label fw-bold">Update Status</label>
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="status" 
                                               id="statusAccepted" value="accepted" 
                                               <?php echo $assignment['status'] == 'assigned' ? 'checked' : ''; ?>
                                               <?php echo $assignment['status'] != 'assigned' ? 'disabled' : ''; ?>>
                                        <label class="form-check-label" for="statusAccepted">
                                            <i class="fas fa-check-circle text-success me-1"></i>Accept
                                        </label>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="status" 
                                               id="statusStarted" value="started"
                                               <?php echo in_array($assignment['status'], ['accepted', 'started']) ? 'checked' : ''; ?>
                                               <?php echo !in_array($assignment['status'], ['accepted', 'started']) ? 'disabled' : ''; ?>>
                                        <label class="form-check-label" for="statusStarted">
                                            <i class="fas fa-play-circle text-primary me-1"></i>Start Work
                                        </label>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="status" 
                                               id="statusCompleted" value="completed"
                                               <?php echo $assignment['status'] == 'started' ? '' : 'disabled'; ?>>
                                        <label class="form-check-label" for="statusCompleted">
                                            <i class="fas fa-check-double text-success me-1"></i>Complete
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold">Update Message</label>
                            <textarea class="form-control" name="comment" rows="3" 
                                      placeholder="Describe what you have done..." required></textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold">Work Notes (Internal)</label>
                            <textarea class="form-control" name="work_notes" rows="2" 
                                      placeholder="Any internal notes about the work..."></textarea>
                            <small class="text-muted">These notes won't be visible to the user</small>
                        </div>

                        <div class="mb-4">
                            <label class="form-label fw-bold">Upload Work Photo</label>
                            <input type="file" class="form-control" name="work_image" accept="image/*" id="workImage">
                            <small class="text-muted">Upload a photo of your work (JPG, PNG, GIF)</small>
                            <div id="imagePreview" class="mt-2"></div>
                        </div>

                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary action-btn" id="submitBtn">
                                <i class="fas fa-save me-2"></i>Update Complaint
                            </button>
                            <a href="dashboard.php" class="btn btn-secondary action-btn">Cancel</a>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Update History -->
            <div class="col-md-5">
                <div class="update-card">
                    <h5 class="mb-4"><i class="fas fa-history me-2 text-info"></i>Update History</h5>
                    
                    <?php if(empty($updates)): ?>
                        <p class="text-muted text-center py-4">No updates yet</p>
                    <?php else: ?>
                        <div class="update-timeline">
                            <?php foreach($updates as $update): ?>
                            <div class="timeline-item <?php echo $update['status']; ?>">
                                <div class="timeline-time">
                                    <i class="far fa-clock me-1"></i>
                                    <?php echo date('d M Y H:i', strtotime($update['created_at'])); ?>
                                </div>
                                <div class="timeline-status">
                                    <span class="badge bg-<?php 
                                        echo $update['status'] == 'completed' ? 'success' : 
                                            ($update['status'] == 'started' ? 'warning' : 
                                            ($update['status'] == 'accepted' ? 'info' : 'secondary')); 
                                    ?>">
                                        <?php echo ucfirst($update['status']); ?>
                                    </span>
                                </div>
                                <?php if($update['comment']): ?>
                                    <p class="mt-2 mb-1"><?php echo nl2br($update['comment']); ?></p>
                                <?php endif; ?>
                                <?php if($update['image_path']): ?>
                                    <img src="../<?php echo $update['image_path']; ?>" 
                                         class="preview-image" 
                                         onclick="window.open(this.src)" 
                                         alt="Update Image">
                                <?php endif; ?>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Image Preview Modal -->
    <div class="modal fade" id="imageModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Work Image Preview</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center">
                    <img src="" id="modalImage" class="img-fluid" alt="Preview">
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Image preview
        document.getElementById('workImage').addEventListener('change', function(e) {
            const preview = document.getElementById('imagePreview');
            preview.innerHTML = '';
            
            const file = e.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const img = document.createElement('img');
                    img.src = e.target.result;
                    img.className = 'preview-image';
                    img.onclick = function() {
                        document.getElementById('modalImage').src = this.src;
                        new bootstrap.Modal(document.getElementById('imageModal')).show();
                    };
                    preview.appendChild(img);
                };
                reader.readAsDataURL(file);
            }
        });

        // Form validation
        document.getElementById('updateForm').addEventListener('submit', function(e) {
            const status = document.querySelector('input[name="status"]:checked');
            const comment = document.querySelector('textarea[name="comment"]').value;
            
            if (!status) {
                e.preventDefault();
                alert('Please select a status update');
                return false;
            }
            
            if (!comment.trim()) {
                e.preventDefault();
                alert('Please enter an update message');
                return false;
            }
            
            if (confirm('Are you sure you want to submit this update?')) {
                document.getElementById('submitBtn').disabled = true;
                document.getElementById('submitBtn').innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Updating...';
                return true;
            } else {
                e.preventDefault();
                return false;
            }
        });

        // Enable/disable options based on current status
        const currentStatus = '<?php echo $assignment['status']; ?>';
        const radios = document.querySelectorAll('input[name="status"]');
        
        radios.forEach(radio => {
            if (currentStatus === 'assigned' && radio.value === 'accepted') {
                radio.disabled = false;
            } else if (currentStatus === 'accepted' && (radio.value === 'started' || radio.value === 'accepted')) {
                radio.disabled = false;
            } else if (currentStatus === 'started' && (radio.value === 'completed' || radio.value === 'started')) {
                radio.disabled = false;
            } else if (radio.value !== currentStatus) {
                radio.disabled = true;
            }
        });
    </script>

    <style>
        .status-assigned { background: #fff3cd; color: #856404; }
        .status-accepted { background: #cce5ff; color: #004085; }
        .status-started { background: #d1ecf1; color: #0c5460; }
        .status-completed { background: #d4edda; color: #155724; }
        
        .preview-image {
            max-width: 150px;
            max-height: 150px;
            border-radius: 5px;
            cursor: pointer;
            transition: transform 0.3s;
        }
        .preview-image:hover {
            transform: scale(1.05);
        }
    </style>
</body>
</html>