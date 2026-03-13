<?php
require_once 'config.php';
requireRole('user');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $category = $_POST['category'] ?? 'other';
    $priority = $_POST['priority'] ?? 'medium';
    $location = trim($_POST['location'] ?? '');
    $landmark = trim($_POST['landmark'] ?? '');
    
    $errors = [];

    // Validation
    if (empty($title)) $errors[] = "Title is required";
    if (empty($description)) $errors[] = "Description is required";
    if (empty($location)) $errors[] = "Location is required";

    // Generate complaint number
    $complaint_number = 'CMP' . date('Ymd') . rand(1000, 9999);

    // Handle image upload
    $image_path = null;
    if (isset($_FILES['complaint_image']) && $_FILES['complaint_image']['error'] === UPLOAD_ERR_OK) {
        $allowed_types = ['image/jpeg', 'image/png', 'image/jpg', 'image/gif'];
        $file_type = $_FILES['complaint_image']['type'];
        
        if (in_array($file_type, $allowed_types)) {
            $upload_dir = '../uploads/complaints/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            $file_extension = pathinfo($_FILES['complaint_image']['name'], PATHINFO_EXTENSION);
            $file_name = $complaint_number . '.' . $file_extension;
            $target_path = $upload_dir . $file_name;
            
            if (move_uploaded_file($_FILES['complaint_image']['tmp_name'], $target_path)) {
                $image_path = 'uploads/complaints/' . $file_name;
            }
        } else {
            $errors[] = "Invalid file type. Only JPG, PNG and GIF are allowed.";
        }
    }

    if (empty($errors)) {
        $stmt = $pdo->prepare("
            INSERT INTO complaints (user_id, complaint_number, title, description, category, priority, location_address, landmark, image_path) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        
        if ($stmt->execute([$_SESSION['user_id'], $complaint_number, $title, $description, $category, $priority, $location, $landmark, $image_path])) {
            $_SESSION['success'] = "Complaint registered successfully. Your complaint number is: " . $complaint_number;
            header("Location: my_complaints.php");
            exit;
        } else {
            $errors[] = "Failed to register complaint. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>New Complaint - City Waste Management</title>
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
        }
        .navbar-brand {
            color: white !important;
            font-size: 24px;
            font-weight: 600;
        }
        .form-container {
            max-width: 800px;
            margin: 30px auto;
            background: white;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.1);
            padding: 30px;
        }
        .form-header {
            text-align: center;
            margin-bottom: 30px;
        }
        .form-header h2 {
            color: #333;
            font-weight: 600;
        }
        .btn-submit {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            color: white;
            padding: 12px 30px;
            font-weight: 600;
            border-radius: 8px;
            width: 100%;
        }
        .btn-submit:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102,126,234,0.4);
        }
    </style>
</head>
<body>
    <nav class="navbar">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php">
                <i class="fas fa-trash-alt me-2"></i>City Waste Management
            </a>
            <div class="ms-auto">
                <a href="dashboard.php" class="btn btn-light btn-sm me-2">
                    <i class="fas fa-arrow-left me-1"></i>Back to Dashboard
                </a>
                <a href="../logout.php" class="btn btn-light btn-sm">
                    <i class="fas fa-sign-out-alt me-1"></i>Logout
                </a>
            </div>
        </div>
    </nav>

    <div class="container">
        <div class="form-container">
            <div class="form-header">
                <h2><i class="fas fa-plus-circle me-2 text-primary"></i>Register New Complaint</h2>
                <p class="text-muted">Please provide details about the garbage issue</p>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        <?php foreach ($errors as $error): ?>
                            <li><?php echo $error; ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data">
                <div class="mb-3">
                    <label class="form-label">Title *</label>
                    <input type="text" class="form-control" name="title" required placeholder="Brief title of the issue">
                </div>

                <div class="row mb-3">
                    <div class="col-md-6">
                        <label class="form-label">Category *</label>
                        <select class="form-select" name="category" required>
                            <option value="garbage_collection">Garbage Collection</option>
                            <option value="illegal_dumping">Illegal Dumping</option>
                            <option value="street_cleaning">Street Cleaning</option>
                            <option value="recycle_bin">Recycle Bin Issue</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Priority *</label>
                        <select class="form-select" name="priority" required>
                            <option value="low">Low</option>
                            <option value="medium" selected>Medium</option>
                            <option value="high">High</option>
                            <option value="urgent">Urgent</option>
                        </select>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label">Description *</label>
                    <textarea class="form-control" name="description" rows="4" required placeholder="Describe the issue in detail"></textarea>
                </div>

                <div class="mb-3">
                    <label class="form-label">Location *</label>
                    <input type="text" class="form-control" name="location" required placeholder="Full address of the issue">
                </div>

                <div class="mb-3">
                    <label class="form-label">Landmark (Optional)</label>
                    <input type="text" class="form-control" name="landmark" placeholder="Nearby landmark">
                </div>

                <div class="mb-3">
                    <label class="form-label">Upload Image (Optional)</label>
                    <input type="file" class="form-control" name="complaint_image" accept="image/*">
                    <small class="text-muted">Allowed: JPG, PNG, GIF (Max 5MB)</small>
                </div>

                <button type="submit" class="btn-submit">
                    <i class="fas fa-paper-plane me-2"></i>Submit Complaint
                </button>
            </form>
        </div>
    </div>
</body>
</html>