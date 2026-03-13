<?php
require_once '../config.php';
requireRole('admin');

// Get date range
$date_range = $_GET['range'] ?? 'month';
$start_date = $_GET['start_date'] ?? date('Y-m-d', strtotime('-30 days'));
$end_date = $_GET['end_date'] ?? date('Y-m-d');

switch($date_range) {
    case 'today':
        $start_date = date('Y-m-d');
        $end_date = date('Y-m-d');
        break;
    case 'week':
        $start_date = date('Y-m-d', strtotime('monday this week'));
        $end_date = date('Y-m-d', strtotime('sunday this week'));
        break;
    case 'month':
        $start_date = date('Y-m-01');
        $end_date = date('Y-m-t');
        break;
    case 'quarter':
        $start_date = date('Y-m-01', strtotime('-3 months'));
        $end_date = date('Y-m-d');
        break;
    case 'year':
        $start_date = date('Y-01-01');
        $end_date = date('Y-12-31');
        break;
}

// Get comprehensive statistics
$stats = $pdo->prepare("
    SELECT 
        COUNT(*) as total_complaints,
        SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) as resolved,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress,
        SUM(CASE WHEN priority = 'urgent' THEN 1 ELSE 0 END) as urgent,
        SUM(CASE WHEN priority = 'high' THEN 1 ELSE 0 END) as high_priority,
        AVG(CASE WHEN status = 'resolved' 
            THEN TIMESTAMPDIFF(HOUR, created_at, 
                (SELECT created_at FROM complaint_updates WHERE complaint_id = complaints.id AND status = 'resolved' LIMIT 1)
            ) 
            ELSE NULL END) as avg_resolution_time
    FROM complaints 
    WHERE DATE(created_at) BETWEEN ? AND ?
");
$stats->execute([$start_date, $end_date]);
$stats = $stats->fetch();

// Get daily trends
$daily_trends = $pdo->prepare("
    SELECT 
        DATE(created_at) as date,
        COUNT(*) as total,
        SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) as resolved
    FROM complaints 
    WHERE DATE(created_at) BETWEEN ? AND ?
    GROUP BY DATE(created_at)
    ORDER BY date
");
$daily_trends->execute([$start_date, $end_date]);
$daily_data = $daily_trends->fetchAll();

// Get category breakdown
$category_stats = $pdo->prepare("
    SELECT 
        category,
        COUNT(*) as total,
        SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) as resolved
    FROM complaints 
    WHERE DATE(created_at) BETWEEN ? AND ?
    GROUP BY category
");
$category_stats->execute([$start_date, $end_date]);
$categories = $category_stats->fetchAll();

