<?php
require_once '../config.php';
requireRole('admin');

// Get comprehensive statistics
$stats = $pdo->query("
    SELECT 
        (SELECT COUNT(*) FROM users) as total_users,
        (SELECT COUNT(*) FROM users WHERE role = 'user') as total_citizens,
        (SELECT COUNT(*) FROM users WHERE role = 'worker') as total_workers,
        (SELECT COUNT(*) FROM users WHERE role = 'admin') as total_admins,
        (SELECT COUNT(*) FROM complaints) as total_complaints,
        (SELECT COUNT(*) FROM complaints WHERE status = 'pending') as pending_complaints,
        (SELECT COUNT(*) FROM complaints WHERE status = 'assigned') as assigned_complaints,
        (SELECT COUNT(*) FROM complaints WHERE status = 'in_progress') as in_progress_complaints,
        (SELECT COUNT(*) FROM complaints WHERE status = 'resolved') as resolved_complaints,
        (SELECT COUNT(*) FROM complaints WHERE DATE(created_at) = CURDATE()) as today_complaints,
        (SELECT COUNT(*) FROM complaints WHERE WEEK(created_at) = WEEK(CURDATE())) as weekly_complaints,
        (SELECT COUNT(*) FROM complaints WHERE MONTH(created_at) = MONTH(CURDATE())) as monthly_complaints
")->fetch();

// Get recent complaints
$recent_complaints = $pdo->query("
    SELECT c.*, u.full_name, u.email, u.phone 
    FROM complaints c 
    JOIN users u ON c.user_id = u.id 
    ORDER BY c.created_at DESC 
    LIMIT 10
")->fetchAll();

// Get worker performance
$worker_performance = $pdo->query("
    SELECT 
        w.id,
        w.full_name,
        w.worker_id,
        w.area_assigned,
        w.status as worker_status,
        COUNT(DISTINCT ca.complaint_id) as assigned_complaints,
        SUM(CASE WHEN ca.status = 'completed' THEN 1 ELSE 0 END) as completed_complaints,
        SUM(CASE WHEN ca.status = 'in_progress' THEN 1 ELSE 0 END) as in_progress_complaints,
        ROUND(AVG(CASE WHEN ca.completed_date IS NOT NULL 
            THEN TIMESTAMPDIFF(HOUR, ca.assigned_date, ca.completed_date) 
            ELSE NULL END), 2) as avg_completion_hours
    FROM workers w
    LEFT JOIN complaint_assignments ca ON w.id = ca.worker_id
    GROUP BY w.id
    ORDER BY completed_complaints DESC
    LIMIT 5
")->fetchAll();

// Get category wise complaints
$category_stats = $pdo->query("
    SELECT category, COUNT(*) as count,
    SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) as resolved_count
    FROM complaints 
    GROUP BY category
")->fetchAll();

// Get monthly trends for chart
$monthly_trends = $pdo->query("
    SELECT 
        DATE_FORMAT(created_at, '%Y-%m') as month,
        COUNT(*) as total,
        SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) as resolved
    FROM complaints 
    WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
    ORDER BY month DESC
")->fetchAll();

// Get recent activities
$recent_activities = $pdo->query("
    SELECT al.*, u.full_name 
    FROM activity_logs al 
    JOIN users u ON al.user_id = u.id 
    ORDER BY al.created_at DESC 
    LIMIT 10
")->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - City Waste Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            background: #f4f6f9;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .wrapper {
            display: flex;
            min-height: 100vh;
        }

        /* Sidebar Styles */
        .sidebar {
            width: 280px;
            background: linear-gradient(135deg, #1e293b 0%, #0f172a 100%);
            color: white;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
            transition: all 0.3s;
            z-index: 1000;
        }

        .sidebar-header {
            padding: 25px 20px;
            text-align: center;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }

        .sidebar-header h3 {
            margin: 0;
            font-size: 24px;
            font-weight: 700;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .sidebar-header p {
            margin: 5px 0 0;
            font-size: 12px;
            color: #94a3b8;
        }

        .sidebar-menu {
            padding: 20px 0;
        }

        .menu-category {
            padding: 10px 25px;
            font-size: 12px;
            text-transform: uppercase;
            color: #64748b;
            letter-spacing: 1px;
        }

        .menu-item {
            padding: 12px 25px;
            display: flex;
            align-items: center;
            color: #cbd5e1;
            text-decoration: none;
            transition: all 0.3s;
            margin: 2px 10px;
            border-radius: 8px;
        }

        .menu-item:hover,
        .menu-item.active {
            background: rgba(255,255,255,0.1);
            color: white;
        }

        .menu-item i {
            width: 30px;
            font-size: 18px;
        }

        .menu-item span {
            flex: 1;
        }

        .menu-item .badge {
            background: #ef4444;
            color: white;
            font-size: 10px;
            padding: 3px 6px;
            border-radius: 10px;
        }

        /* Main Content */
        .main-content {
            flex: 1;
            margin-left: 280px;
            padding: 20px 30px;
        }

        /* Top Navigation */
        .top-nav {
            background: white;
            padding: 15px 25px;
            border-radius: 15px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            margin-bottom: 25px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .page-title h2 {
            margin: 0;
            color: #1e293b;
            font-size: 24px;
            font-weight: 600;
        }

        .page-title p {
            margin: 5px 0 0;
            color: #64748b;
            font-size: 14px;
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 25px;
        }

        .notification {
            position: relative;
            cursor: pointer;
        }

        .notification i {
            font-size: 20px;
            color: #64748b;
        }

        .notification .badge {
            position: absolute;
            top: -5px;
            right: -5px;
            background: #ef4444;
            color: white;
            font-size: 10px;
            padding: 3px 6px;
            border-radius: 10px;
        }

        .user-dropdown {
            display: flex;
            align-items: center;
            gap: 12px;
            cursor: pointer;
            padding: 5px 10px;
            border-radius: 8px;
            transition: background 0.3s;
        }

        .user-dropdown:hover {
            background: #f8fafc;
        }

        .avatar {
            width: 45px;
            height: 45px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 18px;
        }

        .user-info-text {
            line-height: 1.4;
        }

        .user-info-text strong {
            display: block;
            color: #1e293b;
        }

        .user-info-text small {
            color: #64748b;
            font-size: 12px;
        }

        /* Stat Cards */
        .stat-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            display: flex;
            align-items: center;
            justify-content: space-between;
            transition: transform 0.3s, box-shadow 0.3s;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }

        .stat-info h3 {
            margin: 0;
            font-size: 32px;
            font-weight: 700;
            color: #1e293b;
        }

        .stat-info p {
            margin: 5px 0 0;
            color: #64748b;
            font-size: 14px;
        }

        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
        }

        /* Chart Container */
        .chart-container {
            background: white;
            padding: 20px;
            border-radius: 15px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            margin-bottom: 25px;
        }

        /* Tables */
        .card {
            background: white;
            border: none;
            border-radius: 15px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            margin-bottom: 25px;
        }

        .card-header {
            background: white;
            border-bottom: 1px solid #e2e8f0;
            padding: 20px 25px;
            border-radius: 15px 15px 0 0 !important;
        }

        .card-header h5 {
            margin: 0;
            color: #1e293b;
            font-weight: 600;
        }

        .card-body {
            padding: 25px;
        }

        .table {
            margin-bottom: 0;
        }

        .table th {
            border-top: none;
            color: #64748b;
            font-weight: 600;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
            display: inline-block;
        }

        .status-pending { background: #fff3cd; color: #856404; }
        .status-assigned { background: #cce5ff; color: #004085; }
        .status-in_progress { background: #d1ecf1; color: #0c5460; }
        .status-resolved { background: #d4edda; color: #155724; }
        .status-rejected { background: #f8d7da; color: #721c24; }

        .action-btn {
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 12px;
            margin: 0 3px;
            transition: all 0.3s;
        }

        .action-btn:hover {
            transform: translateY(-2px);
        }

        .progress {
            height: 6px;
            border-radius: 3px;
        }

        .activity-item {
            padding: 12px 0;
            border-bottom: 1px solid #e2e8f0;
        }

        .activity-item:last-child {
            border-bottom: none;
        }

        @media (max-width: 768px) {
            .sidebar {
                margin-left: -280px;
            }
            .main-content {
                margin-left: 0;
            }
        }
    </style>
</head>
<body>
    <div class="wrapper">
        <!-- Sidebar -->
        <div class="sidebar">
            <div class="sidebar-header">
                <h3><i class="fas fa-trash-alt me-2"></i>CityWaste</h3>
                <p>Admin Panel v2.0</p>
            </div>
            <div class="sidebar-menu">
                <div class="menu-category">MAIN</div>
                <a href="dashboard.php" class="menu-item active">
                    <i class="fas fa-tachometer-alt"></i>
                    <span>Dashboard</span>
                </a>
                <a href="all_complaints.php" class="menu-item">
                    <i class="fas fa-clipboard-list"></i>
                    <span>All Complaints</span>
                    <span class="badge"><?php echo $stats['pending_complaints']; ?></span>
                </a>
                <a href="assign_complaint.php" class="menu-item">
                    <i class="fas fa-tasks"></i>
                    <span>Assign Complaints</span>
                </a>

                <div class="menu-category">MANAGEMENT</div>
                <a href="users.php" class="menu-item">
                    <i class="fas fa-users"></i>
                    <span>Users</span>
                </a>
                <a href="workers.php" class="menu-item">
                    <i class="fas fa-hard-hat"></i>
                    <span>Workers</span>
                </a>
                <a href="reports.php" class="menu-item">
                    <i class="fas fa-chart-bar"></i>
                    <span>Reports</span>
                </a>
                <a href="schedule.php" class="menu-item">
                    <i class="fas fa-calendar-alt"></i>
                    <span>Collection Schedule</span>
                </a>

                <div class="menu-category">SYSTEM</div>
                <a href="feedback.php" class="menu-item">
                    <i class="fas fa-star"></i>
                    <span>Feedback</span>
                </a>
                <a href="settings.php" class="menu-item">
                    <i class="fas fa-cog"></i>
                    <span>Settings</span>
                </a>
                <a href="profile.php" class="menu-item">
                    <i class="fas fa-user"></i>
                    <span>Profile</span>
                </a>
                <hr style="border-color: rgba(255,255,255,0.1); margin: 20px 0;">
                <a href="../logout.php" class="menu-item">
                    <i class="fas fa-sign-out-alt"></i>
                    <span>Logout</span>
                </a>
            </div>
        </div>

        <!-- Main Content -->
        <div class="main-content">
            <!-- Top Navigation -->
            <div class="top-nav">
                <div class="page-title">
                    <h2>Dashboard</h2>
                    <p>Welcome back, <?php echo $_SESSION['user_name']; ?>! Here's your overview.</p>
                </div>
                <div class="user-info">
                    <div class="notification">
                        <i class="fas fa-bell"></i>
                        <span class="badge">3</span>
                    </div>
                    <div class="user-dropdown">
                        <div class="avatar">
                            <?php echo strtoupper(substr($_SESSION['user_name'], 0, 2)); ?>
                        </div>
                        <div class="user-info-text">
                            <strong><?php echo $_SESSION['user_name']; ?></strong>
                            <small>Administrator</small>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Statistics Cards -->
            <div class="stat-row">
                <div class="stat-card">
                    <div class="stat-info">
                        <h3><?php echo $stats['total_complaints']; ?></h3>
                        <p>Total Complaints</p>
                    </div>
                    <div class="stat-icon" style="background: #e8f4fd; color: #2196f3;">
                        <i class="fas fa-clipboard-list"></i>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-info">
                        <h3><?php echo $stats['pending_complaints']; ?></h3>
                        <p>Pending</p>
                    </div>
                    <div class="stat-icon" style="background: #fff3e0; color: #ff9800;">
                        <i class="fas fa-clock"></i>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-info">
                        <h3><?php echo $stats['assigned_complaints']; ?></h3>
                        <p>Assigned</p>
                    </div>
                    <div class="stat-icon" style="background: #e3f2fd; color: #1976d2;">
                        <i class="fas fa-user-check"></i>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-info">
                        <h3><?php echo $stats['in_progress_complaints']; ?></h3>
                        <p>In Progress</p>
                    </div>
                    <div class="stat-icon" style="background: #f3e5f5; color: #9c27b0;">
                        <i class="fas fa-spinner"></i>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-info">
                        <h3><?php echo $stats['resolved_complaints']; ?></h3>
                        <p>Resolved</p>
                    </div>
                    <div class="stat-icon" style="background: #e8f5e9; color: #4caf50;">
                        <i class="fas fa-check-circle"></i>
                    </div>
                </div>
            </div>

            <!-- Second Row Stats -->
            <div class="stat-row">
                <div class="stat-card">
                    <div class="stat-info">
                        <h3><?php echo $stats['total_users']; ?></h3>
                        <p>Total Users</p>
                    </div>
                    <div class="stat-icon" style="background: #ffebee; color: #f44336;">
                        <i class="fas fa-users"></i>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-info">
                        <h3><?php echo $stats['total_workers']; ?></h3>
                        <p>Workers</p>
                    </div>
                    <div class="stat-icon" style="background: #e0f2f1; color: #009688;">
                        <i class="fas fa-hard-hat"></i>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-info">
                        <h3><?php echo $stats['today_complaints']; ?></h3>
                        <p>Today's Complaints</p>
                    </div>
                    <div class="stat-icon" style="background: #fff8e1; color: #ffc107;">
                        <i class="fas fa-calendar-day"></i>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-info">
                        <h3><?php echo $stats['weekly_complaints']; ?></h3>
                        <p>This Week</p>
                    </div>
                    <div class="stat-icon" style="background: #e8eaf6; color: #3f51b5;">
                        <i class="fas fa-calendar-week"></i>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-info">
                        <h3><?php echo $stats['monthly_complaints']; ?></h3>
                        <p>This Month</p>
                    </div>
                    <div class="stat-icon" style="background: #fce4ec; color: #e91e63;">
                        <i class="fas fa-calendar-alt"></i>
                    </div>
                </div>
            </div>

            <!-- Charts Row -->
            <div class="row">
                <div class="col-md-8">
                    <div class="chart-container">
                        <canvas id="complaintTrends"></canvas>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="chart-container">
                        <canvas id="categoryDistribution"></canvas>
                    </div>
                </div>
            </div>

            <!-- Recent Complaints Table -->
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5><i class="fas fa-clock me-2"></i>Recent Complaints</h5>
                    <a href="all_complaints.php" class="btn btn-primary btn-sm">View All</a>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Complaint #</th>
                                    <th>User</th>
                                    <th>Category</th>
                                    <th>Location</th>
                                    <th>Status</th>
                                    <th>Date</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($recent_complaints as $complaint): ?>
                                <tr>
                                    <td><strong>#<?php echo $complaint['complaint_number']; ?></strong></td>
                                    <td>
                                        <?php echo $complaint['full_name']; ?><br>
                                        <small><?php echo $complaint['phone']; ?></small>
                                    </td>
                                    <td><?php echo str_replace('_', ' ', ucfirst($complaint['category'])); ?></td>
                                    <td><?php echo substr($complaint['location_address'], 0, 30); ?>...</td>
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
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Worker Performance & Recent Activities -->
            <div class="row">
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header">
                            <h5><i class="fas fa-hard-hat me-2"></i>Top Performing Workers</h5>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>Worker</th>
                                            <th>Area</th>
                                            <th>Assigned</th>
                                            <th>Completed</th>
                                            <th>Performance</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach($worker_performance as $worker): ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo $worker['full_name']; ?></strong><br>
                                                <small>ID: <?php echo $worker['worker_id']; ?></small>
                                            </td>
                                            <td><?php echo $worker['area_assigned'] ?? 'N/A'; ?></td>
                                            <td><?php echo $worker['assigned_complaints']; ?></td>
                                            <td><?php echo $worker['completed_complaints']; ?></td>
                                            <td>
                                                <?php 
                                                $performance = $worker['assigned_complaints'] > 0 
                                                    ? round(($worker['completed_complaints'] / $worker['assigned_complaints']) * 100) 
                                                    : 0;
                                                ?>
                                                <div class="progress">
                                                    <div class="progress-bar bg-success" style="width: <?php echo $performance; ?>%">
                                                        <?php echo $performance; ?>%
                                                    </div>
                                                </div>
                                                <small class="text-muted">Avg: <?php echo $worker['avg_completion_hours'] ?? 0; ?> hrs</small>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header">
                            <h5><i class="fas fa-history me-2"></i>Recent Activities</h5>
                        </div>
                        <div class="card-body">
                            <?php foreach($recent_activities as $activity): ?>
                            <div class="activity-item d-flex">
                                <div class="me-3">
                                    <i class="fas fa-circle text-primary" style="font-size: 8px;"></i>
                                </div>
                                <div class="flex-grow-1">
                                    <p class="mb-1"><strong><?php echo $activity['full_name']; ?></strong> <?php echo $activity['action']; ?></p>
                                    <small class="text-muted">
                                        <i class="far fa-clock me-1"></i>
                                        <?php echo date('d M Y H:i', strtotime($activity['created_at'])); ?>
                                    </small>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Monthly Trends Chart
        const ctx1 = document.getElementById('complaintTrends').getContext('2d');
        new Chart(ctx1, {
            type: 'line',
            data: {
                labels: <?php 
                    $months = array_column($monthly_trends, 'month');
                    echo json_encode(array_map(function($m) { 
                        return date('M Y', strtotime($m . '-01')); 
                    }, $months));
                ?>,
                datasets: [{
                    label: 'Total Complaints',
                    data: <?php echo json_encode(array_column($monthly_trends, 'total')); ?>,
                    borderColor: '#667eea',
                    backgroundColor: 'rgba(102, 126, 234, 0.1)',
                    tension: 0.4,
                    fill: true
                }, {
                    label: 'Resolved',
                    data: <?php echo json_encode(array_column($monthly_trends, 'resolved')); ?>,
                    borderColor: '#10b981',
                    backgroundColor: 'rgba(16, 185, 129, 0.1)',
                    tension: 0.4,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    title: {
                        display: true,
                        text: '6-Month Complaint Trends'
                    },
                    legend: {
                        display: true,
                        position: 'bottom'
                    }
                }
            }
        });

        // Category Distribution Chart
        const ctx2 = document.getElementById('categoryDistribution').getContext('2d');
        new Chart(ctx2, {
            type: 'doughnut',
            data: {
                labels: <?php echo json_encode(array_map(function($c) {
                    return str_replace('_', ' ', ucfirst($c['category']));
                }, $category_stats)); ?>,
                datasets: [{
                    data: <?php echo json_encode(array_column($category_stats, 'count')); ?>,
                    backgroundColor: ['#667eea', '#f59e0b', '#10b981', '#ef4444', '#8b5cf6']
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    title: {
                        display: true,
                        text: 'Complaints by Category'
                    },
                    legend: {
                        display: true,
                        position: 'bottom'
                    }
                }
            }
        });
    </script>
</body>
</html>