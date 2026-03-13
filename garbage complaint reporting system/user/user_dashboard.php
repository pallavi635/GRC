<?php
require_once '../config.php';
requireRole('user');

// Get user complaints statistics
$stmt = $pdo->prepare("
    SELECT 
        COUNT(*) as total_complaints,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'assigned' THEN 1 ELSE 0 END) as assigned,
        SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress,
        SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) as resolved,
        SUM(CASE WHEN DATE(created_at) = CURDATE() THEN 1 ELSE 0 END) as today
    FROM complaints 
    WHERE user_id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$stats = $stmt->fetch();

// Get recent complaints
$stmt = $pdo->prepare("
    SELECT * FROM complaints 
    WHERE user_id = ? 
    ORDER BY created_at DESC 
    LIMIT 5
");
$stmt->execute([$_SESSION['user_id']]);
$recent_complaints = $stmt->fetchAll();

// Get recent notifications
$stmt = $pdo->prepare("
    SELECT * FROM notifications 
    WHERE user_id = ? 
    ORDER BY created_at DESC 
    LIMIT 5
");
$stmt->execute([$_SESSION['user_id']]);
$notifications = $stmt->fetchAll();

// Mark notifications as read
$stmt = $pdo->prepare("
    UPDATE notifications 
    SET is_read = 1 
    WHERE user_id = ? AND is_read = 0
");
$stmt->execute([$_SESSION['user_id']]);

// Get user details
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();

// Get upcoming collection schedule for user's area
$user_area = trim(substr($user['address'], strrpos($user['address'], ',') + 1));
$stmt = $pdo->prepare("
    SELECT * FROM collection_schedule 
    WHERE area LIKE ? AND status = 'active'
    ORDER BY FIELD(day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday')
");
$stmt->execute(["%$user_area%"]);
$schedule = $stmt->fetchAll();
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
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            background: #f4f6f9;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        /* Navbar Styles */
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

        .navbar-brand i {
            margin-right: 10px;
        }

        .user-dropdown {
            display: flex;
            align-items: center;
            gap: 15px;
            color: white;
        }

        .user-avatar {
            width: 45px;
            height: 45px;
            background: rgba(255,255,255,0.2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            font-weight: bold;
            border: 2px solid white;
        }

        /* Main Content */
        .main-content {
            padding: 30px;
            max-width: 1400px;
            margin: 0 auto;
        }

        /* Welcome Section */
        .welcome-section {
            background: white;
            border-radius: 20px;
            padding: 30px;
            margin-bottom: 30px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            position: relative;
            overflow: hidden;
        }

        .welcome-section::before {
            content: '';
            position: absolute;
            top: -50px;
            right: -50px;
            width: 200px;
            height: 200px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 50%;
            opacity: 0.1;
        }

        .welcome-title {
            font-size: 32px;
            font-weight: 700;
            color: #333;
            margin-bottom: 10px;
        }

        .welcome-text {
            color: #666;
            font-size: 16px;
            margin-bottom: 20px;
        }

        .quick-action-btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 12px 30px;
            border-radius: 10px;
            text-decoration: none;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            transition: transform 0.3s;
        }

        .quick-action-btn:hover {
            transform: translateY(-2px);
            color: white;
            box-shadow: 0 5px 15px rgba(102,126,234,0.4);
        }

        /* Stat Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            display: flex;
            align-items: center;
            justify-content: space-between;
            transition: transform 0.3s;
        }

        .stat-card:hover {
            transform: translateY(-5px);
        }

        .stat-info h3 {
            margin: 0;
            font-size: 32px;
            font-weight: 700;
            color: #333;
        }

        .stat-info p {
            margin: 5px 0 0;
            color: #666;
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

        /* Section Titles */
        .section-title {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .section-title h2 {
            font-size: 24px;
            font-weight: 600;
            color: #333;
            margin: 0;
        }

        .section-title a {
            color: #667eea;
            text-decoration: none;
            font-weight: 500;
        }

        /* Complaint Cards */
        .complaint-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .complaint-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            border-left: 4px solid;
            transition: transform 0.3s;
        }

        .complaint-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.1);
        }

        .complaint-header {
            display: flex;
            justify-content: space-between;
            align-items: start;
            margin-bottom: 12px;
        }

        .complaint-number {
            font-size: 16px;
            font-weight: 600;
            color: #333;
        }

        .complaint-date {
            font-size: 12px;
            color: #999;
        }

        .complaint-title {
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 10px;
            color: #333;
        }

        .complaint-status {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
            margin-bottom: 12px;
        }

        .status-pending { background: #fff3cd; color: #856404; }
        .status-assigned { background: #cce5ff; color: #004085; }
        .status-in_progress { background: #d1ecf1; color: #0c5460; }
        .status-resolved { background: #d4edda; color: #155724; }

        .complaint-meta {
            display: flex;
            gap: 15px;
            font-size: 13px;
            color: #666;
            margin-bottom: 15px;
        }

        .complaint-meta i {
            width: 16px;
            margin-right: 5px;
            color: #667eea;
        }

        .complaint-actions {
            display: flex;
            gap: 10px;
        }

        .btn-view {
            flex: 1;
            padding: 8px;
            border: 1px solid #667eea;
            border-radius: 8px;
            color: #667eea;
            text-decoration: none;
            text-align: center;
            font-size: 13px;
            font-weight: 500;
            transition: all 0.3s;
        }

        .btn-view:hover {
            background: #667eea;
            color: white;
        }

        .btn-track {
            flex: 1;
            padding: 8px;
            background: #f8f9fa;
            border: 1px solid #ddd;
            border-radius: 8px;
            color: #666;
            text-decoration: none;
            text-align: center;
            font-size: 13px;
            font-weight: 500;
            transition: all 0.3s;
        }

        .btn-track:hover {
            background: #e9ecef;
        }

        /* Notification List */
        .notification-list {
            background: white;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }

        .notification-item {
            padding: 15px;
            border-bottom: 1px solid #eee;
            display: flex;
            align-items: start;
            gap: 15px;
        }

        .notification-item:last-child {
            border-bottom: none;
        }

        .notification-icon {
            width: 40px;
            height: 40px;
            background: #f0f4ff;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #667eea;
            font-size: 18px;
        }

        .notification-content {
            flex: 1;
        }

        .notification-title {
            font-weight: 600;
            margin-bottom: 5px;
            color: #333;
        }

        .notification-message {
            color: #666;
            font-size: 14px;
            margin-bottom: 5px;
        }

        .notification-time {
            color: #999;
            font-size: 12px;
        }

        /* Schedule Card */
        .schedule-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }

        .schedule-item {
            display: flex;
            align-items: center;
            padding: 12px;
            border-bottom: 1px solid #eee;
        }

        .schedule-item:last-child {
            border-bottom: none;
        }

        .schedule-day {
            min-width: 100px;
            font-weight: 600;
            color: #667eea;
        }

        .schedule-time {
            min-width: 100px;
            color: #666;
        }

        .schedule-area {
            flex: 1;
            color: #333;
        }

        .no-schedule {
            color: #999;
            text-align: center;
            padding: 30px;
            font-style: italic;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .main-content {
                padding: 20px;
            }
            
            .welcome-title {
                font-size: 24px;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .complaint-grid {
                grid-template-columns: 1fr;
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
            <div class="user-dropdown">
                <span>Welcome, <?php echo htmlspecialchars($_SESSION['user_name']); ?></span>
                <div class="user-avatar">
                    <?php echo strtoupper(substr($_SESSION['user_name'], 0, 2)); ?>
                </div>
                <a href="../logout.php" class="btn btn-light btn-sm">
                    <i class="fas fa-sign-out-alt"></i>
                </a>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Welcome Section -->
        <div class="welcome-section">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h1 class="welcome-title">Welcome back, <?php echo htmlspecialchars($_SESSION['user_name']); ?>! 👋</h1>
                    <p class="welcome-text">
                        Track your complaints, view updates, and help us make our city cleaner.
                        Your active participation makes a difference!
                    </p>
                    <a href="new_complaint.php" class="quick-action-btn">
                        <i class="fas fa-plus-circle"></i>
                        Register New Complaint
                    </a>
                </div>
                <div class="col-md-4 text-center">
                    <img src="../assets/images/waste-management.svg" alt="Waste Management" style="max-width: 250px;">
                </div>
            </div>
        </div>

        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-info">
                    <h3><?php echo $stats['total_complaints'] ?? 0; ?></h3>
                    <p>Total Complaints</p>
                </div>
                <div class="stat-icon" style="background: #e8f4fd; color: #2196f3;">
                    <i class="fas fa-clipboard-list"></i>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-info">
                    <h3><?php echo $stats['pending'] ?? 0; ?></h3>
                    <p>Pending</p>
                </div>
                <div class="stat-icon" style="background: #fff3e0; color: #ff9800;">
                    <i class="fas fa-clock"></i>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-info">
                    <h3><?php echo $stats['in_progress'] ?? 0; ?></h3>
                    <p>In Progress</p>
                </div>
                <div class="stat-icon" style="background: #e3f2fd; color: #1976d2;">
                    <i class="fas fa-spinner"></i>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-info">
                    <h3><?php echo $stats['resolved'] ?? 0; ?></h3>
                    <p>Resolved</p>
                </div>
                <div class="stat-icon" style="background: #e8f5e9; color: #4caf50;">
                    <i class="fas fa-check-circle"></i>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-info">
                    <h3><?php echo $stats['today'] ?? 0; ?></h3>
                    <p>Today</p>
                </div>
                <div class="stat-icon" style="background: #f3e5f5; color: #9c27b0;">
                    <i class="fas fa-calendar-day"></i>
                </div>
            </div>
        </div>

        <div class="row">
            <!-- Recent Complaints -->
            <div class="col-lg-8">
                <div class="section-title">
                    <h2><i class="fas fa-history me-2"></i>Recent Complaints</h2>
                    <a href="my_complaints.php">View All <i class="fas fa-arrow-right ms-1"></i></a>
                </div>

                <?php if(empty($recent_complaints)): ?>
                    <div class="text-center py-5 bg-white rounded-3">
                        <i class="fas fa-clipboard-list fa-4x text-muted mb-3"></i>
                        <h4 class="text-muted">No complaints yet</h4>
                        <p class="text-muted mb-3">You haven't registered any complaints.</p>
                        <a href="new_complaint.php" class="btn btn-primary">
                            <i class="fas fa-plus-circle me-2"></i>Register Your First Complaint
                        </a>
                    </div>
                <?php else: ?>
                    <div class="complaint-grid">
                        <?php foreach($recent_complaints as $complaint): ?>
                            <div class="complaint-card status-<?php echo $complaint['status']; ?>">
                                <div class="complaint-header">
                                    <span class="complaint-number">#<?php echo $complaint['complaint_number']; ?></span>
                                    <span class="complaint-date">
                                        <i class="far fa-calendar me-1"></i>
                                        <?php echo date('d M Y', strtotime($complaint['created_at'])); ?>
                                    </span>
                                </div>
                                
                                <h3 class="complaint-title"><?php echo htmlspecialchars($complaint['title']); ?></h3>
                                
                                <span class="complaint-status status-<?php echo $complaint['status']; ?>">
                                    <?php echo ucfirst($complaint['status']); ?>
                                </span>
                                
                                <div class="complaint-meta">
                                    <span><i class="fas fa-tag"></i> <?php echo ucfirst($complaint['category']); ?></span>
                                    <span><i class="fas fa-map-marker-alt"></i> <?php echo substr($complaint['location_address'], 0, 20); ?>...</span>
                                </div>
                                
                                <div class="complaint-actions">
                                    <a href="view_complaint.php?id=<?php echo $complaint['id']; ?>" class="btn-view">
                                        <i class="fas fa-eye me-1"></i>View Details
                                    </a>
                                    <a href="track_complaint.php?id=<?php echo $complaint['id']; ?>" class="btn-track">
                                        <i class="fas fa-map-marker-alt me-1"></i>Track
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Right Sidebar -->
            <div class="col-lg-4">
                <!-- Notifications -->
                <div class="section-title">
                    <h2><i class="fas fa-bell me-2"></i>Notifications</h2>
                </div>

                <div class="notification-list mb-4">
                    <?php if(empty($notifications)): ?>
                        <div class="text-center py-4">
                            <i class="fas fa-bell-slash fa-3x text-muted mb-3"></i>
                            <p class="text-muted">No notifications</p>
                        </div>
                    <?php else: ?>
                        <?php foreach($notifications as $notification): ?>
                            <div class="notification-item">
                                <div class="notification-icon">
                                    <i class="fas fa-<?php echo $notification['type'] == 'complaint_update' ? 'clipboard' : 'info'; ?>"></i>
                                </div>
                                <div class="notification-content">
                                    <div class="notification-title"><?php echo $notification['title']; ?></div>
                                    <div class="notification-message"><?php echo $notification['message']; ?></div>
                                    <div class="notification-time">
                                        <?php echo date('d M Y H:i', strtotime($notification['created_at'])); ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- Collection Schedule -->
                <div class="section-title">
                    <h2><i class="fas fa-calendar-alt me-2"></i>Collection Schedule</h2>
                </div>

                <div class="schedule-card">
                    <?php if(empty($schedule)): ?>
                        <div class="no-schedule">
                            <i class="fas fa-calendar-times fa-3x mb-3"></i>
                            <p>No schedule found for your area</p>
                        </div>
                    <?php else: ?>
                        <?php foreach($schedule as $item): ?>
                            <div class="schedule-item">
                                <div class="schedule-day"><?php echo $item['day_of_week']; ?></div>
                                <div class="schedule-time">
                                    <i class="far fa-clock me-1"></i>
                                    <?php echo date('h:i A', strtotime($item['collection_time'])); ?>
                                </div>
                                <div class="schedule-area">
                                    <small><?php echo $item['area']; ?></small>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- Quick Tips -->
                <div class="card mt-4">
                    <div class="card-body">
                        <h5 class="card-title"><i class="fas fa-lightbulb text-warning me-2"></i>Quick Tips</h5>
                        <ul class="list-unstyled">
                            <li class="mb-2"><i class="fas fa-check-circle text-success me-2"></i>Segregate waste at source</li>
                            <li class="mb-2"><i class="fas fa-check-circle text-success me-2"></i>Keep your complaint number for tracking</li>
                            <li class="mb-2"><i class="fas fa-check-circle text-success me-2"></i>Upload clear photos of the issue</li>
                            <li class="mb-2"><i class="fas fa-check-circle text-success me-2"></i>Provide accurate location details</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>