<?php
require_once '../config.php';
requireRole('admin');

$complaint_id = $_GET['id'] ?? 0;
$selected_worker = $_GET['worker'] ?? 0;

// Get complaint details
$stmt = $pdo->prepare("
    SELECT c.*, u.full_name, u.email, u.phone 
    FROM complaints c 
    JOIN users u ON c.user_id = u.id 
    WHERE c.id = ?
");
$stmt->execute([$complaint_id]);
$complaint = $stmt->fetch();

if (!$complaint) {
    redirect('all_complaints.php', 'Complaint not found', 'error');
}

// Check if already assigned
$stmt = $pdo->prepare("
    SELECT ca.*, w.full_name as worker_name 
    FROM complaint_assignments ca
    JOIN workers w ON ca.worker_id = w.id
    WHERE ca.complaint_id = ? AND ca.status != 'completed'
");
$stmt->execute([$complaint_id]);
$existing_assignment = $stmt->fetch();

// Get available workers
$workers = $pdo->query("
    SELECT w.*, 
           COUNT(ca.id) as current_load,
           GROUP_CONCAT(DISTINCT ca.complaint_id) as assigned_complaints
    FROM workers w
    LEFT JOIN complaint_assignments ca ON w.id = ca.worker_id AND ca.status IN ('assigned', 'accepted', 'started')
    WHERE w.status = 'active'
    GROUP BY w.id
    ORDER BY current_load ASC, w.full_name ASC
")->fetchAll();

// Handle assignment
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $worker_id = $_POST['worker_id'];
    $expected_completion = $_POST['expected_completion'];
    $notes = $_POST['notes'] ?? '';
    
    try {
        $pdo->beginTransaction();
        
        // Create assignment
        $stmt = $pdo->prepare("
            INSERT INTO complaint_assignments (complaint_id, worker_id, assigned_by, expected_completion, notes, status) 
            VALUES (?, ?, ?, ?, ?, 'assigned')
        ");
        $stmt->execute([$complaint_id, $worker_id, $_SESSION['user_id'], $expected_completion, $notes]);
        
        // Update complaint status
        $stmt = $pdo->prepare("UPDATE complaints SET status = 'assigned' WHERE id = ?");
        $stmt->execute([$complaint_id]);
        
        // Add update record
        $stmt = $pdo->prepare("
            INSERT INTO complaint_updates (complaint_id, user_id, status, comment) 
            VALUES (?, ?, 'assigned', ?)
        ");
        $comment = "Complaint assigned to worker. Expected completion: " . date('d M Y', strtotime($expected_completion));
        $stmt->execute([$complaint_id, $_SESSION['user_id'], $comment]);
        
        // Send notification to worker
        $stmt = $pdo->prepare("SELECT user_id FROM workers WHERE id = ?");
        $stmt->execute([$worker_id]);
        $worker = $stmt->fetch();
        
        if ($worker && $worker['user_id']) {
            $message = "New complaint #{$complaint['complaint_number']} assigned to you. Expected completion: " . date('d M Y', strtotime($expected_completion));
            $stmt = $pdo->prepare("
                INSERT INTO notifications (user_id, title, message, type) 
                VALUES (?, 'New Assignment', ?, 'assignment')
            ");
            $stmt->execute([$worker['user_id'], $message]);
        }
        
        // Log activity
        $stmt = $pdo->prepare("
            INSERT INTO activity_logs (user_id, action, details, ip_address) 
            VALUES (?, 'Assigned Complaint', ?, ?)
        ");
        $details = "Assigned complaint #{$complaint['complaint_number']} to worker ID: $worker_id";
        $stmt->execute([$_SESSION['user_id'], $details, $_SERVER['REMOTE_ADDR']]);
        
        $pdo->commit();
        
        redirect('all_complaints.php', 'Complaint assigned successfully', 'success');
    } catch(Exception $e) {
        $pdo->rollBack();
        $error = "Failed to assign complaint: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assign Complaint - City Waste Management</title>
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
        .complaint-info {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        .worker-card {
            background: white;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 10px;
            cursor: pointer;
            transition: all 0.3s;
            border: 2px solid transparent;
        }
        .worker-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        .worker-card.selected {
            border-color: #667eea;
            background: #f0f4ff;
        }
        .worker-avatar {
            width: 50px;
            height: 50px;
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 20px;
            font-weight: bold;
        }
        .load-indicator {
            width: 100%;
            height: 4px;
            background: #e2e8f0;
            border-radius: 2px;
            margin-top: 8px;
        }
        .load-bar {
            height: 100%;
            background: #667eea;
            border-radius: 2px;
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    
    <div class="main-content">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="fas fa-tasks me-2"></i>Assign Complaint</h2>
            <a href="all_complaints.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left me-2"></i>Back to Complaints
            </a>
        </div>

        <?php if (isset($error)): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>

        <?php if ($existing_assignment): ?>
            <div class="alert alert-warning">
                <i class="fas fa-exclamation-triangle me-2"></i>
                This complaint is already assigned to <strong><?php echo $existing_assignment['worker_name']; ?></strong> 
                with status: <?php echo ucfirst($existing_assignment['status']); ?>.
                <a href="view_assignment.php?id=<?php echo $existing_assignment['id']; ?>" class="alert-link">View Assignment</a>
            </div>
        <?php endif; ?>

        <!-- Complaint Information -->
        <div class="complaint-info">
            <h5 class="mb-3">Complaint Details</h5>
            <div class="row">
                <div class="col-md-3">
                    <small class="text-muted d-block">Complaint #</small>
                    <strong><?php echo $complaint['complaint_number']; ?></strong>
                </div>
                <div class="col-md-3">
                    <small class="text-muted d-block">From</small>
                    <strong><?php echo $complaint['full_name']; ?></strong>
                </div>
                <div class="col-md-3">
                    <small class="text-muted d-block">Category</small>
                    <strong><?php echo ucfirst($complaint['category']); ?></strong>
                </div>
                <div class="col-md-3">
                    <small class="text-muted d-block">Priority</small>
                    <span class="badge bg-<?php 
                        echo $complaint['priority'] == 'urgent' ? 'danger' : 
                            ($complaint['priority'] == 'high' ? 'warning' : 'secondary'); 
                    ?>"><?php echo ucfirst($complaint['priority']); ?></span>
                </div>
            </div>
            <div class="row mt-3">
                <div class="col-md-12">
                    <small class="text-muted d-block">Location</small>
                    <strong><?php echo $complaint['location_address']; ?></strong>
                </div>
            </div>
        </div>

        <!-- Assignment Form -->
        <form method="POST" id="assignmentForm">
            <input type="hidden" name="worker_id" id="selected_worker" value="<?php echo $selected_worker; ?>">
            
            <div class="row">
                <div class="col-md-8">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">Select Worker</h5>
                        </div>
                        <div class="card-body">
                            <?php if (empty($workers)): ?>
                                <p class="text-muted text-center py-4">No active workers available for assignment.</p>
                            <?php else: ?>
                                <div class="row">
                                    <?php foreach($workers as $worker): 
                                        $load_percentage = min(($worker['current_load'] / 5) * 100, 100);
                                    ?>
                                    <div class="col-md-6">
                                        <div class="worker-card <?php echo $selected_worker == $worker['id'] ? 'selected' : ''; ?>" 
                                             onclick="selectWorker(<?php echo $worker['id']; ?>, this)">
                                            <div class="d-flex align-items-center">
                                                <div class="worker-avatar me-3">
                                                    <?php echo strtoupper(substr($worker['full_name'], 0, 2)); ?>
                                                </div>
                                                <div class="flex-grow-1">
                                                    <h6 class="mb-1"><?php echo $worker['full_name']; ?></h6>
                                                    <small class="text-muted d-block">
                                                        <i class="fas fa-id-card me-1"></i> <?php echo $worker['worker_id']; ?>
                                                    </small>
                                                    <small class="text-muted d-block">
                                                        <i class="fas fa-map-marker-alt me-1"></i> <?php echo $worker['area_assigned'] ?? 'No area'; ?>
                                                    </small>
                                                    <small class="text-muted d-block">
                                                        <i class="fas fa-truck me-1"></i> <?php echo $worker['vehicle_number'] ?? 'No vehicle'; ?>
                                                    </small>
                                                    <div class="mt-2">
                                                        <small>Current Load: <?php echo $worker['current_load']; ?> complaints</small>
                                                        <div class="load-indicator">
                                                            <div class="load-bar" style="width: <?php echo $load_percentage; ?>%"></div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-4">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">Assignment Details</h5>
                        </div>
                        <div class="card-body">
                            <div class="mb-3">
                                <label class="form-label">Expected Completion Date</label>
                                <input type="date" class="form-control" name="expected_completion" 
                                       min="<?php echo date('Y-m-d'); ?>" 
                                       value="<?php echo date('Y-m-d', strtotime('+2 days')); ?>" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Additional Notes</label>
                                <textarea class="form-control" name="notes" rows="4" 
                                          placeholder="Add any special instructions for the worker..."></textarea>
                            </div>
                            <button type="submit" class="btn btn-primary w-100" <?php echo empty($workers) ? 'disabled' : ''; ?>>
                                <i class="fas fa-check-circle me-2"></i>Assign Complaint
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function selectWorker(workerId, element) {
            // Remove selected class from all cards
            document.querySelectorAll('.worker-card').forEach(card => {
                card.classList.remove('selected');
            });
            
            // Add selected class to clicked card
            element.classList.add('selected');
            
            // Set hidden input value
            document.getElementById('selected_worker').value = workerId;
        }

        // Auto-select worker from URL parameter
        <?php if($selected_worker): ?>
        document.addEventListener('DOMContentLoaded', function() {
            const workerCards = document.querySelectorAll('.worker-card');
            workerCards.forEach(card => {
                if (card.getAttribute('onclick').includes(<?php echo $selected_worker; ?>)) {
                    card.classList.add('selected');
                }
            });
        });
        <?php endif; ?>
    </script>
</body>
</html>