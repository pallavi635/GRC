<?php
require_once '../config.php';
requireRole('user');

$complaint_id = $_GET['complaint_id'] ?? 0;

// Check if complaint exists and is resolved
$stmt = $pdo->prepare("
    SELECT * FROM complaints 
    WHERE id = ? AND user_id = ? AND status = 'resolved'
");
$stmt->execute([$complaint_id, $_SESSION['user_id']]);
$complaint = $stmt->fetch();

if (!$complaint) {
    redirect('my_complaints.php', 'Invalid complaint or not yet resolved', 'error');
}

// Check if feedback already exists
$stmt = $pdo->prepare("SELECT id FROM feedback WHERE complaint_id = ?");
$stmt->execute([$complaint_id]);
if ($stmt->fetch()) {
    redirect('view_complaint.php?id=' . $complaint_id, 'Feedback already submitted', 'info');
}

// Get assignment details for rating
$stmt = $pdo->prepare("
    SELECT ca.*, w.full_name as worker_name
    FROM complaint_assignments ca
    JOIN workers w ON ca.worker_id = w.id
    WHERE ca.complaint_id = ?
");
$stmt->execute([$complaint_id]);
$assignment = $stmt->fetch();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rating = $_POST['rating'] ?? 0;
    $response_time_rating = $_POST['response_time_rating'] ?? 0;
    $quality_rating = $_POST['quality_rating'] ?? 0;
    $comment = trim($_POST['comment'] ?? '');
    $suggestions = trim($_POST['suggestions'] ?? '');

    $errors = [];

    if ($rating < 1 || $rating > 5) $errors[] = "Please provide an overall rating";
    if ($response_time_rating < 1 || $response_time_rating > 5) $errors[] = "Please rate the response time";
    if ($quality_rating < 1 || $quality_rating > 5) $errors[] = "Please rate the service quality";

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            // Insert feedback
            $stmt = $pdo->prepare("
                INSERT INTO feedback (
                    complaint_id, user_id, rating, response_time_rating, 
                    quality_rating, comment, suggestions
                ) VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            
            $stmt->execute([
                $complaint_id, $_SESSION['user_id'], $rating, $response_time_rating,
                $quality_rating, $comment, $suggestions
            ]);

            // Notify admin
            $message = "New feedback received for complaint #{$complaint['complaint_number']}";
            $stmt = $pdo->prepare("
                INSERT INTO notifications (user_id, title, message, type)
                SELECT id, 'New Feedback', ?, 'feedback'
                FROM users WHERE role = 'admin'
            ");
            $stmt->execute([$message]);

            // Log activity
            $stmt = $pdo->prepare("
                INSERT INTO activity_logs (user_id, action, details, ip_address)
                VALUES (?, 'Submitted Feedback', ?, ?)
            ");
            $details = "Submitted feedback for complaint #{$complaint['complaint_number']}";
            $stmt->execute([$_SESSION['user_id'], $details, $_SERVER['REMOTE_ADDR']]);

            $pdo->commit();

            $_SESSION['success'] = "Thank you for your feedback!";
            redirect('view_complaint.php?id=' . $complaint_id);

        } catch(Exception $e) {
            $pdo->rollBack();
            $errors[] = "Failed to submit feedback. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Feedback - City Waste Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .feedback-container {
            max-width: 800px;
            margin: 50px auto;
            padding: 20px;
        }

        .feedback-card {
            background: white;
            border-radius: 20px;
            padding: 40px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.1);
        }

        .feedback-header {
            text-align: center;
            margin-bottom: 30px;
        }

        .feedback-header h1 {
            color: #333;
            font-weight: 700;
            margin-bottom: 10px;
        }

        .feedback-header p {
            color: #666;
        }

        .complaint-info {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 30px;
        }

        .complaint-number {
            font-size: 18px;
            font-weight: 600;
            color: #333;
        }

        .rating-section {
            margin-bottom: 30px;
            padding: 20px;
            border-radius: 12px;
            background: #f8f9fa;
        }

        .rating-title {
            font-size: 18px;
            font-weight: 600;
            color: #333;
            margin-bottom: 15px;
        }

        .rating-stars {
            font-size: 35px;
            color: #ddd;
            cursor: pointer;
            display: inline-block;
        }

        .rating-stars i {
            margin: 0 5px;
            transition: all 0.3s;
        }

        .rating-stars i:hover,
        .rating-stars i.active {
            color: #ffc107;
            transform: scale(1.1);
        }

        .rating-label {
            margin-top: 10px;
            color: #666;
            font-size: 14px;
        }

        .form-control, .form-select {
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            padding: 12px;
            transition: all 0.3s;
        }

        .form-control:focus, .form-select:focus {
            border-color: #667eea;
            box-shadow: none;
        }

        .btn-submit {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 15px 40px;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            font-size: 16px;
            cursor: pointer;
            transition: all 0.3s;
            width: 100%;
        }

        .btn-submit:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(102,126,234,0.4);
        }

        .btn-skip {
            background: white;
            color: #666;
            padding: 15px 40px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            font-weight: 600;
            font-size: 16px;
            cursor: pointer;
            transition: all 0.3s;
            width: 100%;
            text-decoration: none;
            display: inline-block;
            text-align: center;
        }

        .btn-skip:hover {
            background: #f8f9fa;
            border-color: #ccc;
        }

        .alert {
            border-radius: 10px;
            margin-bottom: 20px;
        }

        .emoji-rating {
            font-size: 50px;
            margin-bottom: 10px;
        }

        .rating-description {
            color: #999;
            font-size: 13px;
            margin-top: 5px;
        }
    </style>
</head>
<body>
    <div class="feedback-container">
        <div class="feedback-card">
            <!-- Header -->
            <div class="feedback-header">
                <div class="emoji-rating">😊</div>
                <h1><i class="fas fa-star text-warning me-2"></i>Rate Your Experience</h1>
                <p>Your feedback helps us improve our services</p>
            </div>

            <!-- Complaint Info -->
            <div class="complaint-info">
                <div class="row">
                    <div class="col-md-6">
                        <span class="complaint-number">
                            #<?php echo $complaint['complaint_number']; ?>
                        </span>
                    </div>
                    <div class="col-md-6 text-md-end">
                        <span class="badge bg-success">Resolved</span>
                    </div>
                    <div class="col-12 mt-2">
                        <p class="mb-0"><strong>Issue:</strong> <?php echo htmlspecialchars($complaint['title']); ?></p>
                    </div>
                </div>
            </div>

            <!-- Error Messages -->
            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-circle me-2"></i>
                    <ul class="mb-0">
                        <?php foreach ($errors as $error): ?>
                            <li><?php echo $error; ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <!-- Feedback Form -->
            <form method="POST" id="feedbackForm">
                <!-- Overall Rating -->
                <div class="rating-section">
                    <div class="rating-title">
                        <i class="fas fa-star text-warning me-2"></i>
                        Overall Experience
                    </div>
                    <div class="text-center">
                        <div class="rating-stars" id="overallStars">
                            <i class="far fa-star" data-rating="1"></i>
                            <i class="far fa-star" data-rating="2"></i>
                            <i class="far fa-star" data-rating="3"></i>
                            <i class="far fa-star" data-rating="4"></i>
                            <i class="far fa-star" data-rating="5"></i>
                        </div>
                        <input type="hidden" name="rating" id="overallRating" required>
                        <div class="rating-label" id="overallLabel"></div>
                    </div>
                </div>

                <!-- Response Time Rating -->
                <div class="rating-section">
                    <div class="rating-title">
                        <i class="fas fa-clock me-2 text-info"></i>
                        Response Time
                    </div>
                    <div class="text-center">
                        <div class="rating-stars" id="responseStars">
                            <i class="far fa-star" data-rating="1"></i>
                            <i class="far fa-star" data-rating="2"></i>
                            <i class="far fa-star" data-rating="3"></i>
                            <i class="far fa-star" data-rating="4"></i>
                            <i class="far fa-star" data-rating="5"></i>
                        </div>
                        <input type="hidden" name="response_time_rating" id="responseRating" required>
                        <div class="rating-label" id="responseLabel"></div>
                    </div>
                </div>

                <!-- Quality Rating -->
                <div class="rating-section">
                    <div class="rating-title">
                        <i class="fas fa-broom me-2 text-success"></i>
                        Service Quality
                    </div>
                    <div class="text-center">
                        <div class="rating-stars" id="qualityStars">
                            <i class="far fa-star" data-rating="1"></i>
                            <i class="far fa-star" data-rating="2"></i>
                            <i class="far fa-star" data-rating="3"></i>
                            <i class="far fa-star" data-rating="4"></i>
                            <i class="far fa-star" data-rating="5"></i>
                        </div>
                        <input type="hidden" name="quality_rating" id="qualityRating" required>
                        <div class="rating-label" id="qualityLabel"></div>
                    </div>
                </div>

                <!-- Comments -->
                <div class="mb-4">
                    <label class="form-label fw-bold">
                        <i class="fas fa-comment me-2"></i>Additional Comments
                    </label>
                    <textarea class="form-control" name="comment" rows="3" 
                              placeholder="Tell us more about your experience..."></textarea>
                </div>

                <!-- Suggestions -->
                <div class="mb-4">
                    <label class="form-label fw-bold">
                        <i class="fas fa-lightbulb me-2 text-warning"></i>Suggestions for Improvement
                    </label>
                    <textarea class="form-control" name="suggestions" rows="2" 
                              placeholder="How can we serve you better?"></textarea>
                </div>

                <!-- Worker Information (if assigned) -->
                <?php if($assignment): ?>
                    <div class="alert alert-info">
                        <i class="fas fa-hard-hat me-2"></i>
                        <strong>Worker:</strong> <?php echo $assignment['worker_name']; ?> worked on your complaint.
                    </div>
                <?php endif; ?>

                <!-- Buttons -->
                <div class="row">
                    <div class="col-md-8">
                        <button type="submit" class="btn-submit" id="submitBtn">
                            <i class="fas fa-paper-plane me-2"></i>Submit Feedback
                        </button>
                    </div>
                    <div class="col-md-4">
                        <a href="view_complaint.php?id=<?php echo $complaint_id; ?>" class="btn-skip">
                            Skip for Now
                        </a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Rating labels
        const ratingLabels = [
            'Poor',
            'Fair',
            'Good',
            'Very Good',
            'Excellent'
        ];

        // Initialize rating stars
        function initRating(starsId, inputId, labelId) {
            const stars = document.querySelectorAll(`#${starsId} i`);
            const input = document.getElementById(inputId);
            const label = document.getElementById(labelId);

            stars.forEach(star => {
                star.addEventListener('mouseenter', function() {
                    const rating = this.dataset.rating;
                    highlightStars(starsId, rating);
                    label.textContent = ratingLabels[rating - 1];
                });

                star.addEventListener('mouseleave', function() {
                    const currentRating = input.value;
                    if (currentRating) {
                        highlightStars(starsId, currentRating);
                        label.textContent = ratingLabels[currentRating - 1];
                    } else {
                        resetStars(starsId);
                        label.textContent = '';
                    }
                });

                star.addEventListener('click', function() {
                    const rating = this.dataset.rating;
                    input.value = rating;
                    highlightStars(starsId, rating);
                    label.textContent = ratingLabels[rating - 1];
                });
            });
        }

        function highlightStars(starsId, rating) {
            const stars = document.querySelectorAll(`#${starsId} i`);
            stars.forEach(star => {
                star.classList.remove('fas', 'active');
                star.classList.add('far');
                
                if (star.dataset.rating <= rating) {
                    star.classList.remove('far');
                    star.classList.add('fas', 'active');
                }
            });
        }

        function resetStars(starsId) {
            const stars = document.querySelectorAll(`#${starsId} i`);
            stars.forEach(star => {
                star.classList.remove('fas', 'active');
                star.classList.add('far');
            });
        }

        // Initialize all rating sections
        initRating('overallStars', 'overallRating', 'overallLabel');
        initRating('responseStars', 'responseRating', 'responseLabel');
        initRating('qualityStars', 'qualityRating', 'qualityLabel');

        // Form validation
        document.getElementById('feedbackForm').addEventListener('submit', function(e) {
            const overall = document.getElementById('overallRating').value;
            const response = document.getElementById('responseRating').value;
            const quality = document.getElementById('qualityRating').value;

            if (!overall || !response || !quality) {
                e.preventDefault();
                alert('Please rate all categories before submitting');
                return false;
            }

            document.getElementById('submitBtn').disabled = true;
            document.getElementById('submitBtn').innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Submitting...';
        });

        // Emoji changes based on rating
        const emoji = document.querySelector('.emoji-rating');
        const overallStars = document.getElementById('overallStars');

        overallStars.addEventListener('mouseover', function(e) {
            if (e.target.tagName === 'I') {
                const rating = e.target.dataset.rating;
                updateEmoji(rating);
            }
        });

        overallStars.addEventListener('mouseleave', function() {
            const rating = document.getElementById('overallRating').value;
            if (rating) {
                updateEmoji(rating);
            } else {
                emoji.textContent = '😊';
            }
        });

        function updateEmoji(rating) {
            const emojis = ['😞', '😐', '🙂', '😊', '🤩'];
            emoji.textContent = emojis[rating - 1];
        }
    </script>
</body>
</html>