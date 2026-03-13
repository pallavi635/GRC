<?php
require_once 'config.php';
requireRole('user');

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;

$limit = 10;
$offset = ($page - 1) * $limit;

// Filters
$status_filter = $_GET['status'] ?? '';
$search = $_GET['search'] ?? '';

// Build query
$query = "SELECT * FROM complaints WHERE user_id = ?";
$count_query = "SELECT COUNT(*) FROM complaints WHERE user_id = ?";

$params = [$_SESSION['user_id']];

// Status filter
if (!empty($status_filter)) {
    $query .= " AND status = ?";
    $count_query .= " AND status = ?";
    $params[] = $status_filter;
}

// Search filter
if (!empty($search)) {
    $query .= " AND (complaint_number LIKE ? OR title LIKE ? OR description LIKE ?)";
    $count_query .= " AND (complaint_number LIKE ? OR title LIKE ? OR description LIKE ?)";

    $search_term = "%$search%";

    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
}

// Add order and pagination
$query .= " ORDER BY created_at DESC LIMIT $limit OFFSET $offset";

// Get total complaints count
$stmt = $pdo->prepare($count_query);
$stmt->execute($params);
$total_complaints = $stmt->fetchColumn();

$total_pages = ceil($total_complaints / $limit);

// Get complaints
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$complaints = $stmt->fetchAll(PDO::FETCH_ASSOC);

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
$stats = $stmt->fetch(PDO::FETCH_ASSOC);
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
            background: #f4f6f9;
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
            max-width: 1400px;
            margin: 0 auto;
        }

        /* Header */
        .page-header {
            background: white;
            border-radius: 20px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }

        .page-header h1 {
            margin: 0;
            color: #333;
            font-weight: 700;
        }

        .page-header p {
            color: #666;
            margin: 10px 0 0;
        }

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            text-align: center;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            transition: transform 0.3s;
            cursor: pointer;
        }

        .stat-card:hover {
            transform: translateY(-5px);
        }

        .stat-card.active {
            border: 2px solid #667eea;
            background: #f0f4ff;
        }

        .stat-number {
            font-size: 28px;
            font-weight: 700;
            color: #333;
        }

        .stat-label {
            color: #666;
            font-size: 14px;
            margin-top: 5px;
        }

        /* Filter Section */
        .filter-section {
            background: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 25px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }

        .search-box {
            position: relative;
        }

        .search-box i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #999;
        }

        .search-box input {
            padding-left: 45px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            height: 50px;
        }

        .search-box input:focus {
            border-color: #667eea;
            box-shadow: none;
        }

        /* Complaint Cards */
        .complaint-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            border-left: 5px solid;
            transition: transform 0.3s;
        }

        .complaint-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.1);
        }

        .status-pending { border-left-color: #ffc107; }
        .status-assigned { border-left-color: #17a2b8; }
        .status-in_progress { border-left-color: #007bff; }
        .status-resolved { border-left-color: #28a745; }

        .complaint-header {
            display: flex;
            justify-content: space-between;
            align-items: start;
            margin-bottom: 15px;
        }

        .complaint-number {
            font-size: 18px;
            font-weight: 700;
            color: #333;
        }

        .complaint-number small {
            font-size: 12px;
            color: #999;
            font-weight: normal;
            margin-left: 10px;
        }

        .complaint-date {
            color: #999;
            font-size: 13px;
        }

        .complaint-title {
            font-size: 18px;
            font-weight: 600;
            color: #333;
            margin-bottom: 10px;
        }

        .complaint-description {
            color: #666;
            margin-bottom: 15px;
            line-height: 1.6;
        }

        .complaint-meta {
            display: flex;
            gap: 20px;
            margin-bottom: 15px;
            flex-wrap: wrap;
        }

        .meta-item {
            display: flex;
            align-items: center;
            gap: 8px;
            color: #666;
            font-size: 14px;
        }

        .meta-item i {
            color: #667eea;
            width: 16px;
        }

        .status-badge {
            display: inline-block;
            padding: 6px 15px;
            border-radius: 25px;
            font-size: 13px;
            font-weight: 500;
        }

        .badge-pending { background: #fff3cd; color: #856404; }
        .badge-assigned { background: #cce5ff; color: #004085; }
        .badge-in_progress { background: #d1ecf1; color: #0c5460; }
        .badge-resolved { background: #d4edda; color: #155724; }

        .complaint-actions {
            display: flex;
            gap: 10px;
            margin-top: 15px;
            padding-top: 15px;
            border-top: 1px solid #eee;
        }

        .btn-action {
            padding: 8px 20px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 500;
            text-decoration: none;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-view {
            background: #667eea;
            color: white;
        }

        .btn-view:hover {
            background: #5a67d8;
            color: white;
        }

        .btn-track {
            background: #f8f9fa;
            color: #666;
            border: 1px solid #ddd;
        }

        .btn-track:hover {
            background: #e9ecef;
        }

        .btn-feedback {
            background: #28a745;
            color: white;
        }

        .btn-feedback:hover {
            background: #218838;
            color: white;
        }

        /* Pagination */
        .pagination {
            justify-content: center;
            margin-top: 30px;
        }

        .page-link {
            border: none;
            padding: 10px 15px;
            margin: 0 5px;
            border-radius: 8px;
            color: #667eea;
        }

        .page-item.active .page-link {
            background: #667eea;
            color: white;
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            background: white;
            border-radius: 15px;
        }

        .empty-state i {
            font-size: 60px;
            color: #ddd;
            margin-bottom: 20px;
        }

        .empty-state h3 {
            color: #333;
            margin-bottom: 10px;
        }

        .empty-state p {
            color: #999;
            margin-bottom: 20px;
        }

        @media (max-width: 768px) {
            .main-content {
                padding: 15px;
            }
            
            .complaint-meta {
                gap: 10px;
            }
            
            .complaint-actions {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar">
        <div class="container-fluid px-4">
            <a class="navbar-brand" href="dashboard.php">
                <i class="fas fa-trash-alt"></i>
                City Waste Management
            </a>
            <div>
                <a href="new_complaint.php" class="btn btn-light btn-sm me-2">
                    <i class="fas fa-plus-circle me-1"></i>New Complaint
                </a>
                <a href="dashboard.php" class="btn btn-light btn-sm">
                    <i class="fas fa-arrow-left me-1"></i>Dashboard
                </a>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Page Header -->
        <div class="page-header">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1><i class="fas fa-clipboard-list me-3 text-primary"></i>My Complaints</h1>
                    <p>Track and manage all your registered complaints</p>
                </div>
                <span class="badge bg-primary p-3">
                    Total: <?php echo $stats['total']; ?> complaints
                </span>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stat-card <?php echo !$status_filter ? 'active' : ''; ?>" onclick="filterByStatus('')">
                <div class="stat-number"><?php echo $stats['total']; ?></div>
                <div class="stat-label">All Complaints</div>
            </div>
            <div class="stat-card <?php echo $status_filter == 'pending' ? 'active' : ''; ?>" onclick="filterByStatus('pending')">
                <div class="stat-number"><?php echo $stats['pending']; ?></div>
                <div class="stat-label">Pending</div>
            </div>
            <div class="stat-card <?php echo $status_filter == 'assigned' ? 'active' : ''; ?>" onclick="filterByStatus('assigned')">
                <div class="stat-number"><?php echo $stats['assigned']; ?></div>
                <div class="stat-label">Assigned</div>
            </div>
            <div class="stat-card <?php echo $status_filter == 'in_progress' ? 'active' : ''; ?>" onclick="filterByStatus('in_progress')">
                <div class="stat-number"><?php echo $stats['in_progress']; ?></div>
                <div class="stat-label">In Progress</div>
            </div>
            <div class="stat-card <?php echo $status_filter == 'resolved' ? 'active' : ''; ?>" onclick="filterByStatus('resolved')">
                <div class="stat-number"><?php echo $stats['resolved']; ?></div>
                <div class="stat-label">Resolved</div>
            </div>
        </div>

        <!-- Filter Section -->
        <div class="filter-section">
            <div class="row">
                <div class="col-md-8">
                    <form method="GET" class="search-box">
                        <i class="fas fa-search"></i>
                        <input type="text" class="form-control" name="search" 
                               placeholder="Search by complaint number, title, or description..."
                               value="<?php echo htmlspecialchars($search); ?>">
                    </form>
                </div>
                <div class="col-md-4">
                    <select class="form-select" onchange="filterByStatus(this.value)">
                        <option value="">All Status</option>
                        <option value="pending" <?php echo $status_filter == 'pending' ? 'selected' : ''; ?>>Pending</option>
                        <option value="assigned" <?php echo $status_filter == 'assigned' ? 'selected' : ''; ?>>Assigned</option>
                        <option value="in_progress" <?php echo $status_filter == 'in_progress' ? 'selected' : ''; ?>>In Progress</option>
                        <option value="resolved" <?php echo $status_filter == 'resolved' ? 'selected' : ''; ?>>Resolved</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- Complaints List -->
        <?php if (empty($complaints)): ?>
            <div class="empty-state">
                <i class="fas fa-clipboard-list"></i>
                <h3>No Complaints Found</h3>
                <p><?php echo $search ? 'No complaints matching your search.' : 'You haven\'t registered any complaints yet.'; ?></p>
                <a href="new_complaint.php" class="btn btn-primary">
                    <i class="fas fa-plus-circle me-2"></i>Register New Complaint
                </a>
            </div>
        <?php else: ?>
            <?php foreach($complaints as $complaint): ?>
                <div class="complaint-card status-<?php echo $complaint['status']; ?>">
                    <div class="complaint-header">
                        <div>
                            <span class="complaint-number">
                                #<?php echo $complaint['complaint_number']; ?>
                                <small><?php echo ucfirst($complaint['category']); ?></small>
                            </span>
                        </div>
                        <span class="complaint-date">
                            <i class="far fa-calendar me-1"></i>
                            <?php echo date('d M Y', strtotime($complaint['created_at'])); ?>
                        </span>
                    </div>

                    <h3 class="complaint-title"><?php echo htmlspecialchars($complaint['title']); ?></h3>
                    
                    <div class="complaint-description">
                        <?php echo nl2br(htmlspecialchars(substr($complaint['description'], 0, 200))); ?>
                        <?php if(strlen($complaint['description']) > 200): ?>...<?php endif; ?>
                    </div>

                    <div class="complaint-meta">
                        <span class="meta-item">
                            <i class="fas fa-tag"></i>
                            <?php echo ucfirst(str_replace('_', ' ', $complaint['category'])); ?>
                        </span>
                        <span class="meta-item">
                            <i class="fas fa-exclamation-circle"></i>
                            Priority: <?php echo ucfirst($complaint['priority']); ?>
                        </span>
                        <span class="meta-item">
                            <i class="fas fa-map-marker-alt"></i>
                            <?php echo substr($complaint['location_address'], 0, 30); ?>...
                        </span>
                    </div>

                    <div class="d-flex justify-content-between align-items-center">
                        <span class="status-badge badge-<?php echo $complaint['status']; ?>">
                            <i class="fas fa-circle me-1" style="font-size: 8px;"></i>
                            <?php echo ucfirst($complaint['status']); ?>
                        </span>

                        <div class="complaint-actions">
                            <a href="view_complaint.php?id=<?php echo $complaint['id']; ?>" class="btn-action btn-view">
                                <i class="fas fa-eye"></i>View Details
                            </a>
                            <a href="track_complaint.php?id=<?php echo $complaint['id']; ?>" class="btn-action btn-track">
                                <i class="fas fa-map-marker-alt"></i>Track
                            </a>
                            <?php if($complaint['status'] == 'resolved'): ?>
                                <a href="feedback.php?complaint_id=<?php echo $complaint['id']; ?>" class="btn-action btn-feedback">
                                    <i class="fas fa-star"></i>Give Feedback
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>

            <!-- Pagination -->
            <?php if($total_pages > 1): ?>
                <nav>
                    <ul class="pagination">
                        <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $page-1; ?>&status=<?php echo $status_filter; ?>&search=<?php echo urlencode($search); ?>">
                                <i class="fas fa-chevron-left"></i>
                            </a>
                        </li>
                        
                        <?php for($i = 1; $i <= $total_pages; $i++): ?>
                            <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $i; ?>&status=<?php echo $status_filter; ?>&search=<?php echo urlencode($search); ?>">
                                    <?php echo $i; ?>
                                </a>
                            </li>
                        <?php endfor; ?>
                        
                        <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $page+1; ?>&status=<?php echo $status_filter; ?>&search=<?php echo urlencode($search); ?>">
                                <i class="fas fa-chevron-right"></i>
                            </a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <script>
        function filterByStatus(status) {
            const url = new URL(window.location.href);
            url.searchParams.set('status', status);
            url.searchParams.set('page', '1');
            window.location.href = url.toString();
        }

        // Auto-submit search on enter
        document.querySelector('.search-box input').addEventListener('keyup', function(e) {
            if (e.key === 'Enter') {
                this.form.submit();
            }
        });
    </script>
</body>
</html>