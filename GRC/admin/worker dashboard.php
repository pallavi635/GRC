<?php
require_once '../config.php';
requireRole('worker');

// Get worker details
$stmt = $pdo->prepare("SELECT * FROM workers WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$worker = $stmt->fetch();

if (!$worker) {
    redirect('../logout.php', 'Worker profile not found', 'error');
}

// Get today's date
$today = date('Y-m-d');
$current_time = date('H:i:s');

// Get assigned complaints
$stmt = $pdo->prepare("
    SELECT c.*, ca.*, u.full_name as user_name, u.phone as user_phone, u.address as user_address,
           DATEDIFF(ca.expected_completion, CURDATE()) as days_remaining
    FROM complaint_assignments ca
    JOIN complaints c ON ca.complaint_id = c.id
    JOIN users u ON c.user_id = u.id
    WHERE ca.worker_id = ? AND ca.status IN ('assigned', 'accepted', 'started')
    ORDER BY 
        CASE ca.status
            WHEN 'assigned' THEN 1
            WHEN 'accepted' THEN 2
            WHEN 'started' THEN 3
        END,
        ca.expected_completion ASC
");
$stmt->execute([$worker['id']]);
$active_complaints = $stmt->fetchAll();

// Get completed complaints count
$stmt = $pdo->prepare("
    SELECT COUNT(*) as completed_count
    FROM complaint_assignments 
    WHERE worker_id = ? AND status = 'completed'
");
$stmt->execute([$worker['id']]);
$completed_count = $stmt->fetch()['completed_count'];

// Get today's schedule
$stmt = $pdo->prepare("
    SELECT * FROM collection_schedule 
    WHERE worker_id = ? AND day_of_week = ? AND status = 'active'
    ORDER BY collection_time
");
$stmt->execute([$worker['id'], date('l')]);
$today_schedule = $stmt->fetchAll();

// Get weekly schedule
$stmt = $pdo->prepare("
    SELECT * FROM collection_schedule 
    WHERE worker_id = ? AND status = 'active'
    ORDER BY FIELD(day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'),
             collection_time
");
$stmt->execute([$worker['id']]);
$weekly_schedule = $stmt->fetchAll();

// Get recent notifications
$stmt = $pdo->prepare("
    SELECT * FROM notifications 
    WHERE user_id = ? 
    ORDER BY created_at DESC 
    LIMIT 5
");
$stmt->execute([$_SESSION['user_id']]);
$notifications = $stmt->fetchAll();

// Get performance stats
$stmt = $pdo->prepare("
    SELECT 
        COUNT(*) as total_assigned,
        SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
        AVG(CASE WHEN completed_date IS NOT NULL 
            THEN TIMESTAMPDIFF(HOUR, assigned_date, completed_date) 
            ELSE NULL END) as avg_completion_time
    FROM complaint_assignments 
    WHERE worker_id = ?
");
$stmt->execute([$worker['id']]);
$performance = $stmt->fetch();

// Get urgent/overdue complaints
$stmt = $pdo->prepare("
    SELECT COUNT(*) as overdue
    FROM complaint_assignments ca
    WHERE ca.worker_id = ? 
      AND ca.status IN ('assigned', 'accepted', 'started')
      AND ca.expected_completion < CURDATE()
");
$stmt->execute([$worker['id']]);
$overdue = $stmt->fetch()['overdue'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Worker Dashboard - City Waste Management</title>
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
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .sidebar-header p {
            margin: 5px 0 0;
            font-size: 12px;
            color: #94a3b8;
        }

        .worker-info {
            padding: 20px;
            background: rgba(255,255,255,0.05);
            margin: 20px 10px;
            border-radius: 10px;
            text-align: center;
        }

        .worker-avatar {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 32px;
            font-weight: bold;
            margin: 0 auto 15px;
        }

        .worker-name {
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 5px;
        }

        .worker-id {
            color: #94a3b8;
            font-size: 12px;
            margin-bottom: 10px;
        }

        .worker-status {
            display: inline-block;
            padding: 5px 15px;
            background: #10b981;
            color: white;
            border-radius: 20px;
            font-size: 12px;
        }

        .sidebar-menu {
            padding: 20px 0;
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

        .date-time {
            background: #f8fafc;
            padding: 10px 20px;
            border-radius: 10px;
            text-align: right;
        }

        .date {
            font-size: 16px;
            font-weight: 600;
            color: #1e293b;
        }

        .time {
            font-size: 14px;
            color: #64748b;
        }

        /* Stat Cards */
        .stat-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .stat-info h3 {
            margin: 0;
            font-size: 28px;
            font-weight: 700;
            color: #1e293b;
        }

        .stat-info p {
            margin: 5px 0 0;
            color: #64748b;
            font-size: 13px;
        }

        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
        }

        /* Schedule Card */
        .schedule-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }

        .schedule-item {
            display: flex;
            align-items: center;
            padding: 12px;
            border-bottom: 1px solid #e2e8f0;
        }

        .schedule-item:last-child {
            border-bottom: none;
        }

        .schedule-time {
            min-width: 100px;
            font-weight: 600;
            color: #f59e0b;
        }

        .schedule-area {
            flex: 1;
        }

        .schedule-status {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            background: #dcfce7;
            color: #16a34a;
        }

        /* Complaint Cards */
        .complaint-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
        }

        .complaint-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            border-left: 4px solid;
            transition: transform 0.3s;
        }

        .complaint-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }

        .complaint-card.urgent {
            border-left-color: #ef4444;
        }

        .complaint-card.warning {
            border-left-color: #f59e0b;
        }

        .complaint-card.normal {
            border-left-color: #10b981;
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
            color: #1e293b;
        }

        .priority-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 500;
        }

        .priority-urgent { background: #fee2e2; color: #dc2626; }
        .priority-high { background: #ffedd5; color: #c2410c; }
        .priority-medium { background: #fef9c3; color: #854d0e; }
        .priority-low { background: #e0f2fe; color: #0369a1; }

        .complaint-title {
            font-size: 16px;
            font-weight: 600;
            margin-bottom: 10px;
            color: #1e293b;
        }

        .complaint-meta {
            display: flex;
            gap: 15px;
            margin-bottom: 12px;
            font-size: 13px;
            color: #64748b;
        }

        .complaint-meta i {
            width: 16px;
            margin-right: 5px;
        }

        .deadline {
            font-size: 13px;
            padding: 8px 12px;
            background: #f8fafc;
            border-radius: 8px;
            margin-bottom: 15px;
        }

        .deadline.urgent {
            background: #fee2e2;
            color: #dc2626;
        }

        .action-buttons {
            display: flex;
            gap: 10px;
        }

        .btn-action {
            flex: 1;
            padding: 8px;
            border: none;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            text-align: center;
        }

        .btn-primary {
            background: #667eea;
            color: white;
        }

        .btn-primary:hover {
            background: #5a67d8;
            color: white;
        }

        .btn-success {
            background: #10b981;
            color: white;
        }

        .btn-success:hover {
            background: #059669;
            color: white;
        }

        .btn-info {
            background: #3b82f6;
            color: white;
        }

        .btn-info:hover {
            background: #2563eb;
            color: white;
        }

        /* Notification Item */
        .notification-item {
            padding: 12px;
            border-bottom: 1px solid #e2e8f0;
            transition: background 0.3s;
        }

        .notification-item:hover {
            background: #f8fafc;
        }

        .notification-item.unread {
            background: #eff6ff;
        }

        .notification-title {
            font-weight: 600;
            margin-bottom: 4px;
        }

        .notification-time {
            font-size: 11px;
            color: #94a3b8;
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
                <h3><i class="fas fa-hard-hat me-2"></i>Worker Panel</h3>
                <p>City Waste Management</p>
            </div>
            
            <div class="worker-info">
                <div class="worker-avatar">
                    <?php echo strtoupper(substr($worker['full_name'], 0, 2)); ?>
                </div>
                <div class="worker-name"><?php echo $worker['full_name']; ?></div>
                <div class="worker-id">ID: <?php echo $worker['worker_id']; ?></div>
                <span class="worker-status">
                    <i class="fas fa-circle me-1" style="font-size: 8px;"></i>
                    <?php echo ucfirst($worker['status']); ?>
                </span>
            </div>

            <div class="sidebar-menu">
                <a href="dashboard.php" class="menu-item active">
                    <i class="fas fa-tachometer-alt"></i>
                    <span>Dashboard</span>
                </a>
                <a href="active_complaints.php" class="menu-item">
                    <i class="fas fa-tasks"></i>
                    <span>Active Complaints</span>
                    <?php if(count($active_complaints) > 0): ?>
                        <span class="badge"><?php echo count($active_complaints); ?></span>
                    <?php endif; ?>
                </a>
                <a href="completed_complaints.php" class="menu-item">
                    <i class="fas fa-check-circle"></i>
                    <span>Completed</span>
                </a>
                <a href="my_schedule.php" class="menu-item">
                    <i class="fas fa-calendar-alt"></i>
                    <span>My Schedule</span>
                </a>
                <a href="notifications.php" class="menu-item">
                    <i class="fas fa-bell"></i>
                    <span>Notifications</span>
                    <?php 
                    $unread = array_filter($notifications, function($n) { return !$n['is_read']; });
                    if(count($unread) > 0): 
                    ?>
                        <span class="badge"><?php echo count($unread); ?></span>
                    <?php endif; ?>
                </a>
                <a href="profile.php" class="menu-item">
                    <i class="fas fa-user"></i>
                    <span>My Profile</span>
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
                    <h2>Welcome, <?php echo $worker['full_name']; ?>!</h2>
                    <p>Here's your work overview for today</p>
                </div>
                <div class="date-time">
                    <div class="date"><?php echo date('l, F j, Y'); ?></div>
                    <div class="time" id="currentTime"></div>
                </div>
            </div>

            <!-- Statistics -->
            <div class="stat-row">
                <div class="stat-card">
                    <div class="stat-info">
                        <h3><?php echo count($active_complaints); ?></h3>
                        <p>Active Complaints</p>
                    </div>
                    <div class="stat-icon" style="background: #e8f4fd; color: #3b82f6;">
                        <i class="fas fa-tasks"></i>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-info">
                        <h3><?php echo $completed_count; ?></h3>
                        <p>Completed</p>
                    </div>
                    <div class="stat-icon" style="background: #dcfce7; color: #10b981;">
                        <i class="fas fa-check-circle"></i>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-info">
                        <h3><?php echo $overdue; ?></h3>
                        <p>Overdue</p>
                    </div>
                    <div class="stat-icon" style="background: #fee2e2; color: #ef4444;">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-info">
                        <h3><?php echo round($performance['avg_completion_time'] ?? 0); ?>h</h3>
                        <p>Avg Completion</p>
                    </div>
                    <div class="stat-icon" style="background: #fef3c7; color: #f59e0b;">
                        <i class="fas fa-clock"></i>
                    </div>
                </div>
            </div>

            <!-- Today's Schedule -->
            <?php if(!empty($today_schedule)): ?>
            <div class="schedule-card">
                <h5 class="mb-3"><i class="fas fa-calendar-day me-2 text-warning"></i>Today's Collection Schedule</h5>
                <?php foreach($today_schedule as $schedule): ?>
                <div class="schedule-item">
                    <div class="schedule-time">
                        <i class="far fa-clock me-1"></i><?php echo date('h:i A', strtotime($schedule['collection_time'])); ?>
                    </div>
                    <div class="schedule-area">
                        <strong><?php echo $schedule['area']; ?></strong>
                    </div>
                    <div class="schedule-status">
                        <i class="fas fa-check-circle me-1"></i>Scheduled
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <!-- Active Complaints -->
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5><i class="fas fa-tasks me-2 text-primary"></i>Active Complaints</h5>
                <a href="active_complaints.php" class="btn btn-sm btn-outline-primary">View All</a>
            </div>

            <?php if(empty($active_complaints)): ?>
                <div class="alert alert-info">
                    <i class="fas fa-info-circle me-2"></i>No active complaints. Enjoy your day!
                </div>
            <?php else: ?>
                <div class="complaint-grid">
                    <?php foreach(array_slice($active_complaints, 0, 4) as $complaint): 
                        $urgent_class = 'normal';
                        if($complaint['days_remaining'] < 0) $urgent_class = 'urgent';
                        else if($complaint['days_remaining'] <= 2) $urgent_class = 'warning';
                    ?>
                    <div class="complaint-card <?php echo $urgent_class; ?>">
                        <div class="complaint-header">
                            <span class="complaint-number">#<?php echo $complaint['complaint_number']; ?></span>
                            <span class="priority-badge priority-<?php echo $complaint['priority']; ?>">
                                <?php echo ucfirst($complaint['priority']); ?>
                            </span>
                        </div>
                        
                        <div class="complaint-title"><?php echo $complaint['title']; ?></div>
                        
                        <div class="complaint-meta">
                            <span><i class="fas fa-user"></i> <?php echo $complaint['user_name']; ?></span>
                            <span><i class="fas fa-map-marker-alt"></i> <?php echo substr($complaint['location_address'], 0, 30); ?>...</span>
                        </div>
                        
                        <div class="deadline <?php echo $complaint['days_remaining'] < 0 ? 'urgent' : ''; ?>">
                            <i class="far fa-clock me-1"></i>
                            <?php if($complaint['days_remaining'] < 0): ?>
                                Overdue by <?php echo abs($complaint['days_remaining']); ?> days
                            <?php elseif($complaint['days_remaining'] == 0): ?>
                                Due today
                            <?php else: ?>
                                Due in <?php echo $complaint['days_remaining']; ?> days
                            <?php endif; ?>
                        </div>
                        
                        <div class="action-buttons">
                            <a href="update_complaint.php?id=<?php echo $complaint['complaint_id']; ?>" class="btn-action btn-primary">
                                <i class="fas fa-edit me-1"></i>Update
                            </a>
                            <a href="view_complaint.php?id=<?php echo $complaint['complaint_id']; ?>" class="btn-action btn-info">
                                <i class="fas fa-eye"></i>
                            </a>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- Two Column Layout -->
            <div class="row mt-4">
                <!-- Weekly Schedule -->
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header bg-white">
                            <h5 class="mb-0"><i class="fas fa-calendar-week me-2 text-success"></i>Weekly Schedule</h5>
                        </div>
                        <div class="card-body p-0">
                            <div class="list-group list-group-flush">
                                <?php 
                                $daysOrder = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
                                $scheduled = false;
                                foreach($daysOrder as $day): 
                                    $daySchedule = array_filter($weekly_schedule, function($s) use ($day) {
                                        return $s['day_of_week'] == $day;
                                    });
                                    if(!empty($daySchedule)) $scheduled = true;
                                ?>
                                    <div class="list-group-item">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <div>
                                                <strong><?php echo $day; ?></strong>
                                                <?php foreach($daySchedule as $s): ?>
                                                    <div class="text-muted small">
                                                        <i class="far fa-clock me-1"></i><?php echo date('h:i A', strtotime($s['collection_time'])); ?>
                                                        - <?php echo $s['area']; ?>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                            <?php if(!empty($daySchedule)): ?>
                                                <span class="badge bg-success">Active</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                                <?php if(!$scheduled): ?>
                                    <div class="list-group-item text-muted text-center py-4">
                                        No schedule assigned yet
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="card-footer bg-white">
                            <a href="my_schedule.php" class="btn btn-sm btn-outline-success w-100">
                                View Full Schedule
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Notifications -->
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header bg-white d-flex justify-content-between align-items-center">
                            <h5 class="mb-0"><i class="fas fa-bell me-2 text-warning"></i>Recent Notifications</h5>
                            <a href="notifications.php" class="btn btn-sm btn-link">View All</a>
                        </div>
                        <div class="card-body p-0">
                            <?php if(empty($notifications)): ?>
                                <div class="text-muted text-center py-4">
                                    No notifications
                                </div>
                            <?php else: ?>
                                <?php foreach($notifications as $notification): ?>
                                <div class="notification-item <?php echo !$notification['is_read'] ? 'unread' : ''; ?>">
                                    <div class="notification-title"><?php echo $notification['title']; ?></div>
                                    <div class="notification-text small text-muted mb-1">
                                        <?php echo $notification['message']; ?>
                                    </div>
                                    <div class="notification-time">
                                        <?php echo date('d M Y H:i', strtotime($notification['created_at'])); ?>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Update time every second
        function updateTime() {
            const now = new Date();
            const timeString = now.toLocaleTimeString('en-US', { 
                hour: '2-digit', 
                minute: '2-digit', 
                second: '2-digit' 
            });
            document.getElementById('currentTime').textContent = timeString;
        }
        updateTime();
        setInterval(updateTime, 1000);

        // Auto refresh page every 5 minutes
        setTimeout(function() {
            location.reload();
        }, 300000);
    </script>
</body>
</html>