<?php
require_once 'config.php';
require_once 'config/upload_config.php';
requireRole('user');

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
    exit;
}

if (!isset($_FILES['complaint_image'])) {
    echo json_encode(['success' => false, 'error' => 'No file uploaded']);
    exit;
}

$file = $_FILES['complaint_image'];

// Validate upload
$errors = validateUpload($file);
if (!empty($errors)) {
    echo json_encode(['success' => false, 'error' => implode(', ', $errors)]);
    exit;
}

// Generate unique filename
$filename = generateUniqueFilename($file['name'], 'cmp_');
$targetPath = COMPLAINTS_UPLOAD_PATH . $filename;
$thumbnailPath = COMPLAINTS_UPLOAD_PATH . 'thumb_' . $filename;

// Move uploaded file
if (move_uploaded_file($file['tmp_name'], $targetPath)) {
    chmod($targetPath, 0644);
    
    // Create thumbnail
    createThumbnail($targetPath, $thumbnailPath);
    
    // Get image dimensions
    $dimensions = getImageDimensions($targetPath);
    
    echo json_encode([
        'success' => true,
        'filename' => $filename,
        'url' => COMPLAINTS_UPLOAD_URL . $filename,
        'thumbnail_url' => COMPLAINTS_UPLOAD_URL . 'thumb_' . $filename,
        'size' => formatFileSize($file['size']),
        'dimensions' => $dimensions
    ]);
} else {
    echo json_encode(['success' => false, 'error' => 'Failed to upload file']);
}