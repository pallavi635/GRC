<?php
require_once '../config.php';
requireRole('worker');

// Get worker details
$stmt = $pdo->prepare("SELECT * FROM workers WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$worker = $stmt->fetch();

if (!$worker) {
    redirect('dashboard.php', 'Worker profile not found', 'error');
}

// Get all schedules for this worker
$stmt = $pdo->prepare("
    SELECT * FROM collection_schedule 
    WHERE worker_id = ? AND status = 'active'
    ORDER BY FIELD(day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'),
             collection_time
");
$stmt->execute([$worker['id']]);
$schedules = $stmt->fetchAll();

// Group schedules by day
$weekly_schedule = [
    'Monday' => [],
    'Tuesday' => [],
    'Wednesday' => [],
    'Thursday' => [],
    'Friday' => [],
    'Saturday' => [],
    'Sunday' => []
];

foreach($schedules as $schedule) {
    $weekly_schedule[$schedule['day_of_week']][] = $schedule;
}

// Get worker's completed complaints by day
$stmt = $pdo->prepare("
    SELECT 
        DATE(completed_date) as date,
        COUNT(*) as count
    FROM complaint_assignments 
    WHERE worker_id = ? AND status = 'completed'
        AND completed_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
    GROUP BY DATE(completed_date)
    ORDER BY date DESC
");
$stmt->execute([$worker['id']]);
$completed_stats = $stmt->fetchAll();

// Get upcoming assignments
$stmt = $pdo->prepare("
    SELECT c.*, ca.*, u.full_name, u.phone, u.address,
           DATEDIFF(ca.expected_completion, CURDATE()) as days_left
    FROM complaint_assignments ca
    JOIN complaints c ON ca.complaint_id = c.id
    JOIN users u ON c.user_id = u.id
    WHERE ca.worker_id = ? AND ca.status IN ('assigned', 'accepted', 'started')
    ORDER BY ca.expected_completion ASC
    LIMIT 10
");
$stmt->execute([$worker['id']]);
$upcoming = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Schedule - City Waste Management</title>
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
        .schedule-header {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        .schedule-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        .day-card {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        .day-header {
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            color: white;
            padding: 15px;
            font-weight: 600;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .day-header.today {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
        }
        .day-body {
            padding: 15px;
        }
        .schedule-item {
            padding: 12px;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .schedule-item:last-child {
            border-bottom: none;
        }
        .schedule-time {
            font-weight: 600;
            color: #1e293b;
            min-width: 80px;
        }
        .schedule-area {
            flex: 1;
            margin: 0 10px;
        }
        .schedule-badge {
            padding: 4px 10px;
            border-radius: 15px;
            font-size: 11px;
            background: #e2e8f0;
            color: #475569;
        }
        .empty-day {
            color: #94a3b8;
            text-align: center;
            padding: 20px;
            font-style: italic;
        }
        .stats-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            margin-bottom: 20px;
        }
        .stat-number {
            font-size: 28px;
            font-weight: 700;
            color: #1e293b;
        }
        .stat-label {
            color: #64748b;
            font-size: 14px;
        }
        .upcoming-item {
            padding: 15px;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            gap: 15px;
        }
        .upcoming-item:last-child {
            border-bottom: none;
        }
        .upcoming-date {
            min-width: 80px;
            text-align: center;
            padding: 8px;
            background: #f1f5f9;
            border-radius: 8px;
        }
        .upcoming-date .day {
            font-size: 20px;
            font-weight: 700;
            color: #1e293b;
            line-height: 1;
        }
        .upcoming-date .month {
            font-size: 11px;
            color: #64748b;
        }
        .upcoming-info {
            flex: 1;
        }
        .upcoming-title {
            font-weight: 600;
            margin-bottom: 3px;
        }
        .upcoming-location {
            font-size: 12px;
            color: #64748b;
        }
        .days-left {
            font-size: 12px;
            padding: 3px 8px;
            border-radius: 12px;
        }
        .days-left.urgent {
            background: #fee2e2;
            color: #dc2626;
        }
        .days-left.warning {
            background: #fef3c7;
            color: #b45309;
        }
        .days-left.normal {
            background: #dcfce7;
            color: #16a34a;
        }
        .print-btn {
            background: white;
            border: 1px solid #e2e8f0;
            color: #1e293b;
            padding: 10px 20px;
            border-radius: 8px;
            transition: all 0.3s;
        }
        .print-btn:hover {
            background: #f8fafc;
            border-color: #cbd5e1;
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    
    <div class="main-content">
        <!-- Header -->
        <div class="schedule-header d-flex justify-content-between align-items-center">
            <div>
                <h2 class="mb-2"><i class="fas fa-calendar-alt me-2 text-warning"></i>My Work Schedule</h2>
                <p class="text-muted mb-0">
                    <i class="far fa-clock me-2"></i>Week of <?php echo date('F j, Y'); ?>
                </p>
            </div>
            <div>
                <button class="print-btn me-2" onclick="window.print()">
                    <i class="fas fa-print me-2"></i>Print Schedule
                </button>
                <a href="dashboard.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left me-2"></i>Back to Dashboard
                </a>
            </div>
        </div>

        <!-- Quick Stats -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stat-number"><?php echo count($schedules); ?></div>
                    <div class="stat-label">Total Routes</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stat-number">
                        <?php 
                        $today_schedules = array_filter($schedules, function($s) {
                            return $s['day_of_week'] == date('l');
                        });
                        echo count($today_schedules);
                        ?>
                    </div>
                    <div class="stat-label">Today's Routes</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stat-number"><?php echo count($upcoming); ?></div>
                    <div class="stat-label">Pending Complaints</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stat-number">
                        <?php 
                        $completed_today = array_filter($completed_stats, function($c) {
                            return $c['date'] == date('Y-m-d');
                        });
                        echo reset($completed_today)['count'] ?? 0;
                        ?>
                    </div>
                    <div class="stat-label">Completed Today</div>
                </div>
            </div>
        </div>

        <!-- Weekly Schedule Grid -->
        <h5 class="mb-3"><i class="fas fa-calendar-week me-2 text-primary"></i>Weekly Schedule</h5>
        <div class="schedule-grid">
            <?php 
            $today = date('l');
            foreach($weekly_schedule as $day => $day_schedules): 
            ?>
                <div class="day-card">
                    <div class="day-header <?php echo $day == $today ? 'today' : ''; ?>">
                        <span><?php echo $day; ?></span>
                        <span class="badge bg-light text-dark">
                            <?php echo count($day_schedules); ?> routes
                        </span>
                    </div>
                    <div class="day-body">
                        <?php if(empty($day_schedules)): ?>
                            <div class="empty-day">
                                <i class="far fa-calendar-times mb-2"></i>
                                <p>No schedule</p>
                            </div>
                        <?php else: ?>
                            <?php foreach($day_schedules as $schedule): ?>
                                <div class="schedule-item">
                                    <div class="schedule-time">
                                        <?php echo date('h:i A', strtotime($schedule['collection_time'])); ?>
                                    </div>
                                    <div class="schedule-area">
                                        <strong><?php echo $schedule['area']; ?></strong>
                                        <?php if($schedule['vehicle_number']): ?>
                                            <br><small class="text-muted">
                                                <i class="fas fa-truck me-1"></i><?php echo $schedule['vehicle_number']; ?>
                                            </small>
                                        <?php endif; ?>
                                    </div>
                                    <span class="schedule-badge">
                                        <i class="fas fa-check-circle me-1"></i>Active
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="row">
            <!-- Upcoming Deadlines -->
            <div class="col-md-6">
                <div class="stats-card">
                    <h5 class="mb-3"><i class="fas fa-clock me-2 text-warning"></i>Upcoming Deadlines</h5>
                    
                    <?php if(empty($upcoming)): ?>
                        <p class="text-muted text-center py-4">No upcoming deadlines</p>
                    <?php else: ?>
                        <?php foreach($upcoming as $complaint): 
                            $days_left = $complaint['days_left'];
                            $urgent_class = $days_left < 0 ? 'urgent' : ($days_left <= 2 ? 'warning' : 'normal');
                        ?>
                            <div class="upcoming-item">
                                <div class="upcoming-date">
                                    <div class="day"><?php echo date('d', strtotime($complaint['expected_completion'])); ?></div>
                                    <div class="month"><?php echo date('M', strtotime($complaint['expected_completion'])); ?></div>
                                </div>
                                <div class="upcoming-info">
                                    <div class="upcoming-title">#<?php echo $complaint['complaint_number']; ?> - <?php echo $complaint['title']; ?></div>
                                    <div class="upcoming-location">
                                        <i class="fas fa-map-marker-alt me-1"></i><?php echo substr($complaint['location_address'], 0, 50); ?>
                                    </div>
                                </div>
                                <div class="days-left <?php echo $urgent_class; ?>">
                                    <?php 
                                    if($days_left < 0) echo 'Overdue';
                                    elseif($days_left == 0) echo 'Today';
                                    else echo $days_left . ' days';
                                    ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Recent Performance -->
            <div class="col-md-6">
                <div class="stats-card">
                    <h5 class="mb-3"><i class="fas fa-chart-line me-2 text-success"></i>Recent Performance</h5>
                    
                    <?php if(empty($completed_stats)): ?>
                        <p class="text-muted text-center py-4">No completed complaints in last 30 days</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Complaints Completed</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach(array_slice($completed_stats, 0, 10) as $stat): ?>
                                    <tr>
                                        <td><?php echo date('d M Y', strtotime($stat['date'])); ?></td>
                                        <td><?php echo $stat['count']; ?></td>
                                        <td>
                                            <?php if($stat['count'] >= 3): ?>
                                                <span class="badge bg-success">Excellent</span>
                                            <?php elseif($stat['count'] >= 2): ?>
                                                <span class="badge bg-info">Good</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">Average</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                    
                    <div class="mt-3">
                        <div class="d-flex justify-content-between align-items-center">
                            <span>Average per day:</span>
                            <strong>
                                <?php 
                                $avg = count($completed_stats) > 0 
                                    ? round(array_sum(array_column($completed_stats, 'count')) / count($completed_stats), 1)
                                    : 0;
                                echo $avg . ' complaints';
                                ?>
                            </strong>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Notes -->
        <div class="alert alert-info mt-4">
            <i class="fas fa-info-circle me-2"></i>
            <strong>Note:</strong> Schedule is subject to change based on weather conditions and emergency complaints. 
            Please check this page daily for updates.
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Highlight today's column
        document.addEventListener('DOMContentLoaded', function() {
            const today = '<?php echo date('l'); ?>';
            const dayCards = document.querySelectorAll('.day-card');
            
            dayCards.forEach(card => {
                const header = card.querySelector('.day-header');
                if (header.textContent.includes(today)) {
                    header.classList.add('today');
                }
            });
        });
    </script>

    <style media="print">
        .sidebar, .print-btn, .btn-secondary {
            display: none !important;
        }
        .main-content {
            margin-left: 0 !important;
            padding: 20px !important;
        }
        .day-card {
            break-inside: avoid;
        }
    </style>
</body>
</html>