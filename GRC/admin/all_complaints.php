<?php
require_once '../config.php';
requireRole('admin');

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

// Filters
$status = $_GET['status'] ?? '';
$category = $_GET['category'] ?? '';
$priority = $_GET['priority'] ?? '';
$search = $_GET['search'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';

// Build query
$query = "SELECT c.*, u.full_name, u.email, u.phone 
          FROM complaints c 
          JOIN users u ON c.user_id = u.id 
          WHERE 1=1";
$count_query = "SELECT COUNT(*) FROM complaints c WHERE 1=1";
$params = [];

if ($status) {
    $query .= " AND c.status = ?";
    $count_query .= " AND status = ?";
    $params[] = $status;
}

if ($category) {
    $query .= " AND c.category = ?";
    $count_query .= " AND category = ?";
    $params[] = $category;
}

if ($priority) {
    $query .= " AND c.priority = ?";
    $count_query .= " AND priority = ?";
    $params[] = $priority;
}

if ($search) {
    $query .= " AND (c.complaint_number LIKE ? OR c.title LIKE ? OR c.description LIKE ? OR u.full_name LIKE ?)";
    $count_query .= " AND (complaint_number LIKE ? OR title LIKE ? OR description LIKE ?)";
    $search_term = "%$search%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
}

if ($date_from) {
    $query .= " AND DATE(c.created_at) >= ?";
    $count_query .= " AND DATE(created_at) >= ?";
    $params[] = $date_from;
}

if ($date_to) {
    $query .= " AND DATE(c.created_at) <= ?";
    $count_query .= " AND DATE(created_at) <= ?";
    $params[] = $date_to;
}

$query .= " ORDER BY c.created_at DESC LIMIT ? OFFSET ?";
$params[] = $limit;
$params[] = $offset;

// Get total count for pagination
$stmt = $pdo->prepare($count_query);
$stmt->execute(array_slice($params, 0, -2));
$total_complaints = $stmt->fetchColumn();
$total_pages = ceil($total_complaints / $limit);

// Get complaints
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$complaints = $stmt->fetchAll();

// Get filter options
$categories = $pdo->query("SELECT DISTINCT category FROM complaints")->fetchAll();
$statuses = ['pending', 'assigned', 'in_progress', 'resolved', 'rejected'];
$priorities = ['low', 'medium', 'high', 'urgent'];

// Get statistics for this filter
$stats = $pdo->query("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'assigned' THEN 1 ELSE 0 END) as assigned,
        SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress,
        SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) as resolved
    FROM complaints
")->fetch();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>All Complaints - City Waste Management</title>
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
        .filter-section {
            background: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        .stat-badge {
            background: #f8fafc;
            border-radius: 8px;
            padding: 15px;
            text-align: center;
        }
        .stat-number {
            font-size: 24px;
            font-weight: 700;
            color: #1e293b;
        }
        .complaint-table {
            background: white;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        .status-badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
        }
        .priority-badge {
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 11px;
        }
        .priority-urgent { background: #fee2e2; color: #dc2626; }
        .priority-high { background: #ffedd5; color: #c2410c; }
        .priority-medium { background: #fef9c3; color: #854d0e; }
        .priority-low { background: #e0f2fe; color: #0369a1; }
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
            <h2><i class="fas fa-clipboard-list me-2"></i>All Complaints</h2>
            <a href="reports.php?export=complaints" class="btn btn-success">
                <i class="fas fa-download me-2"></i>Export Report
            </a>
        </div>

        <!-- Statistics -->
        <div class="row mb-4">
            <div class="col-md-2">
                <div class="stat-badge">
                    <div class="stat-number"><?php echo $stats['total']; ?></div>
                    <div class="text-muted">Total</div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="stat-badge">
                    <div class="stat-number text-warning"><?php echo $stats['pending']; ?></div>
                    <div class="text-muted">Pending</div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="stat-badge">
                    <div class="stat-number text-info"><?php echo $stats['assigned']; ?></div>
                    <div class="text-muted">Assigned</div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="stat-badge">
                    <div class="stat-number text-primary"><?php echo $stats['in_progress']; ?></div>
                    <div class="text-muted">In Progress</div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="stat-badge">
                    <div class="stat-number text-success"><?php echo $stats['resolved']; ?></div>
                    <div class="text-muted">Resolved</div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="stat-badge">
                    <div class="stat-number"><?php echo $total_complaints; ?></div>
                    <div class="text-muted">Showing</div>
                </div>
            </div>
        </div>

        <!-- Filter Section -->
        <div class="filter-section">
            <form method="GET" class="row g-3">
                <div class="col-md-2">
                    <label class="form-label">Status</label>
                    <select class="form-select" name="status">
                        <option value="">All</option>
                        <?php foreach($statuses as $s): ?>
                            <option value="<?php echo $s; ?>" <?php echo $status == $s ? 'selected' : ''; ?>>
                                <?php echo ucfirst($s); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Category</label>
                    <select class="form-select" name="category">
                        <option value="">All</option>
                        <?php foreach($categories as $cat): ?>
                            <option value="<?php echo $cat['category']; ?>" <?php echo $category == $cat['category'] ? 'selected' : ''; ?>>
                                <?php echo ucfirst(str_replace('_', ' ', $cat['category'])); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Priority</label>
                    <select class="form-select" name="priority">
                        <option value="">All</option>
                        <?php foreach($priorities as $p): ?>
                            <option value="<?php echo $p; ?>" <?php echo $priority == $p ? 'selected' : ''; ?>>
                                <?php echo ucfirst($p); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">From Date</label>
                    <input type="date" class="form-control" name="date_from" value="<?php echo $date_from; ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label">To Date</label>
                    <input type="date" class="form-control" name="date_to" value="<?php echo $date_to; ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label">&nbsp;</label>
                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary">Apply Filters</button>
                    </div>
                </div>
            </form>
            <div class="row mt-3">
                <div class="col-md-12">
                    <form method="GET" class="d-flex">
                        <input type="text" class="form-control me-2" name="search" placeholder="Search by complaint #, title, or user..." value="<?php echo htmlspecialchars($search); ?>">
                        <button type="submit" class="btn btn-outline-primary">Search</button>
                        <a href="all_complaints.php" class="btn btn-outline-secondary ms-2">Clear</a>
                    </form>
                </div>
            </div>
        </div>

        <!-- Complaints Table -->
        <div class="complaint-table">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Complaint #</th>
                            <th>User</th>
                            <th>Title</th>
                            <th>Category</th>
                            <th>Priority</th>
                            <th>Status</th>
                            <th>Created</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($complaints as $complaint): ?>
                        <tr>
                            <td>#<?php echo $complaint['id']; ?></td>
                            <td><strong><?php echo $complaint['complaint_number']; ?></strong></td>
                            <td>
                                <?php echo $complaint['full_name']; ?><br>
                                <small><?php echo $complaint['phone']; ?></small>
                            </td>
                            <td><?php echo substr($complaint['title'], 0, 30); ?>...</td>
                            <td>
                                <span class="badge bg-info">
                                    <?php echo str_replace('_', ' ', ucfirst($complaint['category'])); ?>
                                </span>
                            </td>
                            <td>
                                <span class="priority-badge priority-<?php echo $complaint['priority']; ?>">
                                    <?php echo ucfirst($complaint['priority']); ?>
                                </span>
                            </td>
                            <td>
                                <span class="status-badge status-<?php echo $complaint['status']; ?>">
                                    <?php echo ucfirst($complaint['status']); ?>
                                </span>
                            </td>
                            <td><?php echo date('d M Y', strtotime($complaint['created_at'])); ?></td>
                            <td>
                                <a href="view_complaint.php?id=<?php echo $complaint['id']; ?>" class="btn btn-info btn-sm action-btn" title="View">
                                    <i class="fas fa-eye"></i>
                                </a>
                                <a href="assign_complaint.php?id=<?php echo $complaint['id']; ?>" class="btn btn-primary btn-sm action-btn" title="Assign">
                                    <i class="fas fa-tasks"></i>
                                </a>
                                <a href="edit_complaint.php?id=<?php echo $complaint['id']; ?>" class="btn btn-warning btn-sm action-btn" title="Edit">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <button onclick="deleteComplaint(<?php echo $complaint['id']; ?>)" class="btn btn-danger btn-sm action-btn" title="Delete">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <?php if($total_pages > 1): ?>
            <nav class="mt-4">
                <ul class="pagination justify-content-center">
                    <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?page=<?php echo $page-1; ?>&status=<?php echo $status; ?>&category=<?php echo $category; ?>&priority=<?php echo $priority; ?>&search=<?php echo $search; ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>">Previous</a>
                    </li>
                    
                    <?php for($i = max(1, $page-2); $i <= min($page+2, $total_pages); $i++): ?>
                        <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $i; ?>&status=<?php echo $status; ?>&category=<?php echo $category; ?>&priority=<?php echo $priority; ?>&search=<?php echo $search; ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>"><?php echo $i; ?></a>
                        </li>
                    <?php endfor; ?>
                    
                    <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?page=<?php echo $page+1; ?>&status=<?php echo $status; ?>&category=<?php echo $category; ?>&priority=<?php echo $priority; ?>&search=<?php echo $search; ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>">Next</a>
                    </li>
                </ul>
            </nav>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function deleteComplaint(id) {
            if(confirm('Are you sure you want to delete this complaint? This action cannot be undone.')) {
                window.location.href = 'delete_complaint.php?id=' + id;
            }
        }
    </script>
</body>
</html>