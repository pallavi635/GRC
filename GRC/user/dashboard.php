<?php
require_once 'config.php';
requireRole('user');

// Get user complaints
$stmt = $pdo->prepare("SELECT * FROM complaints WHERE user_id = ? ORDER BY created_at DESC");
$stmt->execute([$_SESSION['user_id']]);
$complaints = $stmt->fetchAll();

// Get complaint statistics
$stmt = $pdo->prepare("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress,
        SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) as resolved
    FROM complaints 
    WHERE user_id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$stats = $stmt->fetch();

// Get recent notifications
$stmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
$stmt->execute([$_SESSION['user_id']]);
$notifications = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Dashboard - City Waste Management</title>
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
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .navbar-brand {
            color: white !important;
            font-size: 24px;
            font-weight: 600;
        }
        .nav-link {
            color: rgba(255,255,255,0.9) !important;
        }
        .nav-link:hover {
            color: white !important;
        }
        .sidebar {
            background: white;
            min-height: calc(100vh - 76px);
            box-shadow: 2px 0 10px rgba(0,0,0,0.1);
            padding: 20px;
        }
        .sidebar-menu {
            list-style: none;
            padding: 0;
        }
        .sidebar-menu li {
            margin-bottom: 10px;
        }
        .sidebar-menu a {
            display: block;
            padding: 12px 15px;
            color: #555;
            text-decoration: none;
            border-radius: 8px;
            transition: all 0.3s;
        }
        .sidebar-menu a:hover, .sidebar-menu a.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        .sidebar-menu i {
            margin-right: 10px;
            width: 20px;
        }
        .main-content {
            padding: 30px;
        }
        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            margin-bottom: 20px;
            transition: transform 0.3s;
        }
        .stat-card:hover {
            transform: translateY(-5px);
        }
        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            margin-bottom: 15px;
        }
        .stat-value {
            font-size: 28px;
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
        }
        .badge-status {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
        }
        .badge-pending { background: #fff3cd; color: #856404; }
        .badge-assigned { background: #cce5ff; color: #004085; }
        .badge-resolved { background: #d4edda; color: #155724; }
        .btn-new-complaint {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 12px 25px;
            border-radius: 8px;
            font-weight: 500;
            margin-bottom: 20px;
        }
        .btn-new-complaint:hover {
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102,126,234,0.4);
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg">
        <div class="container-fluid">
            <a class="navbar-brand" href="#">
                <i class="fas fa-trash-alt me-2"></i>City Waste Management
            </a>
            <div class="ms-auto d-flex align-items-center">
                <span class="text-white me-3">
                    <i class="fas fa-user-circle me-1"></i><?php echo $_SESSION['user_name']; ?>
                </span>
                <a href="../logout.php" class="btn btn-light btn-sm">
                    <i class="fas fa-sign-out-alt me-1"></i>Logout
                </a>
            </div>
        </div>
    </nav>

    <div class="container-fluid">
        <div class="row">
            <div class="col-md-3 col-lg-2 px-0">
                <div class="sidebar">
                    <ul class="sidebar-menu">
                        <li><a href="dashboard.php" class="active"><i class="fas fa-tachometer-alt"></i>Dashboard</a></li>
                        <li><a href="new_complaint.php"><i class="fas fa-plus-circle"></i>New Complaint</a></li>
                        <li><a href="my_complaints.php"><i class="fas fa-list"></i>My Complaints</a></li>
                        <li><a href="track_complaint.php"><i class="fas fa-search"></i>Track Complaint</a></li>
                        <li><a href="feedback.php"><i class="fas fa-star"></i>Feedback</a></li>
                        <li><a href="notifications.php"><i class="fas fa-bell"></i>Notifications 
                            <?php if(count($notifications) > 0): ?>
                                <span class="badge bg-danger"><?php echo count($notifications); ?></span>
                            <?php endif; ?>
                        </a></li>
                        <li><a href="profile.php"><i class="fas fa-user"></i>Profile</a></li>
                        <li><a href="settings.php"><i class="fas fa-cog"></i>Settings</a></li>
                    </ul>
                </div>
            </div>
            <div class="col-md-9 col-lg-10">
                <div class="main-content">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h2>Welcome, <?php echo $_SESSION['user_name']; ?>!</h2>
                        <a href="new_complaint.php" class="btn btn-new-complaint">
                            <i class="fas fa-plus-circle me-2"></i>Register New Complaint
                        </a>
                    </div>

                    <!-- Statistics Cards -->
                    <div class="row">
                        <div class="col-md-3">
                            <div class="stat-card">
                                <div class="stat-icon" style="background: #e3f2fd; color: #1976d2;">
                                    <i class="fas fa-clipboard-list"></i>
                                </div>
                                <div class="stat-value"><?php echo $stats['total'] ?? 0; ?></div>
                                <div class="stat-label">Total Complaints</div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="stat-card">
                                <div class="stat-icon" style="background: #fff3e0; color: #f57c00;">
                                    <i class="fas fa-clock"></i>
                                </div>
                                <div class="stat-value"><?php echo $stats['pending'] ?? 0; ?></div>
                                <div class="stat-label">Pending</div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="stat-card">
                                <div class="stat-icon" style="background: #e8f5e8; color: #388e3c;">
                                    <i class="fas fa-spinner"></i>
                                </div>
                                <div class="stat-value"><?php echo $stats['in_progress'] ?? 0; ?></div>
                                <div class="stat-label">In Progress</div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="stat-card">
                                <div class="stat-icon" style="background: #e8eaf6; color: #3f51b5;">
                                    <i class="fas fa-check-circle"></i>
                                </div>
                                <div class="stat-value"><?php echo $stats['resolved'] ?? 0; ?></div>
                                <div class="stat-label">Resolved</div>
                            </div>
                        </div>
                    </div>

                    <!-- Recent Complaints -->
                    <div class="row mt-4">
                        <div class="col-12">
                            <div class="card">
                                <div class="card-header bg-white">
                                    <h5 class="mb-0">Recent Complaints</h5>
                                </div>
                                <div class="card-body">
                                    <?php if (empty($complaints)): ?>
                                        <p class="text-muted text-center py-4">No complaints yet. 
                                            <a href="new_complaint.php">Register your first complaint</a>
                                        </p>
                                    <?php else: ?>
                                        <?php foreach(array_slice($complaints, 0, 5) as $complaint): ?>
                                            <div class="complaint-card">
                                                <div class="row align-items-center">
                                                    <div class="col-md-4">
                                                        <strong>#<?php echo $complaint['complaint_number']; ?></strong>
                                                    </div>
                                                    <div class="col-md-3">
                                                        <span class="badge-status badge-<?php echo $complaint['status']; ?>">
                                                            <?php echo ucfirst($complaint['status']); ?>
                                                        </span>
                                                    </div>
                                                    <div class="col-md-3">
                                                        <small><?php echo date('d M Y', strtotime($complaint['created_at'])); ?></small>
                                                    </div>
                                                    <div class="col-md-2 text-end">
                                                        <a href="view_complaint.php?id=<?php echo $complaint['id']; ?>" 
                                                           class="btn btn-sm btn-outline-primary">
                                                            View
                                                        </a>
                                                    </div>
                                                </div>
                                                <p class="mt-2 mb-0"><?php echo substr($complaint['description'], 0, 100); ?>...</p>
                                            </div>
                                        <?php endforeach; ?>
                                        
                                        <?php if(count($complaints) > 5): ?>
                                            <div class="text-center mt-3">
                                                <a href="my_complaints.php" class="btn btn-link">View All Complaints</a>
                                            </div>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Quick Actions -->
                    <div class="row mt-4">
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header bg-white">
                                    <h5 class="mb-0"><i class="fas fa-bell me-2"></i>Recent Notifications</h5>
                                </div>
                                <div class="card-body">
                                    <?php if (empty($notifications)): ?>
                                        <p class="text-muted text-center py-3">No new notifications</p>
                                    <?php else: ?>
                                        <?php foreach($notifications as $notification): ?>
                                            <div class="d-flex align-items-start mb-3">
                                                <div class="me-3">
                                                    <i class="fas fa-circle text-primary" style="font-size: 8px;"></i>
                                                </div>
                                                <div>
                                                    <p class="mb-1"><?php echo $notification['message']; ?></p>
                                                    <small class="text-muted">
                                                        <?php echo date('d M Y H:i', strtotime($notification['created_at'])); ?>
                                                    </small>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header bg-white">
                                    <h5 class="mb-0"><i class="fas fa-calendar-alt me-2"></i>Collection Schedule</h5>
                                </div>
                                <div class="card-body">
                                    <p class="text-muted">Next collection in your area:</p>
                                    <?php
                                    $stmt = $pdo->query("SELECT * FROM collection_schedule WHERE status='active' LIMIT 3");
                                    $schedules = $stmt->fetchAll();
                                    ?>
                                    <?php foreach($schedules as $schedule): ?>
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <span><i class="fas fa-map-marker-alt me-2 text-primary"></i><?php echo $schedule['area']; ?></span>
                                            <span class="badge bg-info"><?php echo $schedule['day_of_week']; ?> <?php echo $schedule['collection_time']; ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>