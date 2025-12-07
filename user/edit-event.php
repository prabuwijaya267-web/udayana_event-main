<?php
session_start();

if (!isset($_SESSION['logged_in']) || !isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

include "../config/db_connection.php";

$user_id = $_SESSION['user_id'];
$username = $_SESSION['username'];

// Get event ID
$event_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($event_id === 0) {
    header("Location: my-events.php");
    exit();
}

// Fetch event data
$stmt = $conn->prepare("SELECT * FROM events WHERE id = ? AND user_id = ?");
$stmt->bind_param("ii", $event_id, $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header("Location: my-events.php");
    exit();
}

$event = $result->fetch_assoc();

// Cek apakah event bisa diedit (pending atau rejected)
if ($event['status'] !== 'pending' && $event['status'] !== 'rejected') {
    $_SESSION['error_message'] = "Event yang sudah disetujui tidak dapat diedit.";
    header("Location: my-events.php");
    exit();
}

$errors = [];
$success = "";

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    
    $title = trim($_POST['title']);
    $category = trim($_POST['category']);
    $date = trim($_POST['date']);
    $time = trim($_POST['time']);
    $location = trim($_POST['location']);
    $faculty = trim($_POST['faculty']);
    $study_program = trim($_POST['study_program']);
    $organizer = trim($_POST['organizer']);
    $capacity = trim($_POST['capacity']);
    $description = trim($_POST['description']);
    $image = $event['image']; // Keep old image by default

    // Validation
    if (empty($title) || empty($category) || empty($date) || empty($time) || 
        empty($location) || empty($organizer) || empty($capacity) || empty($description)) {
        $errors[] = "Semua field wajib diisi kecuali fakultas dan program studi.";
    }

    if (!is_numeric($capacity) || $capacity < 1) {
        $errors[] = "Kapasitas harus berupa angka minimal 1.";
    }

    if (strtotime($date) < strtotime(date('Y-m-d'))) {
        $errors[] = "Tanggal event tidak boleh di masa lalu.";
    }

    // Handle image upload (SAMA SEPERTI CREATE-EVENT.PHP)
    if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $file_tmp = $_FILES['image']['tmp_name'];
        $file_name = $_FILES['image']['name'];
        $file_size = $_FILES['image']['size'];
        $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        
        $allowed_ext = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        
        if (!in_array($file_ext, $allowed_ext)) {
            $errors[] = "Format gambar tidak valid. Hanya JPG, PNG, GIF, atau WebP.";
        }
        
        if ($file_size > 5 * 1024 * 1024) {
            $errors[] = "Ukuran gambar maksimal 5MB.";
        }
        
        if (empty($errors)) {
            // Generate new filename dengan extension
            $new_filename = uniqid() . '_' . time() . '.' . $file_ext;
            $upload_path = "../uploads/" . $new_filename;
            
            if (move_uploaded_file($file_tmp, $upload_path)) {
                // Delete old image if exists
                if (!empty($event['image']) && file_exists("../uploads/" . $event['image'])) {
                    unlink("../uploads/" . $event['image']);
                }
                $image = $new_filename;
            } else {
                $errors[] = "Gagal mengupload gambar.";
            }
        }
    }

    // Update event
    if (empty($errors)) {
        // Reset status ke pending jika sebelumnya rejected
        $new_status = ($event['status'] === 'rejected') ? 'pending' : $event['status'];
        
        $stmt = $conn->prepare("
            UPDATE events SET 
                title = ?, category = ?, date = ?, time = ?, location = ?,
                faculty = ?, study_program = ?, organizer = ?, capacity = ?,
                description = ?, image = ?, status = ?, rejected_reason = NULL
            WHERE id = ? AND user_id = ?
        ");

        $stmt->bind_param(
            "ssssssssssssii",
            $title, $category, $date, $time, $location,
            $faculty, $study_program, $organizer, $capacity,
            $description, $image, $new_status, $event_id, $user_id
        );

        if ($stmt->execute()) {
            $_SESSION['success_message'] = "Event berhasil diupdate!";
            header("Location: my-events.php");
            exit();
        } else {
            $errors[] = "Terjadi kesalahan: " . $conn->error;
        }
    }
}

