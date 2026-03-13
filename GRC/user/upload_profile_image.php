<?php
require_once '../config.php';
require_once '../config/upload_config.php';
requireRole('user');

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
    exit;
}

if (!isset($_FILES['profile_image'])) {
    echo json_encode(['success' => false, 'error' => 'No file uploaded']);
    exit;
}

$file = $_FILES['profile_image'];

// Validate upload
$errors = validateUpload($file);
if (!empty($errors)) {
    echo json_encode(['success' => false, 'error' => implode(', ', $errors)]);
    exit;
}

// Get current user's profile image to delete old one
$stmt = $pdo->prepare("SELECT profile_image FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$oldImage = $stmt->fetchColumn();

// Generate unique filename
$filename = generateUniqueFilename($file['name'], 'profile_' . $_SESSION['user_id'] . '_');
$targetPath = PROFILE_UPLOAD_PATH . $filename;

// Move uploaded file
if (move_uploaded_file($file['tmp_name'], $targetPath)) {
    chmod($targetPath, 0644);
    
    // Delete old profile image if exists
    if ($oldImage && file_exists(PROFILE_UPLOAD_PATH . $oldImage)) {
        unlink(PROFILE_UPLOAD_PATH . $oldImage);
    }
    
    // Update database
    $stmt = $pdo->prepare("UPDATE users SET profile_image = ? WHERE id = ?");
    if ($stmt->execute([$filename, $_SESSION['user_id']])) {
        echo json_encode([
            'success' => true,
            'filename' => $filename,
            'url' => PROFILE_UPLOAD_URL . $filename,
            'size' => formatFileSize($file['size'])
        ]);
    } else {
        // If database update fails, delete the uploaded file
        unlink($targetPath);
        echo json_encode(['success' => false, 'error' => 'Failed to update database']);
    }
} else {
    echo json_encode(['success' => false, 'error' => 'Failed to upload file']);
}