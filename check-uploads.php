<?php
/**
 * Script untuk mengecek dan memperbaiki folder uploads
 * Akses: http://localhost/udayana_event-main/check-uploads.php
 */

echo "<h1>Upload Folder Diagnostic</h1>";
echo "<hr>";

$uploadDir = __DIR__ . "/uploads/";

// 1. Check if uploads folder exists
echo "<h2>1. Folder Uploads</h2>";
if (file_exists($uploadDir)) {
    echo "✓ Folder uploads EXISTS<br>";
    echo "Path: $uploadDir<br>";
} else {
    echo "✗ Folder uploads TIDAK ADA<br>";
    echo "Membuat folder...<br>";
    if (mkdir($uploadDir, 0777, true)) {
        echo "✓ Folder berhasil dibuat<br>";
    } else {
        echo "✗ Gagal membuat folder<br>";
    }
}

// 2. Check permissions
echo "<h2>2. Permissions</h2>";
if (is_writable($uploadDir)) {
    echo "✓ Folder IS WRITABLE<br>";
} else {
    echo "✗ Folder NOT WRITABLE<br>";
    echo "Mencoba chmod 0777...<br>";
    if (chmod($uploadDir, 0777)) {
        echo "✓ Permissions berhasil diubah<br>";
    } else {
        echo "✗ Gagal mengubah permissions<br>";
    }
}

$perms = fileperms($uploadDir);
echo "Current permissions: " . substr(sprintf('%o', $perms), -4) . "<br>";

// 3. List all files in uploads
echo "<h2>3. File dalam Folder Uploads</h2>";
$files = scandir($uploadDir);
$imageFiles = array_diff($files, array('.', '..'));

if (empty($imageFiles)) {
    echo "Folder kosong<br>";
} else {
    echo "Total files: " . count($imageFiles) . "<br><br>";
    echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>";
    echo "<tr style='background: #f0f0f0;'><th>Filename</th><th>Size</th><th>Permissions</th><th>Preview</th><th>URL Test</th></tr>";
    
    foreach ($imageFiles as $file) {
        $filePath = $uploadDir . $file;
        $fileSize = filesize($filePath);
        $filePerms = substr(sprintf('%o', fileperms($filePath)), -4);
        $fileUrl = "/udayana_event-main/uploads/" . $file;
        
        // Check if it's an image
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $isImage = in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp']);
        
        echo "<tr>";
        echo "<td><code>$file</code></td>";
        echo "<td>" . number_format($fileSize) . " bytes</td>";
        echo "<td>$filePerms</td>";
        
        // Preview
        if ($isImage) {
            echo "<td><img src='$fileUrl' style='max-width: 100px; max-height: 100px;' onerror='this.src=\"\"; this.alt=\"Error loading\"'></td>";
            echo "<td><a href='$fileUrl' target='_blank'>Test URL</a></td>";
        } else {
            echo "<td>-</td>";
            echo "<td>-</td>";
        }
        
        echo "</tr>";
    }
    echo "</table>";
}

// 4. PHP Configuration
echo "<h2>4. PHP Upload Configuration</h2>";
echo "upload_max_filesize: " . ini_get('upload_max_filesize') . "<br>";
echo "post_max_size: " . ini_get('post_max_size') . "<br>";
echo "max_file_uploads: " . ini_get('max_file_uploads') . "<br>";
echo "file_uploads: " . (ini_get('file_uploads') ? 'Enabled' : 'Disabled') . "<br>";
echo "upload_tmp_dir: " . (ini_get('upload_tmp_dir') ?: 'default') . "<br>";

// 5. Test Write
echo "<h2>5. Test Write ke Folder</h2>";
$testFile = $uploadDir . 'test_' . time() . '.txt';
$testContent = "Test write at " . date('Y-m-d H:i:s');

if (file_put_contents($testFile, $testContent)) {
    echo "✓ Write test SUKSES<br>";
    echo "Test file: " . basename($testFile) . "<br>";
    
    // Delete test file
    if (unlink($testFile)) {
        echo "✓ Delete test SUKSES<br>";
    } else {
        echo "✗ Delete test GAGAL<br>";
    }
} else {
    echo "✗ Write test GAGAL<br>";
    echo "Error: " . error_get_last()['message'] . "<br>";
}

// 6. Database Check
echo "<h2>6. Database Check - Events dengan Image</h2>";
include "config/db_connection.php";

$sql = "SELECT id, title, image, created_at FROM events WHERE image IS NOT NULL AND image != '' ORDER BY created_at DESC LIMIT 10";
$result = $conn->query($sql);

if ($result && $result->num_rows > 0) {
    echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>";
    echo "<tr style='background: #f0f0f0;'><th>ID</th><th>Title</th><th>Image (DB)</th><th>File Exists?</th><th>Preview</th></tr>";
    
    while ($row = $result->fetch_assoc()) {
        $fileExists = file_exists($uploadDir . $row['image']);
        $fileUrl = "/udayana_event-main/uploads/" . $row['image'];
        
        echo "<tr>";
        echo "<td>" . $row['id'] . "</td>";
        echo "<td>" . htmlspecialchars($row['title']) . "</td>";
        echo "<td><code>" . htmlspecialchars($row['image']) . "</code></td>";
        echo "<td>" . ($fileExists ? "✓ YES" : "✗ NO") . "</td>";
        
        if ($fileExists) {
            echo "<td><img src='$fileUrl?t=" . time() . "' style='max-width: 100px; max-height: 100px;' onerror='this.src=\"\"; this.alt=\"Error\"'></td>";
        } else {
            echo "<td style='color: red;'>File not found</td>";
        }
        
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "Tidak ada event dengan gambar di database<br>";
}

$conn->close();

echo "<hr>";
echo "<p><strong>Diagnostic selesai!</strong></p>";
echo "<p>Jika ada masalah, catat error message dan permissions yang ditampilkan di atas.</p>";
?>