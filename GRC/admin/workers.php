<?php
require_once '../config.php';
requireRole('admin');

// Handle worker actions
if (isset($_GET['action'])) {
    $worker_id = $_GET['id'] ?? 0;
    
    if ($_GET['action'] == 'delete' && $worker_id) {
        $pdo->beginTransaction();
        try {
            // Get user_id from worker
            $stmt = $pdo->prepare("SELECT user_id FROM workers WHERE id = ?");
            $stmt->execute([$worker_id]);
            $worker = $stmt->fetch();
            
            // Delete worker record
            $stmt = $pdo->prepare("DELETE FROM workers WHERE id = ?");
            $stmt->execute([$worker_id]);
            
            // Delete user account if exists
            if ($worker && $worker['user_id']) {
                $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
                $stmt->execute([$worker['user_id']]);
            }
            
            $pdo->commit();
            redirect('workers.php', 'Worker deleted successfully', 'success');
        } catch(Exception $e) {
            $pdo->rollBack();
            redirect('workers.php', 'Error deleting worker', 'error');
        }
    }
    
    if ($_GET['action'] == 'toggle_status' && $worker_id) {
        $stmt = $pdo->prepare("UPDATE workers SET status = NOT status WHERE id = ?");
        $stmt->execute([$worker_id]);
        redirect('workers.php', 'Worker status updated', 'success');
    }
}

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

// Filters
$status = $_GET['status'] ?? '';
$search = $_GET['search'] ?? '';

// Build query
$query = "SELECT w.*, u.email, u.created_at as user_created,
          (SELECT COUNT(*) FROM complaint_assignments WHERE worker_id = w.id) as total_assigned,
          (SELECT COUNT(*) FROM complaint_assignments WHERE worker_id = w.id AND status = 'completed') as completed
          FROM workers w
          LEFT JOIN users u ON w.user_id = u.id
          WHERE 1=1";
$count_query = "SELECT COUNT(*) FROM workers WHERE 1=1";
$params = [];

if ($status) {
    $query .= " AND w.status = ?";
    $count_query .= " AND status = ?";
    $params[] = $status;
}

if ($search) {
    $query .= " AND (w.full_name LIKE ? OR w.worker_id LIKE ? OR w.phone LIKE ?)";
    $count_query .= " AND (full_name LIKE ? OR worker_id LIKE ? OR phone LIKE ?)";
    $search_term = "%$search%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
}

$query .= " ORDER BY w.created_at DESC LIMIT ? OFFSET ?";
$params[] = $limit;
$params[] = $offset;

// Get total count
$stmt = $pdo->prepare($count_query);
$stmt->execute(array_slice($params, 0, -2));
$total_workers = $stmt->fetchColumn();
$total_pages = ceil($total_workers / $limit);

// Get workers
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$workers = $stmt->fetchAll();