// Fakultas data (sama seperti create-event.php)
$faculties = [
    "Fakultas Teknik" => ["Arsitektur","Teknologi Informasi", "Teknik Elektro", "Teknik Sipil", "Teknik Mesin","Teknik Lingkungan","Teknik Industri"],
    "Fakultas Ekonomi dan Bisnis" => ["Manajemen", "Akuntansi", "Ekonomi Pembangunan"],
    "Fakultas Kedokteran" => ["Pendidikan Dokter", "Ilmu Keperawatan", "Kesehatan Masyarakat"],
    "Fakultas Hukum" => ["Ilmu Hukum"],
    "Fakultas Pertanian" => ["Agroteknologi", "Agribisnis", "Teknologi Industri Pertanian"],
    "Fakultas Peternakan" => ["Peternakan"],
    "Fakultas Ilmu Budaya" => ["Sastra Indonesia", "Sastra Inggris", "Arkeologi"],
    "Fakultas MIPA" => ["Matematika", "Fisika", "Kimia", "Biologi", "Farmasi"],
    "Fakultas Pariwisata" => ["Pariwisata", "Industri Perjalanan Wisata"],
    "Fakultas Ilmu Sosial dan Politik" => ["Ilmu Politik", "Sosiologi", "Administrasi Negara"]
];
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Event - Udayana Event</title>
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Copy semua CSS dari create-event.php -->
    <style>
        /* SAMA SEPERTI CSS DI CREATE-EVENT.PHP */
        .create-event-container {
            min-height: 100vh;
            background: var(--light-color);
            padding: 2rem 0;
        }

        .create-event-card {
            background: white;
            border-radius: 16px;
            padding: 2.5rem;
            box-shadow: var(--shadow-lg);
            max-width: 900px;
            margin: 0 auto;
        }

        .page-header {
            text-align: center;
            margin-bottom: 2.5rem;
            padding-bottom: 1.5rem;
            border-bottom: 2px solid var(--border-color);
        }

        .page-header i {
            font-size: 3rem;
            color: var(--warning-color);
            margin-bottom: 1rem;
        }

        .page-header h1 {
            font-size: 2rem;
            color: var(--dark-color);
            margin-bottom: 0.5rem;
        }

        .page-header p {
            color: var(--gray-color);
            font-size: 1rem;
        }

        .form-section {
            margin-bottom: 2rem;
        }

        .form-section-title {
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--dark-color);
            margin-bottom: 1.5rem;
            padding-bottom: 0.5rem;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .form-row-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.5rem;
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-group label {
            display: block;
            font-weight: 600;
            color: var(--dark-color);
            margin-bottom: 0.75rem;
            font-size: 0.95rem;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 0.875rem 1rem;
            border: 2px solid var(--border-color);
            border-radius: 10px;
            font-size: 1rem;
            transition: all 0.3s ease;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.1);
        }

        .form-group textarea {
            resize: vertical;
            min-height: 120px;
        }

        .required {
            color: var(--danger-color);
        }

        .image-upload-area {
            border: 2px dashed var(--border-color);
            border-radius: 12px;
            padding: 2rem;
            text-align: center;
            background: var(--light-color);
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .image-upload-area:hover {
            border-color: var(--primary-color);
            background: rgba(37, 99, 235, 0.05);
        }

        .image-upload-area.has-image {
            border-color: var(--success-color);
            border-style: solid;
        }

        .current-image-container {
            margin-bottom: 1rem;
            text-align: center;
        }

        .current-image-container img {
            max-width: 300px;
            max-height: 300px;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }

        .image-preview-container {
            margin-top: 1rem;
        }

        .image-preview-container img {
            max-width: 100%;
            height: 250px;
            object-fit: cover;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }

        @media (max-width: 768px) {
            .form-row-2 {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>
    <!-- Navbar -->
    <nav class="navbar">
        <div class="container">
            <div class="nav-brand">
                <i class="fas fa-calendar-alt"></i>
                <span>Udayana Event</span>
            </div>
            <div class="nav-menu">
                <a href="../index.php">Home</a>
                <a href="../index.php#events">Events</a>
                <a href="../index.php#about">Tentang</a>

                <div class="user-dropdown">
                    <button class="user-btn">
                        <i class="fas fa-user-circle"></i>
                        <?= htmlspecialchars($username) ?>
                        <i class="fas fa-chevron-down"></i>
                    </button>

                    <div class="dropdown-menu">
                        <!-- <a href="dashboard.php"><i class="fas fa-gauge"></i> Dashboard</a> -->
                        <a href="my-events.php"><i class="fas fa-list"></i> Event Saya</a>
                        <a href="create-event.php"><i class="fas fa-plus"></i> Buat Event</a>
                        <a href="../logout.php"><i class="fas fa-right-from-bracket"></i> Logout</a>
                    </div>
                </div>
            </div>
        </div>
    </nav>

    <div class="create-event-container">
        <div class="container">
            <div class="create-event-card">

                <div class="page-header">
                    <i class="fas fa-edit"></i>
                    <h1>Edit Event</h1>
                    <p>Perbarui informasi event Anda</p>
                </div>

                <?php if (!empty($errors)): ?>
                <div class="alert alert-error">
                    <?php foreach ($errors as $error): ?>
                    <p><i class="fas fa-exclamation-circle"></i> <?= $error ?></p>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <?php if ($event['status'] === 'rejected' && !empty($event['rejected_reason'])): ?>
                <div class="alert alert-error">
                    <p><strong>Alasan Ditolak:</strong> <?= htmlspecialchars($event['rejected_reason']) ?></p>
                    <p style="margin-top: 0.5rem; font-size: 0.9rem;">Silakan perbaiki event Anda sesuai feedback di atas.</p>
                </div>
                <?php endif; ?>

                <form method="POST" enctype="multipart/form-data">

                    <!-- Informasi Dasar -->
                    <div class="form-section">
                        <h3 class="form-section-title">
                            <i class="fas fa-info-circle"></i>
                            Informasi Dasar Event
                        </h3>

                        <div class="form-group">
                            <label for="title">Judul Event <span class="required">*</span></label>
                            <input type="text" id="title" name="title" required
                                value="<?= htmlspecialchars($event['title']) ?>">
                        </div>

                        <div class="form-row-2">
                            <div class="form-group">
                                <label for="category">Kategori <span class="required">*</span></label>
                                <select id="category" name="category" required>
                                    <option value="">Pilih Kategori</option>
                                    <option value="seminar" <?= $event['category'] === 'seminar' ? 'selected' : '' ?>>Seminar</option>
                                    <option value="workshop" <?= $event['category'] === 'workshop' ? 'selected' : '' ?>>Workshop</option>
                                    <option value="kompetisi" <?= $event['category'] === 'kompetisi' ? 'selected' : '' ?>>Kompetisi</option>
                                    <option value="festival" <?= $event['category'] === 'festival' ? 'selected' : '' ?>>Festival</option>
                                    <option value="olahraga" <?= $event['category'] === 'olahraga' ? 'selected' : '' ?>>Olahraga</option>
                                    <option value="seni" <?= $event['category'] === 'seni' ? 'selected' : '' ?>>Seni & Budaya</option>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="capacity">Kapasitas Peserta <span class="required">*</span></label>
                                <input type="number" id="capacity" name="capacity" required min="1"
                                    value="<?= htmlspecialchars($event['capacity']) ?>">
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="description">Deskripsi Event <span class="required">*</span></label>
                            <textarea id="description" name="description" required rows="5"><?= htmlspecialchars($event['description']) ?></textarea>
                        </div>
                    </div>

                    <!-- Waktu & Lokasi -->
                    <div class="form-section">
                        <h3 class="form-section-title">
                            <i class="fas fa-clock"></i>
                            Waktu & Lokasi
                        </h3>

                        <div class="form-row-2">
                            <div class="form-group">
                                <label for="date">Tanggal <span class="required">*</span></label>
                                <input type="date" id="date" name="date" required min="<?= date('Y-m-d') ?>"
                                    value="<?= htmlspecialchars($event['date']) ?>">
                            </div>

                            <div class="form-group">
                                <label for="time">Waktu <span class="required">*</span></label>
                                <input type="time" id="time" name="time" required
                                    value="<?= htmlspecialchars($event['time']) ?>">
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="location">Lokasi <span class="required">*</span></label>
                            <input type="text" id="location" name="location" required
                                value="<?= htmlspecialchars($event['location']) ?>">
                        </div>
                    </div>

                    <!-- Penyelenggara -->
                    <div class="form-section">
                        <h3 class="form-section-title">
                            <i class="fas fa-users"></i>
                            Informasi Penyelenggara
                        </h3>

                        <div class="form-group">
                            <label for="organizer">Nama Penyelenggara <span class="required">*</span></label>
                            <input type="text" id="organizer" name="organizer" required
                                value="<?= htmlspecialchars($event['organizer']) ?>">
                        </div>

                        <div class="form-row-2">
                            <div class="form-group">
                                <label for="faculty">Fakultas</label>
                                <select id="faculty" name="faculty">
                                    <option value="">Pilih Fakultas (Opsional)</option>
                                    <?php foreach (array_keys($faculties) as $fac): ?>
                                    <option value="<?= $fac ?>" <?= $event['faculty'] === $fac ? 'selected' : '' ?>>
                                        <?= $fac ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="study_program">Program Studi</label>
                                <select id="study_program" name="study_program">
                                    <option value="">Pilih Program Studi</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Upload Gambar -->
                    <div class="form-section">
                        <h3 class="form-section-title">
                            <i class="fas fa-image"></i>
                            Gambar Event
                        </h3>

                        <?php if (!empty($event['image'])): ?>
                        <div class="current-image-container">
                            <p style="font-weight: 600; margin-bottom: 0.5rem; color: #6b7280;">Gambar saat ini:</p>
                            <img src="../uploads/<?= htmlspecialchars($event['image']) ?>?t=<?= time() ?>" 
                                 alt="Current Image"
                                 onerror="this.src='../assets/default-event.jpg'">
                            <p style="margin-top: 0.5rem; font-size: 0.9rem; color: #6b7280;">
                                Unggah gambar baru untuk mengganti gambar ini
                            </p>
                        </div>
                        <?php endif; ?>

                        <div class="form-group">
                            <label class="image-upload-area" for="image" id="uploadArea">
                                <i class="fas fa-cloud-upload-alt" style="font-size: 3rem; color: #6b7280; margin-bottom: 1rem;"></i>
                                <div id="uploadText">
                                    <p style="font-weight: 600; margin-bottom: 0.5rem;">Klik untuk upload gambar baru</p>
                                    <p style="font-size: 0.85rem; color: #6b7280;">
                                        Format: JPG, PNG, GIF, WebP (Maksimal 5MB)
                                    </p>
                                </div>
                                <div class="image-preview-container" id="imagePreviewContainer" style="display: none;">
                                    <img id="imagePreview" src="" alt="Preview">
                                </div>
                                <input type="file" id="image" name="image" accept="image/*" style="display: none;">
                            </label>
                        </div>
                    </div>

                    <div style="display: flex; gap: 1rem; margin-top: 2rem;">
                        <a href="my-events.php" class="btn btn-outline" style="flex: 1;">
                            <i class="fas fa-arrow-left"></i> Batal
                        </a>
                        <button type="submit" class="btn btn-primary" style="flex: 2;">
                            <i class="fas fa-save"></i> Simpan Perubahan
                        </button>
                    </div>

                </form>
            </div>
        </div>
    </div>

    <footer class="footer">
        <div class="container">
            <div class="footer-content">
                <div class="footer-section">
                    <h3><i class="fas fa-calendar-alt"></i> Udayana Event</h3>
                    <p>Portal informasi event terlengkap untuk civitas akademika Universitas Udayana</p>
                </div>
                <div class="footer-section">
    <h4>Quick Links</h4>
    <a href="../index.php#events">Events</a>
    <a href="../index.php#about">Tentang</a>
    <?php if (isset($_SESSION['logged_in']) && $_SESSION['logged_in']): ?>
    <a href="my-events.php">Event Saya</a>
    <?php endif; ?>
</div>
                <div class="footer-section">
                    <h4>Kontak</h4>
                    <p><i class="fas fa-envelope"></i> info@unud.ac.id</p>
                    <p><i class="fas fa-phone"></i> (0362) 123-4567</p>
                    <p><i class="fas fa-map-marker-alt"></i> Jimbaran, Bali</p>
                </div>
            </div>
            <div class="footer-bottom">
                <p>&copy; 2025 Udayana Event. All rights reserved.</p>
            </div>
        </div>
    </footer>

    <script>
        const facultyData = <?= json_encode($faculties) ?>;

        // Load prodi saat halaman dimuat (jika faculty sudah dipilih)
        window.addEventListener('DOMContentLoaded', function() {
            const facultySelect = document.getElementById('faculty');
            const prodiSelect = document.getElementById('study_program');
            const selectedFaculty = facultySelect.value;
            const currentProdi = "<?= htmlspecialchars($event['study_program']) ?>";

            if (selectedFaculty && facultyData[selectedFaculty]) {
                prodiSelect.innerHTML = '<option value="">Pilih Program Studi</option>';
                facultyData[selectedFaculty].forEach(prodi => {
                    const option = document.createElement('option');
                    option.value = prodi;
                    option.textContent = prodi;
                    if (prodi === currentProdi) {
                        option.selected = true;
                    }
                    prodiSelect.appendChild(option);
                });
            }
        });

        document.getElementById('faculty').addEventListener('change', function() {
            const selectedFaculty = this.value;
            const prodiSelect = document.getElementById('study_program');

            prodiSelect.innerHTML = '<option value="">Pilih Program Studi</option>';

            if (selectedFaculty && facultyData[selectedFaculty]) {
                facultyData[selectedFaculty].forEach(prodi => {
                    const option = document.createElement('option');
                    option.value = prodi;
                    option.textContent = prodi;
                    prodiSelect.appendChild(option);
                });
            }
        });

        // Image Preview
        document.getElementById('image').addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    document.getElementById('imagePreview').src = e.target.result;
                    document.getElementById('imagePreviewContainer').style.display = 'block';
                    document.getElementById('uploadText').style.display = 'none';
                    document.getElementById('uploadArea').classList.add('has-image');
                }
                reader.readAsDataURL(file);
            }
        });
    </script>

</body>
</html>

<?php
$conn->close();
?>