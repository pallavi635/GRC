<?php
require_once '../config.php';
requireRole('user');

// Get user complaints with filters
$status_filter = $_GET['status'] ?? '';
$search = $_GET['search'] ?? '';

$query = "SELECT c.*, 
          (SELECT COUNT(*) FROM complaint_updates WHERE complaint_id = c.id) as update_count,
          (SELECT created_at FROM complaint_updates WHERE complaint_id = c.id ORDER BY created_at DESC LIMIT 1) as last_update
          FROM complaints c 
          WHERE c.user_id = ?";
$params = [$_SESSION['user_id']];

if ($status_filter) {
    $query .= " AND c.status = ?";
    $params[] = $status_filter;
}

if ($search) {
    $query .= " AND (c.complaint_number LIKE ? OR c.title LIKE ? OR c.description LIKE ?)";
    $search_term = "%$search%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
}

$query .= " ORDER BY c.created_at DESC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$complaints = $stmt->fetchAll();

// Get statistics
$stmt = $pdo->prepare("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'assigned' THEN 1 ELSE 0 END) as assigned,
        SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress,
        SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) as resolved
    FROM complaints 
    WHERE user_id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$stats = $stmt->fetch();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Complaints - City Waste Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body {
            background: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .navbar {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 15px 0;
        }
        .navbar-brand {
            color: white !important;
            font-size: 24px;
            font-weight: 600;
        }
        .main-content {
            padding: 30px;
        }
        .filter-section {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            text-align: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            transition: transform 0.3s;
        }
        .stat-card:hover {
            transform: translateY(-5px);
        }
        .stat-value {
            font-size: 32px;
            font-weight: 600;
            color: #333;
        }
        .stat-label {
            color: #777;
            font-size: 14px;
        }
        .complaint-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 15px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            border-left: 4px solid;
        }
        .status-pending { border-left-color: #ffc107; }
        .status-assigned { border-left-color: #17a2b8; }
        .status-in_progress { border-left-color: #007bff; }
        .status-resolved { border-left-color: #28a745; }
        .status-rejected { border-left-color: #dc3545; }
        
        .badge-status {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
        }
        .badge-pending { background: #fff3cd; color: #856404; }
        .badge-assigned { background: #d1ecf1; color: #0c5460; }
        .badge-in_progress { background: #cce5ff; color: #004085; }
        .badge-resolved { background: #d4edda; color: #155724; }
        .badge-rejected { background: #f8d7da; color: #721c24; }
        
        .complaint-number {
            font-size: 18px;
            font-weight: 600;
            color: #333;
        }
        .filter-btn {
            padding: 8px 16px;
            border-radius: 20px;
            margin: 0 5px;
            cursor: pointer;
            transition: all 0.3s;
        }
        .filter-btn.active {
            background: #667eea;
            color: white;
        }
    </style>
</head>
<body>
    <nav class="navbar">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php">
                <i class="fas fa-trash-alt me-2"></i>City Waste Management
            </a>
            <div class="ms-auto">
                <a href="new_complaint.php" class="btn btn-light btn-sm me-2">
                    <i class="fas fa-plus-circle me-1"></i>New Complaint
                </a>
                <a href="dashboard.php" class="btn btn-light btn-sm me-2">
                    <i class="fas fa-arrow-left me-1"></i>Dashboard
                </a>
                <a href="../logout.php" class="btn btn-light btn-sm">
                    <i class="fas fa-sign-out-alt me-1"></i>Logout
                </a>
            </div>
        </div>
    </nav>

    <div class="main-content">
        <div class="container-fluid">
            <!-- Page Header -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2><i class="fas fa-list me-2"></i>My Complaints</h2>
                <span class="text-muted">Total: <?php echo $stats['total']; ?> complaints</span>
            </div>

            <!-- Statistics -->
            <div class="row mb-4">
                <div class="col-md-2">
                    <div class="stat-card">
                        <div class="stat-value"><?php echo $stats['total']; ?></div>
                        <div class="stat-label">Total</div>
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="stat-card">
                        <div class="stat-value"><?php echo $stats['pending']; ?></div>
                        <div class="stat-label">Pending</div>
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="stat-card">
                        <div class="stat-value"><?php echo $stats['assigned']; ?></div>
                        <div class="stat-label">Assigned</div>
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="stat-card">
                        <div class="stat-value"><?php echo $stats['in_progress']; ?></div>
                        <div class="stat-label">In Progress</div>
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="stat-card">
                        <div class="stat-value"><?php echo $stats['resolved']; ?></div>
                        <div class="stat-label">Resolved</div>
                    </div>
                </div>
            </div>

            <!-- Filters -->
            <div class="filter-section">
                <div class="row align-items-center">
                    <div class="col-md-6">
                        <h5 class="mb-3">Filter Complaints</h5>
                        <div>
                            <a href="my_complaints.php" class="filter-btn <?php echo !$status_filter ? 'active' : ''; ?>">All</a>
                            <a href="?status=pending" class="filter-btn <?php echo $status_filter == 'pending' ? 'active' : ''; ?>">Pending</a>
                            <a href="?status=assigned" class="filter-btn <?php echo $status_filter == 'assigned' ? 'active' : ''; ?>">Assigned</a>
                            <a href="?status=in_progress" class="filter-btn <?php echo $status_filter == 'in_progress' ? 'active' : ''; ?>">In Progress</a>
                            <a href="?status=resolved" class="filter-btn <?php echo $status_filter == 'resolved' ? 'active' : ''; ?>">Resolved</a>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <form method="GET" class="d-flex">
                            <input type="text" class="form-control me-2" name="search" placeholder="Search complaints..." value="<?php echo htmlspecialchars($search); ?>">
                            <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i></button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Complaints List -->
            <?php if (empty($complaints)): ?>
                <div class="text-center py-5">
                    <i class="fas fa-clipboard-list fa-4x text-muted mb-3"></i>
                    <h4 class="text-muted">No complaints found</h4>
                    <p>You haven't registered any complaints yet.</p>
                    <a href="new_complaint.php" class="btn btn-primary">Register Your First Complaint</a>
                </div>
            <?php else: ?>
                <?php foreach($complaints as $complaint): ?>
                <div class="complaint-card status-<?php echo $complaint['status']; ?>">
                    <div class="row">
                        <div class="col-md-8">
                            <div class="complaint-number">#<?php echo $complaint['complaint_number']; ?></div>
                            <h5 class="mt-2"><?php echo $complaint['title']; ?></h5>
                            <p class="text-muted"><?php echo substr($complaint['description'], 0, 150); ?>...</p>
                            <div class="mt-2">
                                <span class="badge-status badge-<?php echo $complaint['status']; ?>">
                                    <?php echo ucfirst($complaint['status']); ?>
                                </span>
                                <span class="text-muted ms-3">
                                    <i class="fas fa-map-marker-alt me-1"></i><?php echo substr($complaint['location_address'], 0, 50); ?>
                                </span>
                            </div>
                        </div>
                        <div class="col-md-4 text-end">
                            <div class="mb-2">
                                <small class="text-muted">
                                    <i class="fas fa-calendar me-1"></i>
                                    <?php echo date('d M Y', strtotime($complaint['created_at'])); ?>
                                </small>
                            </div>
                            <div class="mb-2">
                                <small class="text-muted">
                                    <i class="fas fa-clock me-1"></i>
                                    Last update: <?php echo $complaint['last_update'] ? date('d M Y', strtotime($complaint['last_update'])) : 'No updates'; ?>
                                </small>
                            </div>
                            <a href="view_complaint.php?id=<?php echo $complaint['id']; ?>" class="btn btn-primary btn-sm">
                                <i class="fas fa-eye me-1"></i>View Details
                            </a>
                            <?php if($complaint['status'] == 'resolved'): ?>
                                <a href="feedback.php?complaint_id=<?php echo $complaint['id']; ?>" class="btn btn-warning btn-sm">
                                    <i class="fas fa-star me-1"></i>Give Feedback
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>