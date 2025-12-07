<?php
session_start();
header('Content-Type: application/json');

// Enable error logging
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_log("=== UPDATE EVENT REQUEST RECEIVED ===");

if (!isset($_SESSION['logged_in']) || !isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

include "../config/db_connection.php";

$user_id = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $event_id = $_POST['event_id'] ?? null;
    $title = trim($_POST['title'] ?? '');
    $category = $_POST['category'] ?? '';
    $organizer = trim($_POST['organizer'] ?? '');
    $date = $_POST['date'] ?? '';
    $time = $_POST['time'] ?? '';
    $location = trim($_POST['location'] ?? '');
    $capacity = $_POST['capacity'] ?? 0;
    $faculty = trim($_POST['faculty'] ?? '');
    $study_program = trim($_POST['study_program'] ?? '');
    $description = trim($_POST['description'] ?? '');

    error_log("Event ID: " . $event_id);
    error_log("Title: " . $title);

    // Validate required fields
    if (empty($event_id) || empty($title) || empty($category) || empty($organizer) || 
        empty($date) || empty($time) || empty($location) || empty($capacity) || empty($description)) {
        echo json_encode(['success' => false, 'message' => 'Semua field wajib diisi']);
        exit();
    }

    // Verify event ownership
    $checkSql = "SELECT id, image FROM events WHERE id = ? AND user_id = ?";
    $stmtCheck = $conn->prepare($checkSql);
    $stmtCheck->bind_param("ii", $event_id, $user_id);
    $stmtCheck->execute();
    $result = $stmtCheck->get_result();

    if ($result->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Event tidak ditemukan atau Anda tidak memiliki akses']);
        exit();
    }

    $currentEvent = $result->fetch_assoc();
    $oldImage = $currentEvent['image'];
    
    error_log("Current image in DB: " . ($oldImage ?: 'NULL'));

    // Handle image upload
    $imageName = $oldImage; // Keep old image by default
    $newImageUploaded = false;

    // Log file upload info
    error_log("=== FILE UPLOAD DEBUG ===");
    error_log("FILES array: " . print_r($_FILES, true));
    
    if (isset($_FILES['image'])) {
        error_log("Image field exists");
        error_log("Error code: " . $_FILES['image']['error']);
        error_log("File name: " . $_FILES['image']['name']);
        error_log("File size: " . $_FILES['image']['size']);
        error_log("Temp name: " . $_FILES['image']['tmp_name']);
    } else {
        error_log("Image field NOT exists in FILES");
    }

    // Check if a new image was uploaded
    if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        error_log("Processing new image upload...");
        
        $uploadDir = "../uploads/";
        
        // Create uploads directory if it doesn't exist
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0777, true);
            error_log("Created uploads directory");
        }

        $file_tmp = $_FILES['image']['tmp_name'];
        $file_name = $_FILES['image']['name'];
        $file_size = $_FILES['image']['size'];
        $fileExt = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        $allowedExt = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

        error_log("File extension: " . $fileExt);

        if (!in_array($fileExt, $allowedExt)) {
            echo json_encode(['success' => false, 'message' => 'Format file tidak didukung. Gunakan JPG, PNG, GIF, atau WEBP']);
            exit();
        }

        if ($file_size > 5 * 1024 * 1024) { // 5MB
            echo json_encode(['success' => false, 'message' => 'Ukuran file terlalu besar. Maksimal 5MB']);
            exit();
        }

        // Generate unique filename
        $new_filename = uniqid() . '_' . time() . '.' . $fileExt;
        $targetPath = $uploadDir . $new_filename;

        error_log("Target path: " . $targetPath);
        error_log("Upload dir writable: " . (is_writable($uploadDir) ? 'YES' : 'NO'));

        if (move_uploaded_file($file_tmp, $targetPath)) {
            error_log("File uploaded successfully: " . $new_filename);
            
            // Verify file exists and get its size
            if (file_exists($targetPath)) {
                $uploadedSize = filesize($targetPath);
                error_log("Uploaded file size: " . $uploadedSize . " bytes");
                error_log("File permissions: " . substr(sprintf('%o', fileperms($targetPath)), -4));
            }
            
            $imageName = $new_filename;
            $newImageUploaded = true;
            
            // Delete old image if exists and new image uploaded successfully
            if ($oldImage && file_exists($uploadDir . $oldImage)) {
                if (unlink($uploadDir . $oldImage)) {
                    error_log("Deleted old image: " . $oldImage);
                } else {
                    error_log("Failed to delete old image: " . $oldImage);
                }
            }
        } else {
            $uploadError = error_get_last();
            error_log("Failed to move uploaded file");
            error_log("Last error: " . print_r($uploadError, true));
            echo json_encode([
                'success' => false, 
                'message' => 'Gagal mengupload gambar. Periksa permissions folder uploads',
                'debug' => [
                    'writable' => is_writable($uploadDir),
                    'dir_exists' => file_exists($uploadDir),
                    'target_path' => $targetPath,
                    'tmp_name' => $file_tmp,
                    'error' => $uploadError
                ]
            ]);
            exit();
        }
    } elseif (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
        // Ada error upload selain "no file"
        error_log("Upload error: " . $_FILES['image']['error']);
        
        $errors = [
            UPLOAD_ERR_INI_SIZE => 'File terlalu besar (php.ini limit: ' . ini_get('upload_max_filesize') . ')',
            UPLOAD_ERR_FORM_SIZE => 'File terlalu besar (form)',
            UPLOAD_ERR_PARTIAL => 'File hanya terupload sebagian',
            UPLOAD_ERR_NO_TMP_DIR => 'Folder temporary tidak ada',
            UPLOAD_ERR_CANT_WRITE => 'Gagal menulis file ke disk',
            UPLOAD_ERR_EXTENSION => 'Upload dihentikan oleh extension'
        ];
        $errorMsg = $errors[$_FILES['image']['error']] ?? 'Error tidak diketahui (code: ' . $_FILES['image']['error'] . ')';
        echo json_encode(['success' => false, 'message' => 'Error upload: ' . $errorMsg]);
        exit();
    } else {
        error_log("No new image uploaded, keeping old image: " . ($oldImage ?: 'NULL'));
    }

    error_log("Final image name to save: " . ($imageName ?: 'NULL'));

    // Update event - status kembali ke pending jika sebelumnya rejected
    $sql = "UPDATE events SET 
            title = ?, 
            category = ?, 
            organizer = ?, 
            date = ?, 
            time = ?, 
            location = ?, 
            capacity = ?, 
            faculty = ?, 
            study_program = ?, 
            description = ?, 
            image = ?,
            status = IF(status = 'rejected', 'pending', status),
            rejected_reason = IF(status = 'rejected', NULL, rejected_reason)
            WHERE id = ? AND user_id = ?";

    $stmt = $conn->prepare($sql);
    
    if (!$stmt) {
        error_log("Prepare failed: " . $conn->error);
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
        exit();
    }
    
    $stmt->bind_param("ssssssisssiii", 
        $title, 
        $category, 
        $organizer, 
        $date, 
        $time, 
        $location, 
        $capacity, 
        $faculty, 
        $study_program, 
        $description, 
        $imageName,
        $event_id, 
        $user_id
    );

    if ($stmt->execute()) {
        // Verify the update
        $verifySql = "SELECT image FROM events WHERE id = ?";
        $verifyStmt = $conn->prepare($verifySql);
        $verifyStmt->bind_param("i", $event_id);
        $verifyStmt->execute();
        $verifyResult = $verifyStmt->get_result();
        $verifiedData = $verifyResult->fetch_assoc();
        
        error_log("=== EVENT UPDATE SUCCESS ===");
        error_log("Event ID: $event_id");
        error_log("User ID: $user_id");
        error_log("New image uploaded: " . ($newImageUploaded ? 'YES' : 'NO'));
        error_log("Image filename saved to DB: " . ($imageName ?: 'NULL'));
        error_log("Verified image in DB: " . ($verifiedData['image'] ?: 'NULL'));
        error_log("Old image: " . ($oldImage ?: 'NULL'));
        
        // Verify file exists after upload
        if ($imageName) {
            $fullPath = $uploadDir . $imageName;
            $fileExists = file_exists($fullPath);
            error_log("File exists check: " . ($fileExists ? 'YES' : 'NO'));
            error_log("Full path: $fullPath");
            
            if ($fileExists) {
                error_log("File size: " . filesize($fullPath) . " bytes");
            }
        } else {
            $fileExists = false;
            error_log("No image filename to check");
        }
        error_log("===========================");
        
        echo json_encode([
            'success' => true, 
            'message' => 'Event berhasil diupdate',
            'image' => $imageName,
            'event_id' => $event_id,
            'new_image_uploaded' => $newImageUploaded,
            'file_exists' => $fileExists ?? false,
            'verified_image' => $verifiedData['image'] ?? null
        ]);
    } else {
        error_log("Failed to update event. Error: " . $stmt->error);
        echo json_encode(['success' => false, 'message' => 'Gagal mengupdate event: ' . $stmt->error]);
    }

    $stmt->close();
    $conn->close();
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
}
?>