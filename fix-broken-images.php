<?php
/**
 * SCRIPT PERBAIKAN DATABASE - fix-broken-images.php
 * Letakkan di root folder project dan akses via browser
 * Script ini akan memperbaiki data image yang corrupt di database
 */

session_start();
include "config/db_connection.php";

echo "<h1>🔧 Database Image Repair Tool</h1>";
echo "<hr>";

// 1. Cek event dengan image yang bermasalah
echo "<h2>1. Mencari Event dengan Image Bermasalah</h2>";

$sql = "SELECT id, title, image FROM events WHERE image IS NOT NULL AND image != ''";
$result = $conn->query($sql);

$brokenEvents = [];
$uploadDir = __DIR__ . "/uploads/";

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        // Cek apakah file exists
        $imagePath = $uploadDir . $row['image'];
        
        if (!file_exists($imagePath)) {
            $brokenEvents[] = $row;
        }
    }
}

if (empty($brokenEvents)) {
    echo "<p style='color: green;'>✓ Tidak ada event dengan image bermasalah!</p>";
} else {
    echo "<p style='color: red;'>✗ Ditemukan " . count($brokenEvents) . " event dengan image bermasalah:</p>";
    echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>";
    echo "<tr style='background: #f0f0f0;'><th>ID</th><th>Title</th><th>Image (DB)</th><th>Action</th></tr>";
    
    foreach ($brokenEvents as $event) {
        echo "<tr>";
        echo "<td>" . $event['id'] . "</td>";
        echo "<td>" . htmlspecialchars($event['title']) . "</td>";
        echo "<td><code>" . htmlspecialchars($event['image']) . "</code></td>";
        echo "<td><a href='?fix=" . $event['id'] . "' style='color: red; font-weight: bold;'>Clear Image</a></td>";
        echo "</tr>";
    }
    echo "</table>";
    
    echo "<br><form method='get'>";
    echo "<button type='submit' name='fix_all' value='1' style='padding: 10px 20px; background: #ef4444; color: white; border: none; border-radius: 5px; cursor: pointer; font-weight: bold;'>Clear All Broken Images</button>";
    echo "</form>";
}

// 2. Handle Fix Action
if (isset($_GET['fix'])) {
    $eventId = intval($_GET['fix']);
    
    $updateSql = "UPDATE events SET image = NULL WHERE id = ?";
    $stmt = $conn->prepare($updateSql);
    $stmt->bind_param("i", $eventId);
    
    if ($stmt->execute()) {
        echo "<div style='background: #d1fae5; padding: 15px; margin: 20px 0; border-left: 4px solid #10b981; border-radius: 5px;'>";
        echo "<strong>✓ Success!</strong> Image untuk Event ID $eventId berhasil di-clear.";
        echo "<br><a href='?'>Refresh halaman</a>";
        echo "</div>";
    } else {
        echo "<div style='background: #fee2e2; padding: 15px; margin: 20px 0; border-left: 4px solid #ef4444; border-radius: 5px;'>";
        echo "<strong>✗ Error!</strong> Gagal update database.";
        echo "</div>";
    }
}

// 3. Handle Fix All Action
if (isset($_GET['fix_all'])) {
    $fixed = 0;
    
    foreach ($brokenEvents as $event) {
        $updateSql = "UPDATE events SET image = NULL WHERE id = ?";
        $stmt = $conn->prepare($updateSql);
        $stmt->bind_param("i", $event['id']);
        
        if ($stmt->execute()) {
            $fixed++;
        }
    }
    
    echo "<div style='background: #d1fae5; padding: 15px; margin: 20px 0; border-left: 4px solid #10b981; border-radius: 5px;'>";
    echo "<strong>✓ Success!</strong> $fixed event(s) berhasil diperbaiki.";
    echo "<br><a href='?'>Refresh halaman</a>";
    echo "</div>";
}

// 4. Tampilkan Event dengan Image Valid
echo "<hr>";
echo "<h2>2. Event dengan Image Valid</h2>";

$validSql = "SELECT id, title, image FROM events WHERE image IS NOT NULL AND image != ''";
$validResult = $conn->query($validSql);

$validEvents = [];
if ($validResult && $validResult->num_rows > 0) {
    while ($row = $validResult->fetch_assoc()) {
        $imagePath = $uploadDir . $row['image'];
        if (file_exists($imagePath)) {
            $validEvents[] = $row;
        }
    }
}

if (!empty($validEvents)) {
    echo "<p style='color: green;'>✓ " . count($validEvents) . " event dengan image valid:</p>";
    echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>";
    echo "<tr style='background: #f0f0f0;'><th>ID</th><th>Title</th><th>Image</th><th>Preview</th></tr>";
    
    foreach ($validEvents as $event) {
        $fileUrl = "/udayana_event-main/uploads/" . $event['image'];
        echo "<tr>";
        echo "<td>" . $event['id'] . "</td>";
        echo "<td>" . htmlspecialchars($event['title']) . "</td>";
        echo "<td><code>" . htmlspecialchars($event['image']) . "</code></td>";
        echo "<td><img src='$fileUrl?t=" . time() . "' style='max-width: 100px; max-height: 100px;'></td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>Tidak ada event dengan image valid.</p>";
}

$conn->close();

echo "<hr>";
echo "<h3>📌 Langkah Selanjutnya:</h3>";
echo "<ol>";
echo "<li>Klik <strong>'Clear All Broken Images'</strong> untuk membersihkan data image yang corrupt</li>";
echo "<li>Buka halaman <strong>My Events</strong> di aplikasi</li>";
echo "<li>Edit event yang image-nya sudah di-clear</li>";
echo "<li>Upload image baru</li>";
echo "<li>Kembali ke halaman ini untuk verifikasi</li>";
echo "</ol>";
?>

<style>
body {
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
    padding: 20px;
    max-width: 1200px;
    margin: 0 auto;
    background: #f9fafb;
}
h1, h2 {
    color: #1f2937;
}
table {
    width: 100%;
    background: white;
    margin: 10px 0;
}
th {
    text-align: left;
    padding: 12px 8px !important;
}
td {
    padding: 8px !important;
}
tr:hover {
    background: #f3f4f6;
}
code {
    background: #e5e7eb;
    padding: 2px 6px;
    border-radius: 3px;
    font-size: 0.9em;
}
</style>