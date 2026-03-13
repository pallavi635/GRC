<?php
// This file is included in all worker pages
if (!isset($worker)) {
    $stmt = $pdo->prepare("SELECT * FROM workers WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $worker = $stmt->fetch();
}

// Get unread notifications count
$stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
$stmt->execute([$_SESSION['user_id']]);
$unread_count = $stmt->fetchColumn();

// Get active complaints count
$stmt = $pdo->prepare("
    SELECT COUNT(*) 
    FROM complaint_assignments 
    WHERE worker_id = ? AND status IN ('assigned', 'accepted', 'started')
");
$stmt->execute([$worker['id']]);
$active_count = $stmt->fetchColumn();
?>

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
        <a href="dashboard.php" class="menu-item <?php echo basename($_SERVER['PHP_SELF']) == 'dashboard.php' ? 'active' : ''; ?>">
            <i class="fas fa-tachometer-alt"></i>
            <span>Dashboard</span>
        </a>
        <a href="active_complaints.php" class="menu-item <?php echo basename($_SERVER['PHP_SELF']) == 'active_complaints.php' ? 'active' : ''; ?>">
            <i class="fas fa-tasks"></i>
            <span>Active Complaints</span>
            <?php if($active_count > 0): ?>
                <span class="badge"><?php echo $active_count; ?></span>
            <?php endif; ?>
        </a>
        <a href="completed_complaints.php" class="menu-item <?php echo basename($_SERVER['PHP_SELF']) == 'completed_complaints.php' ? 'active' : ''; ?>">
            <i class="fas fa-check-circle"></i>
            <span>Completed</span>
        </a>
        <a href="my_schedule.php" class="menu-item <?php echo basename($_SERVER['PHP_SELF']) == 'my_schedule.php' ? 'active' : ''; ?>">
            <i class="fas fa-calendar-alt"></i>
            <span>My Schedule</span>
        </a>
        <a href="notifications.php" class="menu-item <?php echo basename($_SERVER['PHP_SELF']) == 'notifications.php' ? 'active' : ''; ?>">
            <i class="fas fa-bell"></i>
            <span>Notifications</span>
            <?php if($unread_count > 0): ?>
                <span class="badge"><?php echo $unread_count; ?></span>
            <?php endif; ?>
        </a>
        <a href="profile.php" class="menu-item <?php echo basename($_SERVER['PHP_SELF']) == 'profile.php' ? 'active' : ''; ?>">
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

<style>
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
</style>