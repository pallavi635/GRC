<?php
require_once 'config.php';
requireRole('user');

$id = $_GET['id'] ?? 0;

// Get complaint details
$stmt = $pdo->prepare("
    SELECT c.*, 
           u.full_name, u.email, u.phone 
    FROM complaints c 
    JOIN users u ON c.user_id = u.id 
    WHERE c.id = ? AND c.user_id = ?
");
$stmt->execute([$id, $_SESSION['user_id']]);
$complaint = $stmt->fetch();

if (!$complaint) {
    redirect('my_complaints.php', 'Complaint not found', 'error');
}

// Get assignment details
$stmt = $pdo->prepare("
    SELECT ca.*, w.full_name as worker_name, w.phone as worker_phone
    FROM complaint_assignments ca
    JOIN workers w ON ca.worker_id = w.id
    WHERE ca.complaint_id = ?
");
$stmt->execute([$id]);
$assignment = $stmt->fetch();

// Get all updates
$stmt = $pdo->prepare("
    SELECT cu.*, u.full_name, u.role
    FROM complaint_updates cu
    JOIN users u ON cu.user_id = u.id
    WHERE cu.complaint_id = ?
    ORDER BY cu.created_at ASC
");
$stmt->execute([$id]);
$updates = $stmt->fetchAll();

// Get feedback if exists
$stmt = $pdo->prepare("SELECT * FROM feedback WHERE complaint_id = ?");
$stmt->execute([$id]);
$feedback = $stmt->fetch();

// Handle feedback submission if complaint is resolved
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_feedback'])) {
    $rating = $_POST['rating'];
    $comment = $_POST['comment'] ?? '';
    
    $stmt = $pdo->prepare("
        INSERT INTO feedback (complaint_id, user_id, rating, comment) 
        VALUES (?, ?, ?, ?)
    ");
    
    if ($stmt->execute([$id, $_SESSION['user_id'], $rating, $comment])) {
        redirect("view_complaint.php?id=$id", 'Thank you for your feedback!', 'success');
    }
}

// Calculate estimated resolution time based on priority
$estimated_hours = [
    'urgent' => 24,
    'high' => 48,
    'medium' => 72,
    'low' => 96
];
$estimated = $estimated_hours[$complaint['priority']] ?? 72;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Complaint #<?php echo $complaint['complaint_number']; ?></title>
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

        /* Complaint Header */
        .complaint-header {
            background: white;
            border-radius: 20px;
            padding: 30px;
            margin-bottom: 30px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }

        .complaint-number {
            font-size: 28px;
            font-weight: 700;
            color: #333;
        }

        .complaint-number small {
            font-size: 14px;
            color: #999;
            font-weight: normal;
            margin-left: 15px;
        }

        .status-badge-large {
            display: inline-block;
            padding: 10px 25px;
            border-radius: 30px;
            font-size: 16px;
            font-weight: 600;
        }

        .status-pending { background: #fff3cd; color: #856404; }
        .status-assigned { background: #cce5ff; color: #004085; }
        .status-in_progress { background: #d1ecf1; color: #0c5460; }
        .status-resolved { background: #d4edda; color: #155724; }

        /* Info Cards */
        .info-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }

        .info-title {
            font-size: 18px;
            font-weight: 600;
            color: #333;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid #f0f0f0;
        }

        .info-title i {
            color: #667eea;
            margin-right: 10px;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
        }

        .info-item {
            padding: 15px;
            background: #f8f9fa;
            border-radius: 10px;
        }

        .info-label {
            color: #666;
            font-size: 13px;
            margin-bottom: 5px;
        }

        .info-value {
            color: #333;
            font-size: 16px;
            font-weight: 500;
        }

        /* Timeline */
        .timeline {
            position: relative;
            padding-left: 40px;
        }

        .timeline-item {
            position: relative;
            padding-bottom: 35px;
        }

        .timeline-item:last-child {
            padding-bottom: 0;
        }

        .timeline-item:before {
            content: '';
            position: absolute;
            left: -30px;
            top: 0;
            width: 2px;
            height: 100%;
            background: #e0e0e0;
        }

        .timeline-item:last-child:before {
            display: none;
        }

        .timeline-dot {
            position: absolute;
            left: -36px;
            top: 0;
            width: 14px;
            height: 14px;
            border-radius: 50%;
            background: #667eea;
            border: 3px solid white;
            box-shadow: 0 0 0 2px #667eea;
        }

        .timeline-dot.completed {
            background: #28a745;
            box-shadow: 0 0 0 2px #28a745;
        }

        .timeline-dot.pending {
            background: #ffc107;
            box-shadow: 0 0 0 2px #ffc107;
        }

        .timeline-content {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 20px;
        }

        .timeline-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }

        .timeline-status {
            font-weight: 600;
            color: #333;
        }

        .timeline-time {
            color: #999;
            font-size: 13px;
        }

        .timeline-comment {
            color: #666;
            margin-bottom: 10px;
            line-height: 1.6;
        }

        .timeline-user {
            color: #999;
            font-size: 12px;
        }

        .timeline-user i {
            margin-right: 5px;
        }

        /* Progress Bar */
        .progress-container {
            margin: 20px 0;
        }

        .progress-steps {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
        }

        .step {
            flex: 1;
            text-align: center;
            position: relative;
        }

        .step:before {
            content: '';
            position: absolute;
            top: 15px;
            left: -50%;
            width: 100%;
            height: 2px;
            background: #e0e0e0;
            z-index: 1;
        }

        .step:first-child:before {
            display: none;
        }

        .step.active .step-icon {
            background: #667eea;
            color: white;
            border-color: #667eea;
        }

        .step.completed .step-icon {
            background: #28a745;
            color: white;
            border-color: #28a745;
        }

        .step-icon {
            width: 35px;
            height: 35px;
            background: white;
            border: 2px solid #e0e0e0;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 10px;
            position: relative;
            z-index: 2;
            font-weight: 600;
        }

        .step-label {
            font-size: 12px;
            color: #666;
        }

        /* Image Gallery */
        .image-gallery {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
            margin-top: 15px;
        }

        .gallery-item {
            position: relative;
            cursor: pointer;
        }

        .gallery-item img {
            width: 100%;
            height: 150px;
            object-fit: cover;
            border-radius: 10px;
            transition: transform 0.3s;
        }

        .gallery-item:hover img {
            transform: scale(1.05);
        }

        /* Feedback Form */
        .rating-stars {
            font-size: 30px;
            color: #ddd;
            cursor: pointer;
            display: inline-block;
        }

        .rating-stars i {
            margin: 0 5px;
            transition: color 0.3s;
        }

        .rating-stars i:hover,
        .rating-stars i.active {
            color: #ffc107;
        }

        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 15px;
            margin-bottom: 30px;
        }

        .btn-action {
            padding: 12px 25px;
            border-radius: 10px;
            font-weight: 500;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            transition: all 0.3s;
        }

        .btn-primary {
            background: #667eea;
            color: white;
        }

        .btn-primary:hover {
            background: #5a67d8;
            color: white;
            transform: translateY(-2px);
        }

        .btn-outline {
            background: white;
            color: #667eea;
            border: 2px solid #667eea;
        }

        .btn-outline:hover {
            background: #667eea;
            color: white;
        }

        .btn-success {
            background: #28a745;
            color: white;
        }

        .btn-success:hover {
            background: #218838;
            color: white;
        }

        @media (max-width: 768px) {
            .main-content {
                padding: 15px;
            }
            
            .complaint-number {
                font-size: 20px;
            }
            
            .action-buttons {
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
                <a href="my_complaints.php" class="btn btn-light btn-sm">
                    <i class="fas fa-arrow-left me-1"></i>Back to Complaints
                </a>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Complaint Header -->
        <div class="complaint-header">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h1 class="complaint-number">
                        Complaint #<?php echo $complaint['complaint_number']; ?>
                        <small>Filed on <?php echo date('d M Y, h:i A', strtotime($complaint['created_at'])); ?></small>
                    </h1>
                </div>
                <div class="col-md-4 text-end">
                    <span class="status-badge-large status-<?php echo $complaint['status']; ?>">
                        <i class="fas fa-circle me-2" style="font-size: 10px;"></i>
                        <?php echo ucfirst($complaint['status']); ?>
                    </span>
                </div>
            </div>
        </div>

        <!-- Success Message -->
        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-2"></i>
                <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Action Buttons -->
        <div class="action-buttons">
            <a href="my_complaints.php" class="btn-action btn-outline">
                <i class="fas fa-arrow-left"></i>Back to List
            </a>
            <?php if($complaint['status'] != 'resolved'): ?>
                <a href="track_complaint.php?id=<?php echo $complaint['id']; ?>" class="btn-action btn-primary">
                    <i class="fas fa-map-marker-alt"></i>Track Complaint
                </a>
            <?php endif; ?>
            <?php if($complaint['status'] == 'resolved' && !$feedback): ?>
                <button class="btn-action btn-success" onclick="showFeedbackForm()">
                    <i class="fas fa-star"></i>Give Feedback
                </button>
            <?php endif; ?>
        </div>

        <div class="row">
            <!-- Left Column - Complaint Details -->
            <div class="col-lg-8">
                <!-- Complaint Details -->
                <div class="info-card">
                    <h3 class="info-title">
                        <i class="fas fa-info-circle"></i>Complaint Details
                    </h3>
                    
                    <div class="info-grid">
                        <div class="info-item">
                            <div class="info-label">Title</div>
                            <div class="info-value"><?php echo htmlspecialchars($complaint['title']); ?></div>
                        </div>
                        
                        <div class="info-item">
                            <div class="info-label">Category</div>
                            <div class="info-value"><?php echo ucfirst(str_replace('_', ' ', $complaint['category'])); ?></div>
                        </div>
                        
                        <div class="info-item">
                            <div class="info-label">Priority</div>
                            <div class="info-value">
                                <span class="badge bg-<?php 
                                    echo $complaint['priority'] == 'urgent' ? 'danger' : 
                                        ($complaint['priority'] == 'high' ? 'warning' : 
                                        ($complaint['priority'] == 'medium' ? 'info' : 'secondary')); 
                                ?>">
                                    <?php echo ucfirst($complaint['priority']); ?>
                                </span>
                            </div>
                        </div>
                        
                        <div class="info-item">
                            <div class="info-label">Current Status</div>
                            <div class="info-value">
                                <span class="badge bg-<?php 
                                    echo $complaint['status'] == 'resolved' ? 'success' : 
                                        ($complaint['status'] == 'in_progress' ? 'primary' : 
                                        ($complaint['status'] == 'assigned' ? 'info' : 'warning')); 
                                ?>">
                                    <?php echo ucfirst($complaint['status']); ?>
                                </span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mt-4">
                        <div class="info-label mb-2">Description</div>
                        <div class="info-value p-3 bg-light rounded">
                            <?php echo nl2br(htmlspecialchars($complaint['description'])); ?>
                        </div>
                    </div>
                    
                    <div class="mt-4">
                        <div class="info-label mb-2">Location</div>
                        <div class="info-value">
                            <i class="fas fa-map-marker-alt text-danger me-2"></i>
                            <?php echo htmlspecialchars($complaint['location_address']); ?>
                        </div>
                        <?php if($complaint['landmark']): ?>
                            <div class="text-muted mt-2">
                                <i class="fas fa-flag me-2"></i>
                                Landmark: <?php echo htmlspecialchars($complaint['landmark']); ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Timeline -->
                <div class="info-card">
                    <h3 class="info-title">
                        <i class="fas fa-history"></i>Complaint Timeline
                    </h3>
                    
                    <?php if(empty($updates)): ?>
                        <p class="text-muted text-center py-4">No updates yet</p>
                    <?php else: ?>
                        <div class="timeline">
                            <?php foreach($updates as $update): ?>
                                <div class="timeline-item">
                                    <div class="timeline-dot <?php echo $update['status']; ?>"></div>
                                    <div class="timeline-content">
                                        <div class="timeline-header">
                                            <span class="timeline-status">
                                                <?php echo ucfirst($update['status']); ?>
                                                <?php if($update['role'] == 'admin'): ?>
                                                    <span class="badge bg-danger ms-2">Admin</span>
                                                <?php elseif($update['role'] == 'worker'): ?>
                                                    <span class="badge bg-primary ms-2">Worker</span>
                                                <?php endif; ?>
                                            </span>
                                            <span class="timeline-time">
                                                <i class="far fa-clock me-1"></i>
                                                <?php echo date('d M Y h:i A', strtotime($update['created_at'])); ?>
                                            </span>
                                        </div>
                                        <?php if($update['comment']): ?>
                                            <div class="timeline-comment">
                                                <?php echo nl2br(htmlspecialchars($update['comment'])); ?>
                                            </div>
                                        <?php endif; ?>
                                        <div class="timeline-user">
                                            <i class="fas fa-user-circle"></i>
                                            <?php echo $update['full_name']; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Images -->
                <?php if($complaint['image_path']): ?>
                    <div class="info-card">
                        <h3 class="info-title">
                            <i class="fas fa-images"></i>Attached Images
                        </h3>
                        <div class="image-gallery">
                            <div class="gallery-item" onclick="showImage('../<?php echo $complaint['image_path']; ?>')">
                                <img src="../<?php echo $complaint['image_path']; ?>" alt="Complaint Image">
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Right Column - Status & Assignment -->
            <div class="col-lg-4">
                <!-- Progress Tracker -->
                <div class="info-card">
                    <h3 class="info-title">
                        <i class="fas fa-chart-line"></i>Progress Tracker
                    </h3>
                    
                    <div class="progress-container">
                        <?php
                        $status_order = ['pending', 'assigned', 'in_progress', 'resolved'];
                        $current_index = array_search($complaint['status'], $status_order);
                        ?>
                        
                        <?php foreach($status_order as $index => $status): ?>
                            <div class="step <?php 
                                echo $index <= $current_index ? 'completed' : '';
                                echo $index == $current_index ? ' active' : '';
                            ?>">
                                <div class="step-icon">
                                    <?php echo $index + 1; ?>
                                </div>
                                <div class="step-label"><?php echo ucfirst($status); ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <?php if($complaint['status'] != 'resolved'): ?>
                        <div class="alert alert-info mt-3">
                            <i class="fas fa-clock me-2"></i>
                            Estimated resolution time: <strong><?php echo $estimated; ?> hours</strong>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Assignment Details -->
                <?php if($assignment): ?>
                    <div class="info-card">
                        <h3 class="info-title">
                            <i class="fas fa-hard-hat"></i>Assigned Worker
                        </h3>
                        
                        <div class="text-center mb-3">
                            <div class="worker-avatar mx-auto mb-3">
                                <?php echo strtoupper(substr($assignment['worker_name'], 0, 2)); ?>
                            </div>
                            <h5><?php echo $assignment['worker_name']; ?></h5>
                        </div>
                        
                        <div class="info-item mb-3">
                            <div class="info-label">Contact Number</div>
                            <div class="info-value">
                                <a href="tel:<?php echo $assignment['worker_phone']; ?>" class="text-decoration-none">
                                    <i class="fas fa-phone me-2"></i><?php echo $assignment['worker_phone']; ?>
                                </a>
                            </div>
                        </div>
                        
                        <div class="info-item mb-3">
                            <div class="info-label">Assigned On</div>
                            <div class="info-value">
                                <?php echo date('d M Y', strtotime($assignment['assigned_date'])); ?>
                            </div>
                        </div>
                        
                        <?php if($assignment['expected_completion']): ?>
                            <div class="info-item">
                                <div class="info-label">Expected Completion</div>
                                <div class="info-value">
                                    <?php echo date('d M Y', strtotime($assignment['expected_completion'])); ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <!-- Quick Actions -->
                <div class="info-card">
                    <h3 class="info-title">
                        <i class="fas fa-bolt"></i>Quick Actions
                    </h3>
                    
                    <div class="d-grid gap-2">
                        <a href="tel:<?php echo $complaint['phone']; ?>" class="btn btn-outline-primary">
                            <i class="fas fa-phone me-2"></i>Call Support
                        </a>
                        <a href="https://wa.me/<?php echo $complaint['phone']; ?>?text=Regarding%20complaint%20#<?php echo $complaint['complaint_number']; ?>" 
                           class="btn btn-outline-success" target="_blank">
                            <i class="fab fa-whatsapp me-2"></i>WhatsApp
                        </a>
                        <a href="https://maps.google.com/?q=<?php echo urlencode($complaint['location_address']); ?>" 
                           class="btn btn-outline-info" target="_blank">
                            <i class="fas fa-map-marked-alt me-2"></i>View on Map
                        </a>
                        <?php if($complaint['status'] == 'resolved' && !$feedback): ?>
                            <button class="btn btn-success" onclick="showFeedbackForm()">
                                <i class="fas fa-star me-2"></i>Rate Service
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Feedback Modal -->
    <div class="modal fade" id="feedbackModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Rate Your Experience</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <div class="text-center mb-4">
                            <p class="mb-3">How would you rate the service?</p>
                            <div class="rating-stars" id="ratingStars">
                                <i class="far fa-star" data-rating="1"></i>
                                <i class="far fa-star" data-rating="2"></i>
                                <i class="far fa-star" data-rating="3"></i>
                                <i class="far fa-star" data-rating="4"></i>
                                <i class="far fa-star" data-rating="5"></i>
                            </div>
                            <input type="hidden" name="rating" id="rating" required>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Additional Comments (Optional)</label>
                            <textarea class="form-control" name="comment" rows="3" 
                                      placeholder="Tell us about your experience..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="submit_feedback" class="btn btn-primary">Submit Feedback</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Image Modal -->
    <div class="modal fade" id="imageModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Image Preview</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center">
                    <img src="" id="modalImage" class="img-fluid" alt="Preview">
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Show feedback form
        function showFeedbackForm() {
            new bootstrap.Modal(document.getElementById('feedbackModal')).show();
        }

        // Show image
        function showImage(src) {
            document.getElementById('modalImage').src = src;
            new bootstrap.Modal(document.getElementById('imageModal')).show();
        }

        // Rating stars
        const stars = document.querySelectorAll('.rating-stars i');
        const ratingInput = document.getElementById('rating');

        stars.forEach(star => {
            star.addEventListener('mouseenter', function() {
                const rating = this.dataset.rating;
                highlightStars(rating);
            });

            star.addEventListener('mouseleave', function() {
                const currentRating = ratingInput.value;
                if (currentRating) {
                    highlightStars(currentRating);
                } else {
                    resetStars();
                }
            });

            star.addEventListener('click', function() {
                const rating = this.dataset.rating;
                ratingInput.value = rating;
                highlightStars(rating);
            });
        });

        function highlightStars(rating) {
            stars.forEach(star => {
                star.classList.remove('fas', 'active');
                star.classList.add('far');
                
                if (star.dataset.rating <= rating) {
                    star.classList.remove('far');
                    star.classList.add('fas', 'active');
                }
            });
        }

        function resetStars() {
            stars.forEach(star => {
                star.classList.remove('fas', 'active');
                star.classList.add('far');
            });
        }

        // Auto refresh every 2 minutes for status updates
        setTimeout(function() {
            location.reload();
        }, 120000);
    </script>

    <style>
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
        }
        
        .progress-container {
            display: flex;
            justify-content: space-between;
            margin: 20px 0;
            position: relative;
        }
        
        .progress-container:before {
            content: '';
            position: absolute;
            top: 17px;
            left: 0;
            width: 100%;
            height: 2px;
            background: #e0e0e0;
            z-index: 1;
        }
        
        .step {
            flex: 1;
            text-align: center;
            position: relative;
            z-index: 2;
            background: white;
        }
        
        .step:not(:first-child) {
            margin-left: -1px;
        }
    </style>
</body>
</html>