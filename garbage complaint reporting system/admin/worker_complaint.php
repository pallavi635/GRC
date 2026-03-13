<?php
require_once '../config.php';
requireRole('worker');

$complaint_id = $_GET['id'] ?? 0;

// Get worker details
$stmt = $pdo->prepare("SELECT id FROM workers WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$worker = $stmt->fetch();

// Get assignment details
$stmt = $pdo->prepare("
    SELECT ca.*, c.*, u.full_name, u.phone, u.address
    FROM complaint_assignments ca
    JOIN complaints c ON ca.complaint_id = c.id
    JOIN users u ON c.user_id = u.id
    WHERE ca.complaint_id = ? AND ca.worker_id = ?
");
$stmt->execute([$complaint_id, $worker['id']]);
$assignment = $stmt->fetch();

if (!$assignment) {
    redirect('dashboard.php', 'Complaint not found or not assigned to you', 'error');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $status = $_POST['status'];
    $comment = $_POST['comment'];
    $image_path = null;

    // Handle image upload
    if (isset($_FILES['work_image']) && $_FILES['work_image']['error'] === UPLOAD_ERR_OK) {
        $allowed_types = ['image/jpeg', 'image/png', 'image/jpg'];
        if (in_array($_FILES['work_image']['type'], $allowed_types)) {
            $upload_dir = '../uploads/work_updates/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            $file_name = 'work_' . $complaint_id . '_' . time() . '.jpg';
            if (move_uploaded_file($_FILES['work_image']['tmp_name'], $upload_dir . $file_name)) {
                $image_path = 'uploads/work_updates/' . $file_name;
            }
        }
    }

    // Update assignment status
    $completed_date = ($status == 'completed') ? date('Y-m-d H:i:s') : null;
    
    $stmt = $pdo->prepare("
        UPDATE complaint_assignments 
        SET status = ?, completed_date = ? 
        WHERE complaint_id = ? AND worker_id = ?
    ");
    $stmt->execute([$status, $completed_date, $complaint_id, $worker['id']]);

    // Update complaint status
    $complaint_status = $status == 'completed' ? 'resolved' : 
                       ($status == 'started' ? 'in_progress' : $status);
    
    $stmt = $pdo->prepare("UPDATE complaints SET status = ? WHERE id = ?");
    $stmt->execute([$complaint_status, $complaint_id]);

    // Add update
    $stmt = $pdo->prepare("
        INSERT INTO complaint_updates (complaint_id, user_id, status, comment, image_path) 
        VALUES (?, ?, ?, ?, ?)
    ");
    $stmt->execute([$complaint_id, $_SESSION['user_id'], $status, $comment, $image_path]);

    // Send notification to user
    $message = "Your complaint #{$assignment['complaint_number']} has been updated to: " . ucfirst($status);
    $stmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message, type) VALUES (?, ?, ?, ?)");
    $stmt->execute([$assignment['user_id'], 'Complaint Update', $message, 'complaint_update']);

    redirect('dashboard.php', 'Complaint updated successfully', 'success');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Update Complaint</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body {
            background: #f4f6f9;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .main-content {
            padding: 30px;
        }
        .update-card {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }
    </style>
</head>
<body>
    <div class="main-content">
        <div class="container">
            <div class="update-card">
                <h3 class="mb-4"><i class="fas fa-edit me-2"></i>Update Complaint #<?php echo $assignment['complaint_number']; ?></h3>
                
                <div class="row mb-4">
                    <div class="col-md-6">
                        <h5>Complaint Details</h5>
                        <p><strong>Title:</strong> <?php echo $assignment['title']; ?></p>
                        <p><strong>Description:</strong> <?php echo $assignment['description']; ?></p>
                        <p><strong>Location:</strong> <?php echo $assignment['location_address']; ?></p>
                    </div>
                    <div class="col-md-6">
                        <h5>User Information</h5>
                        <p><strong>Name:</strong> <?php echo $assignment['full_name']; ?></p>
                        <p><strong>Phone:</strong> <?php echo $assignment['phone']; ?></p>
                        <p><strong>Address:</strong> <?php echo $assignment['address']; ?></p>
                    </div>
                </div>

                <form method="POST" enctype="multipart/form-data">
                    <div class="mb-3">
                        <label class="form-label">Update Status</label>
                        <select class="form-select" name="status" required>
                            <option value="accepted" <?php echo $assignment['status']=='assigned'?'selected':''; ?>>Accept Complaint</option>
                            <option value="started" <?php echo $assignment['status']=='accepted'?'selected':''; ?>>Started Working</option>
                            <option value="completed" <?php echo $assignment['status']=='started'?'selected':''; ?>>Mark as Completed</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Comment/Notes</label>
                        <textarea class="form-control" name="comment" rows="3" required></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Upload Work Photo (Optional)</label>
                        <input type="file" class="form-control" name="work_image" accept="image/*">
                    </div>

                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save me-2"></i>Update Complaint
                    </button>
                    <a href="dashboard.php" class="btn btn-secondary ms-2">Cancel</a>
                </form>
            </div>
        </div>
    </div>
</body>
</html>