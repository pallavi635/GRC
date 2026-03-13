<?php
require_once '../config.php';
require_once '../config/upload_config.php';
requireRole('worker');

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
    exit;
}

if (!isset($_FILES['work_image'])) {
    echo json_encode(['success' => false, 'error' => 'No file uploaded']);
    exit;
}

$complaint_id = $_POST['complaint_id'] ?? 0;

if (!$complaint_id) {
    echo json_encode(['success' => false, 'error' => 'Complaint ID is required']);
    exit;
}

// Verify worker assignment
$stmt = $pdo->prepare("
    SELECT ca.* FROM complaint_assignments ca
    JOIN workers w ON ca.worker_id = w.id
    WHERE ca.complaint_id = ? AND w.user_id = ?
");
$stmt->execute([$complaint_id, $_SESSION['user_id']]);
$assignment = $stmt->fetch();

if (!$assignment) {
    echo json_encode(['success' => false, 'error' => 'Not authorized to upload for this complaint']);
    exit;
}

$file = $_FILES['work_image'];

// Validate upload
$errors = validateUpload($file);
if (!empty($errors)) {
    echo json_encode(['success' => false, 'error' => implode(', ', $errors)]);
    exit;
}

// Generate unique filename with complaint reference
$filename = generateUniqueFilename($file['name'], 'work_' . $complaint_id . '_');
$targetPath = WORK_UPDATES_UPLOAD_PATH . $filename;

// Move uploaded file
if (move_uploaded_file($file['tmp_name'], $targetPath)) {
    chmod($targetPath, 0644);
    
    echo json_encode([
        'success' => true,
        'filename' => $filename,
        'url' => WORK_UPDATES_UPLOAD_URL . $filename,
        'size' => formatFileSize($file['size'])
    ]);
} else {
    echo json_encode(['success' => false, 'error' => 'Failed to upload file']);
}