// Get statistics
$stats = $pdo->query("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active,
        SUM(CASE WHEN status = 'inactive' THEN 1 ELSE 0 END) as inactive,
        SUM(CASE WHEN status = 'on_leave' THEN 1 ELSE 0 END) as on_leave
    FROM workers
")->fetch();

// Get available workers for assignment
$available_workers = $pdo->query("
    SELECT w.*, 
           COUNT(ca.id) as current_load
    FROM workers w
    LEFT JOIN complaint_assignments ca ON w.id = ca.worker_id AND ca.status IN ('assigned', 'accepted', 'started')
    WHERE w.status = 'active'
    GROUP BY w.id
    ORDER BY current_load ASC
")->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Worker Management - City Waste Management</title>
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
        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            text-align: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        .stat-number {
            font-size: 28px;
            font-weight: 700;
            color: #1e293b;
        }
        .worker-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 15px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            border-left: 4px solid;
        }
        .worker-active { border-left-color: #10b981; }
        .worker-inactive { border-left-color: #ef4444; }
        .worker-on_leave { border-left-color: #f59e0b; }
        .status-badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
        }
        .status-active { background: #dcfce7; color: #16a34a; }
        .status-inactive { background: #fee2e2; color: #dc2626; }
        .status-on_leave { background: #fef3c7; color: #b45309; }
        .performance-bar {
            height: 6px;
            background: #e2e8f0;
            border-radius: 3px;
            overflow: hidden;
        }
        .performance-fill {
            height: 100%;
            background: linear-gradient(90deg, #667eea 0%, #764ba2 100%);
            border-radius: 3px;
        }
        .action-btn {
            padding: 5px 10px;
            border-radius: 5px;
            margin: 0 2px;
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    
    <div class="main-content">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="fas fa-hard-hat me-2"></i>Worker Management</h2>
            <button class="btn btn-primary" onclick="showAddWorkerModal()">
                <i class="fas fa-user-plus me-2"></i>Add New Worker
            </button>
        </div>

        <!-- Statistics -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-number"><?php echo $stats['total']; ?></div>
                    <div class="text-muted">Total Workers</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-number text-success"><?php echo $stats['active']; ?></div>
                    <div class="text-muted">Active</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-number text-warning"><?php echo $stats['on_leave']; ?></div>
                    <div class="text-muted">On Leave</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-number text-danger"><?php echo $stats['inactive']; ?></div>
                    <div class="text-muted">Inactive</div>
                </div>
            </div>
        </div>

        <!-- Quick Assign Section -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-clock me-2"></i>Quick Assign - Available Workers</h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <?php foreach(array_slice($available_workers, 0, 4) as $worker): ?>
                    <div class="col-md-3">
                        <div class="d-flex align-items-center p-2 border rounded">
                            <div class="avatar-circle me-2">
                                <?php echo strtoupper(substr($worker['full_name'], 0, 2)); ?>
                            </div>
                            <div class="flex-grow-1">
                                <strong><?php echo $worker['full_name']; ?></strong><br>
                                <small class="text-muted">Load: <?php echo $worker['current_load']; ?> complaints</small>
                            </div>
                            <a href="assign_complaint.php?worker=<?php echo $worker['id']; ?>" class="btn btn-sm btn-outline-primary">
                                Assign
                            </a>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div class="card mb-4">
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label">Filter by Status</label>
                        <select class="form-select" name="status">
                            <option value="">All</option>
                            <option value="active" <?php echo $status == 'active' ? 'selected' : ''; ?>>Active</option>
                            <option value="inactive" <?php echo $status == 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                            <option value="on_leave" <?php echo $status == 'on_leave' ? 'selected' : ''; ?>>On Leave</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Search</label>
                        <div class="d-flex">
                            <input type="text" class="form-control me-2" name="search" placeholder="Search by name, ID, or phone..." value="<?php echo htmlspecialchars($search); ?>">
                            <button type="submit" class="btn btn-primary">Apply</button>
                            <a href="workers.php" class="btn btn-secondary ms-2">Clear</a>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Workers List -->
        <div class="workers-list">
            <?php foreach($workers as $worker): 
                $performance = $worker['total_assigned'] > 0 
                    ? round(($worker['completed'] / $worker['total_assigned']) * 100) 
                    : 0;
            ?>
            <div class="worker-card worker-<?php echo $worker['status']; ?>">
                <div class="row align-items-center">
                    <div class="col-md-3">
                        <div class="d-flex align-items-center">
                            <div class="avatar-circle-large me-3">
                                <?php echo strtoupper(substr($worker['full_name'], 0, 2)); ?>
                            </div>
                            <div>
                                <h5 class="mb-1"><?php echo $worker['full_name']; ?></h5>
                                <span class="text-muted">ID: <?php echo $worker['worker_id']; ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <i class="fas fa-phone me-1"></i> <?php echo $worker['phone']; ?><br>
                        <small><i class="fas fa-envelope me-1"></i> <?php echo $worker['email'] ?? 'No email'; ?></small>
                    </div>
                    <div class="col-md-2">
                        <i class="fas fa-map-marker-alt me-1"></i> <?php echo $worker['area_assigned'] ?? 'Not assigned'; ?><br>
                        <small><i class="fas fa-truck me-1"></i> <?php echo $worker['vehicle_number'] ?? 'No vehicle'; ?></small>
                    </div>
                    <div class="col-md-2">
                        <span class="status-badge status-<?php echo $worker['status']; ?>">
                            <?php echo ucfirst($worker['status']); ?>
                        </span>
                        <div class="mt-2">
                            <small>Performance</small>
                            <div class="performance-bar">
                                <div class="performance-fill" style="width: <?php echo $performance; ?>%"></div>
                            </div>
                            <small class="text-muted">
                                <?php echo $worker['completed']; ?>/<?php echo $worker['total_assigned']; ?> completed
                            </small>
                        </div>
                    </div>
                    <div class="col-md-3 text-end">
                        <a href="view_worker.php?id=<?php echo $worker['id']; ?>" class="btn btn-info btn-sm action-btn" title="View">
                            <i class="fas fa-eye"></i>
                        </a>
                        <a href="edit_worker.php?id=<?php echo $worker['id']; ?>" class="btn btn-warning btn-sm action-btn" title="Edit">
                            <i class="fas fa-edit"></i>
                        </a>
                        <a href="worker_schedule.php?id=<?php echo $worker['id']; ?>" class="btn btn-success btn-sm action-btn" title="Schedule">
                            <i class="fas fa-calendar"></i>
                        </a>
                        <a href="?action=toggle_status&id=<?php echo $worker['id']; ?>" class="btn btn-secondary btn-sm action-btn" title="Toggle Status">
                            <i class="fas fa-power-off"></i>
                        </a>
                        <a href="?action=delete&id=<?php echo $worker['id']; ?>" class="btn btn-danger btn-sm action-btn" onclick="return confirm('Are you sure you want to delete this worker?')" title="Delete">
                            <i class="fas fa-trash"></i>
                        </a>
                    </div>
                </div>
                <div class="row mt-3">
                    <div class="col-md-12">
                        <div class="d-flex justify-content-between text-muted small">
                            <span><i class="fas fa-clock me-1"></i> Joined: <?php echo date('d M Y', strtotime($worker['created_at'])); ?></span>
                            <span><i class="fas fa-tasks me-1"></i> Assigned: <?php echo $worker['total_assigned']; ?></span>
                            <span><i class="fas fa-check-circle me-1"></i> Completed: <?php echo $worker['completed']; ?></span>
                            <span><i class="fas fa-percent me-1"></i> Success Rate: <?php echo $performance; ?>%</span>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Pagination -->
        <?php if($total_pages > 1): ?>
        <nav class="mt-4">
            <ul class="pagination justify-content-center">
                <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                    <a class="page-link" href="?page=<?php echo $page-1; ?>&status=<?php echo $status; ?>&search=<?php echo $search; ?>">Previous</a>
                </li>
                
                <?php for($i = max(1, $page-2); $i <= min($page+2, $total_pages); $i++): ?>
                    <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                        <a class="page-link" href="?page=<?php echo $i; ?>&status=<?php echo $status; ?>&search=<?php echo $search; ?>"><?php echo $i; ?></a>
                    </li>
                <?php endfor; ?>
                
                <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                    <a class="page-link" href="?page=<?php echo $page+1; ?>&status=<?php echo $status; ?>&search=<?php echo $search; ?>">Next</a>
                </li>
            </ul>
        </nav>
        <?php endif; ?>
    </div>

    <!-- Add Worker Modal -->
    <div class="modal fade" id="addWorkerModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add New Worker</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form action="add_worker.php" method="POST">
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Full Name *</label>
                                <input type="text" class="form-control" name="full_name" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Worker ID *</label>
                                <input type="text" class="form-control" name="worker_id" required>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Email</label>
                                <input type="email" class="form-control" name="email">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Phone *</label>
                                <input type="text" class="form-control" name="phone" required>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Password *</label>
                                <input type="password" class="form-control" name="password" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Area Assigned</label>
                                <input type="text" class="form-control" name="area_assigned">
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Vehicle Number</label>
                                <input type="text" class="form-control" name="vehicle_number">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Vehicle Type</label>
                                <select class="form-select" name="vehicle_type">
                                    <option value="">Select</option>
                                    <option value="Truck">Truck</option>
                                    <option value="Mini Truck">Mini Truck</option>
                                    <option value="Loader">Loader</option>
                                    <option value="Other">Other</option>
                                </select>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Address</label>
                            <textarea class="form-control" name="address" rows="2"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Add Worker</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function showAddWorkerModal() {
            new bootstrap.Modal(document.getElementById('addWorkerModal')).show();
        }
    </script>

    <style>
        .avatar-circle {
            width: 35px;
            height: 35px;
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 14px;
            font-weight: bold;
        }
        .avatar-circle-large {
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
    </style>
</body>
</html>