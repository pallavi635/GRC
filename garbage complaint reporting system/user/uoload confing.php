<?php
// Upload configuration file
define('UPLOAD_BASE_PATH', dirname(__DIR__) . '/uploads/');
define('UPLOAD_BASE_URL', '/GRC/user/uploads/');

// Upload directories
define('COMPLAINTS_UPLOAD_PATH', UPLOAD_BASE_PATH . 'complaints/');
define('COMPLAINTS_UPLOAD_URL', UPLOAD_BASE_URL . 'complaints/');

define('WORK_UPDATES_UPLOAD_PATH', UPLOAD_BASE_PATH . 'work_updates/');
define('WORK_UPDATES_UPLOAD_URL', UPLOAD_BASE_URL . 'work_updates/');

define('PROFILE_UPLOAD_PATH', UPLOAD_BASE_PATH . 'profiles/');
define('PROFILE_UPLOAD_URL', UPLOAD_BASE_URL . 'profiles/');

// Upload settings
define('MAX_FILE_SIZE', 5 * 1024 * 1024); // 5MB
define('ALLOWED_IMAGE_TYPES', ['image/jpeg', 'image/png', 'image/jpg', 'image/gif']);
define('ALLOWED_EXTENSIONS', ['jpg', 'jpeg', 'png', 'gif']);

// Create upload directories if they don't exist
function createUploadDirectories() {
    $directories = [
        COMPLAINTS_UPLOAD_PATH,
        WORK_UPDATES_UPLOAD_PATH,
        PROFILE_UPLOAD_PATH
    ];
    
    foreach ($directories as $dir) {
        if (!file_exists($dir)) {
            mkdir($dir, 0777, true);
        }
    }
}

// Call this function when the script loads
createUploadDirectories();

// File upload validation function
function validateUpload($file, $type = 'image') {
    $errors = [];
    
    // Check if file was uploaded
    if (!isset($file) || $file['error'] !== UPLOAD_ERR_OK) {
        $uploadErrors = [
            UPLOAD_ERR_INI_SIZE => 'File exceeds upload_max_filesize',
            UPLOAD_ERR_FORM_SIZE => 'File exceeds MAX_FILE_SIZE',
            UPLOAD_ERR_PARTIAL => 'File was only partially uploaded',
            UPLOAD_ERR_NO_FILE => 'No file was uploaded',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk',
            UPLOAD_ERR_EXTENSION => 'File upload stopped by extension'
        ];
        
        $errorCode = $file['error'];
        $errors[] = isset($uploadErrors[$errorCode]) ? $uploadErrors[$errorCode] : 'Unknown upload error';
        return $errors;
    }
    
    // Check file size
    if ($file['size'] > MAX_FILE_SIZE) {
        $errors[] = 'File size exceeds maximum limit of ' . (MAX_FILE_SIZE / 1024 / 1024) . 'MB';
    }
    
    // Check file type
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    
    if (!in_array($mimeType, ALLOWED_IMAGE_TYPES)) {
        $errors[] = 'Invalid file type. Only JPG, PNG and GIF are allowed.';
    }
    
    // Check file extension
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($extension, ALLOWED_EXTENSIONS)) {
        $errors[] = 'Invalid file extension. Only ' . implode(', ', ALLOWED_EXTENSIONS) . ' are allowed.';
    }
    
    // Security check - verify image
    if ($type === 'image') {
        if (!getimagesize($file['tmp_name'])) {
            $errors[] = 'File is not a valid image.';
        }
    }
    
    return $errors;
}

// Generate unique filename
function generateUniqueFilename($originalName, $prefix = '') {
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $timestamp = time();
    $random = rand(1000, 9999);
    return $prefix . $timestamp . '_' . $random . '.' . $extension;
}

// Upload file function
function uploadFile($file, $destinationPath, $prefix = '') {
    $errors = validateUpload($file);
    
    if (!empty($errors)) {
        return ['success' => false, 'errors' => $errors];
    }
    
    $filename = generateUniqueFilename($file['name'], $prefix);
    $targetPath = $destinationPath . $filename;
    
    if (move_uploaded_file($file['tmp_name'], $targetPath)) {
        // Set proper permissions
        chmod($targetPath, 0644);
        
        return [
            'success' => true,
            'filename' => $filename,
            'path' => $targetPath,
            'size' => $file['size']
        ];
    } else {
        return ['success' => false, 'errors' => ['Failed to move uploaded file']];
    }
}

// Delete file function
function deleteFile($filePath) {
    if (file_exists($filePath) && is_file($filePath)) {
        return unlink($filePath);
    }
    return false;
}

// Get file size in human readable format
function formatFileSize($bytes) {
    $units = ['B', 'KB', 'MB', 'GB'];
    $i = 0;
    while ($bytes >= 1024 && $i < count($units) - 1) {
        $bytes /= 1024;
        $i++;
    }
    return round($bytes, 2) . ' ' . $units[$i];
}

// Create thumbnail for image
function createThumbnail($sourcePath, $destinationPath, $maxWidth = 300, $maxHeight = 300) {
    list($width, $height, $type) = getimagesize($sourcePath);
    
    $ratio = min($maxWidth / $width, $maxHeight / $height);
    $newWidth = $width * $ratio;
    $newHeight = $height * $ratio;
    
    $thumb = imagecreatetruecolor($newWidth, $newHeight);
    
    switch ($type) {
        case IMAGETYPE_JPEG:
            $source = imagecreatefromjpeg($sourcePath);
            imagecopyresampled($thumb, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
            imagejpeg($thumb, $destinationPath, 90);
            break;
        case IMAGETYPE_PNG:
            $source = imagecreatefrompng($sourcePath);
            imagealphablending($thumb, false);
            imagesavealpha($thumb, true);
            imagecopyresampled($thumb, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
            imagepng($thumb, $destinationPath, 9);
            break;
        case IMAGETYPE_GIF:
            $source = imagecreatefromgif($sourcePath);
            imagecopyresampled($thumb, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
            imagegif($thumb, $destinationPath);
            break;
        default:
            return false;
    }
    
    imagedestroy($source);
    imagedestroy($thumb);
    return true;
}

// Get image dimensions
function getImageDimensions($filePath) {
    if (file_exists($filePath)) {
        $dimensions = getimagesize($filePath);
        if ($dimensions) {
            return [
                'width' => $dimensions[0],
                'height' => $dimensions[1],
                'mime' => $dimensions['mime']
            ];
        }
    }
    return null;
}