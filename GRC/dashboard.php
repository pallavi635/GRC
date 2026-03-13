<?php
require_once 'db.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: index.html#login");
    exit;
}

// Get user details
$stmt = $pdo->prepare("SELECT full_name, email, created_at FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();

// Get user's complaints (optional)
$stmt = $pdo->prepare("SELECT complaint_id, location, garbage_type, status, created_at FROM complaints WHERE user_id = ? ORDER BY created_at DESC");
$stmt->execute([$_SESSION['user_id']]);
$complaints = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CityWaste · Dashboard</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;600;700&family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        * { margin:0; padding:0; box-sizing:border-box; }
        body { background:#f4f7f2; font-family:'Inter',sans-serif; color:#1e2b2f; }
        .dashboard-header {
            background: #1b3323;
            color: white;
            padding: 2rem 5%;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .dashboard-header h1 { font-family:'Playfair Display',serif; font-size:2.5rem; }
        .dashboard-header a {
            color: #ffd58c;
            text-decoration: none;
            font-weight: 500;
            padding: 0.5rem 1.5rem;
            border: 2px solid #ffd58c;
            border-radius: 40px;
            transition: 0.2s;
        }
        .dashboard-header a:hover { background:#ffd58c; color:#1b3323; }
        .dashboard-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 2rem;
            padding: 3rem 5%;
        }
        .stat-card {
            background: white;
            padding: 2rem;
            border-radius: 24px;
            box-shadow: 0 10px 20px rgba(0,0,0,0.05);
            text-align: center;
        }
        .stat-card h3 { font-size: 2.5rem; color:#1f472b; }
        .complaints-section {
            padding: 2rem 5%;
        }
        .complaint-card {
            background: white;
            border-radius: 20px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            border-left: 6px solid #ca9248;
        }
        .logout-btn {
            background: transparent;
            border: 2px solid #ca9248;
            color: #ca9248;
            padding: 0.5rem 1.5rem;
            border-radius: 40px;
            cursor: pointer;
            font-weight: 600;
        }
        .logout-btn:hover { background:#ca9248; color:white; }
    </style>
</head>
<body>
    <div class="dashboard-header">
        <div>
            <h1>Welcome, <?php echo htmlspecialchars($user['full_name']); ?>!</h1>
            <p><?php echo htmlspecialchars($user['email']); ?></p>
        </div>
        <div>
            <a href="logout.php">Logout</a>
        </div>
    </div>

    <div class="dashboard-stats">
        <div class="stat-card">
            <h3><?php echo count($complaints); ?></h3>
            <p>Total Complaints</p>
        </div>
        <div class="stat-card">
            <h3><?php echo count(array_filter($complaints, fn($c) => $c['status'] === 'Resolved')); ?></h3>
            <p>Resolved</p>
        </div>
        <div class="stat-card">
            <h3><?php echo count(array_filter($complaints, fn($c) => $c['status'] === 'Pending')); ?></h3>
            <p>Pending</p>
        </div>
    </div>

    <div class="complaints-section">
        <h2 style="font-family:'Playfair Display'; margin-bottom:2rem;">Your Recent Complaints</h2>
        <?php if (empty($complaints)): ?>
            <p style="text-align:center; color:#666;">No complaints yet. <a href="index.html#complaint" style="color:#1f472b;">Submit your first complaint</a></p>
        <?php else: ?>
            <?php foreach ($complaints as $complaint): ?>
            <div class="complaint-card">
                <div style="display:flex; justify-content:space-between;">
                    <strong><?php echo htmlspecialchars($complaint['complaint_id']); ?></strong>
                    <span style="color: <?php echo $complaint['status'] === 'Resolved' ? '#2e7d32' : ($complaint['status'] === 'Pending' ? '#b58b5b' : '#ca9248'); ?>">
                        <?php echo $complaint['status']; ?>
                    </span>
                </div>
                <p><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($complaint['location']); ?></p>
                <p><small>Submitted: <?php echo date('M d, Y', strtotime($complaint['created_at'])); ?></small></p>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</body>
</html>