// Get worker performance
$worker_stats = $pdo->prepare("
    SELECT 
        w.full_name,
        w.worker_id,
        COUNT(DISTINCT ca.complaint_id) as assigned,
        SUM(CASE WHEN ca.status = 'completed' THEN 1 ELSE 0 END) as completed,
        AVG(CASE WHEN ca.completed_date IS NOT NULL 
            THEN TIMESTAMPDIFF(HOUR, ca.assigned_date, ca.completed_date) 
            ELSE NULL END) as avg_completion_time
    FROM workers w
    LEFT JOIN complaint_assignments ca ON w.id = ca.worker_id
        AND DATE(ca.assigned_date) BETWEEN ? AND ?
    GROUP BY w.id
    HAVING assigned > 0
    ORDER BY completed DESC
");
$worker_stats->execute([$start_date, $end_date]);
$workers = $worker_stats->fetchAll();

// Get area wise statistics
$area_stats = $pdo->prepare("
    SELECT 
        SUBSTRING_INDEX(location_address, ',', -1) as area,
        COUNT(*) as total,
        SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) as resolved
    FROM complaints 
    WHERE DATE(created_at) BETWEEN ? AND ?
    GROUP BY area
    ORDER BY total DESC
    LIMIT 10
");
$area_stats->execute([$start_date, $end_date]);
$areas = $area_stats->fetchAll();

// Handle export
if (isset($_GET['export'])) {
    $type = $_GET['export'];
    $filename = "report_{$type}_{$start_date}_to_{$end_date}.csv";
    
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    
    $output = fopen('php://output', 'w');
    
    if ($type == 'complaints') {
        fputcsv($output, ['ID', 'Complaint #', 'User', 'Category', 'Priority', 'Status', 'Created Date', 'Location']);
        
        $data = $pdo->prepare("
            SELECT c.id, c.complaint_number, u.full_name, c.category, c.priority, c.status, c.created_at, c.location_address
            FROM complaints c
            JOIN users u ON c.user_id = u.id
            WHERE DATE(c.created_at) BETWEEN ? AND ?
            ORDER BY c.created_at DESC
        ");
        $data->execute([$start_date, $end_date]);
        
        while($row = $data->fetch()) {
            fputcsv($output, $row);
        }
    }
    
    fclose($output);
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - City Waste Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        body {
            background: #f4f6f9;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .main-content {
            padding: 30px;
            margin-left: 280px;
        }
        .report-header {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            text-align: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            margin-bottom: 20px;
        }
        .stat-number {
            font-size: 32px;
            font-weight: 700;
            color: #1e293b;
        }
        .stat-label {
            color: #64748b;
            font-size: 14px;
        }
        .chart-container {
            background: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        .metric-badge {
            background: #f8fafc;
            border-radius: 8px;
            padding: 15px;
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    
    <div class="main-content">
        <div class="report-header">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2><i class="fas fa-chart-bar me-2"></i>Reports & Analytics</h2>
                <div>
                    <a href="?export=complaints&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>" class="btn btn-success me-2">
                        <i class="fas fa-download me-2"></i>Export CSV
                    </a>
                    <a href="print_report.php?start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>" class="btn btn-primary" target="_blank">
                        <i class="fas fa-print me-2"></i>Print Report
                    </a>
                </div>
            </div>
            
            <!-- Date Range Filter -->
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-2">
                    <label class="form-label">Quick Range</label>
                    <select class="form-select" name="range" onchange="this.form.submit()">
                        <option value="today" <?php echo $date_range == 'today' ? 'selected' : ''; ?>>Today</option>
                        <option value="week" <?php echo $date_range == 'week' ? 'selected' : ''; ?>>This Week</option>
                        <option value="month" <?php echo $date_range == 'month' ? 'selected' : ''; ?>>This Month</option>
                        <option value="quarter" <?php echo $date_range == 'quarter' ? 'selected' : ''; ?>>Last 3 Months</option>
                        <option value="year" <?php echo $date_range == 'year' ? 'selected' : ''; ?>>This Year</option>
                        <option value="custom" <?php echo $date_range == 'custom' ? 'selected' : ''; ?>>Custom Range</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Start Date</label>
                    <input type="date" class="form-control" name="start_date" value="<?php echo $start_date; ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">End Date</label>
                    <input type="date" class="form-control" name="end_date" value="<?php echo $end_date; ?>">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100">Apply</button>
                </div>
                <div class="col-md-2">
                    <a href="reports.php" class="btn btn-secondary w-100">Reset</a>
                </div>
            </form>
        </div>

        <!-- Key Metrics -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-number"><?php echo $stats['total_complaints']; ?></div>
                    <div class="stat-label">Total Complaints</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-number text-success"><?php echo $stats['resolved']; ?></div>
                    <div class="stat-label">Resolved</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-number text-warning"><?php echo $stats['pending']; ?></div>
                    <div class="stat-label">Pending</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-number"><?php echo round($stats['avg_resolution_time'] ?? 0); ?></div>
                    <div class="stat-label">Avg Resolution (Hours)</div>
                </div>
            </div>
        </div>

        <!-- Charts Row -->
        <div class="row">
            <div class="col-md-8">
                <div class="chart-container">
                    <h5 class="mb-3">Daily Complaint Trends</h5>
                    <canvas id="trendsChart" height="300"></canvas>
                </div>
            </div>
            <div class="col-md-4">
                <div class="chart-container">
                    <h5 class="mb-3">Category Distribution</h5>
                    <canvas id="categoryChart" height="300"></canvas>
                </div>
            </div>
        </div>

        <!-- Priority Breakdown -->
        <div class="row mb-4">
            <div class="col-md-12">
                <div class="chart-container">
                    <h5 class="mb-3">Priority Breakdown</h5>
                    <div class="row">
                        <div class="col-md-3">
                            <div class="metric-badge">
                                <div class="d-flex justify-content-between">
                                    <span>Urgent</span>
                                    <span class="badge bg-danger"><?php echo $stats['urgent']; ?></span>
                                </div>
                                <div class="progress mt-2">
                                    <?php $urgent_percent = $stats['total_complaints'] > 0 ? round(($stats['urgent'] / $stats['total_complaints']) * 100) : 0; ?>
                                    <div class="progress-bar bg-danger" style="width: <?php echo $urgent_percent; ?>%">