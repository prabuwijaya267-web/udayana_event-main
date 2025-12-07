<?php
session_start();

// Cek apakah user sudah login
if (!isset($_SESSION['logged_in']) || !isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

include "../config/db_connection.php";

$user_id = $_SESSION['user_id'];
$username = $_SESSION['username'];

$errors = [];
$success = "";

// ======================================================
// PROSES FORM CREATE EVENT
// ======================================================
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
    $image = ""; // Default kosong

    // --------------------------------------------------
    // VALIDASI FORM
    // --------------------------------------------------
    if (empty($title) || empty($category) || empty($date) || empty($time) || 
        empty($location) || empty($organizer) || empty($capacity) || empty($description)) {
        $errors[] = "Semua field wajib diisi kecuali fakultas dan program studi.";
    }

    if (!is_numeric($capacity) || $capacity < 1) {
        $errors[] = "Kapasitas harus berupa angka minimal 1.";
    }

    // Validasi tanggal tidak boleh di masa lalu
    if (strtotime($date) < strtotime(date('Y-m-d'))) {
        $errors[] = "Tanggal event tidak boleh di masa lalu.";
    }

    // --------------------------------------------------
    // HANDLE UPLOAD GAMBAR (OPSIONAL)
    // --------------------------------------------------
    if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $file_tmp = $_FILES['image']['tmp_name'];
        $file_name = $_FILES['image']['name'];
        $file_size = $_FILES['image']['size'];
        $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        
        $allowed_ext = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        
        if (!in_array($file_ext, $allowed_ext)) {
            $errors[] = "Format gambar tidak valid. Hanya JPG, PNG, GIF, atau WebP.";
        }
        
        if ($file_size > 5 * 1024 * 1024) { // 5MB
            $errors[] = "Ukuran gambar maksimal 5MB.";
        }
        
        if (empty($errors)) {
            $new_filename = uniqid() . '_' . time() . '.' . $file_ext;
            $upload_path = "../uploads/" . $new_filename;
            
            if (move_uploaded_file($file_tmp, $upload_path)) {
                $image = $new_filename;
            } else {
                $errors[] = "Gagal mengupload gambar.";
            }
        }
    }

    // --------------------------------------------------
    // INSERT EVENT KE DATABASE
    // --------------------------------------------------
    if (empty($errors)) {
        $stmt = $conn->prepare("
            INSERT INTO events (
                user_id, title, category, date, time, location, 
                faculty, study_program, organizer, capacity, 
                description, image, status, expired, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', 0, NOW())
        ");

        $stmt->bind_param(
            "isssssssssss",
            $user_id, $title, $category, $date, $time, $location,
            $faculty, $study_program, $organizer, $capacity,
            $description, $image
        );

        if ($stmt->execute()) {
            $success = "Event berhasil dibuat dan menunggu persetujuan admin!";
            
            // Redirect setelah 2 detik
            header("refresh:2;url=my-events.php");
        } else {
            $errors[] = "Terjadi kesalahan: " . $conn->error;
        }
    }
}

// ======================================================
// DATA FAKULTAS & PRODI (UNTUK DROPDOWN)
// ======================================================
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
    <title>Buat Event Baru - Udayana Event</title>
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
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
        color: var(--primary-color);
        margin-bottom: 1rem;
        animation: fadeInDown 0.6s ease;
    }

    .page-header h1 {
        font-size: 2rem;
        color: var(--dark-color);
        margin-bottom: 0.5rem;
        animation: fadeInUp 0.6s ease;
    }

    .page-header p {
        color: var(--gray-color);
        font-size: 1rem;
        animation: fadeInUp 0.6s ease 0.2s both;
    }

    .form-section {
        margin-bottom: 2rem;
        animation: fadeInUp 0.6s ease;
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

    .form-section-title i {
        color: var(--primary-color);
        font-size: 1.3rem;
    }

    .form-row-2 {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 1.5rem;
    }

    /* ===== ENHANCED INPUT STYLING ===== */
    .form-group {
        margin-bottom: 1.5rem;
    }

    .form-group label {
        display: block;
        font-weight: 600;
        color: var(--dark-color);
        margin-bottom: 0.75rem;
        font-size: 0.95rem;
        display: flex;
        align-items: center;
        gap: 0.3rem;
    }

    .form-group input[type="text"],
    .form-group input[type="number"],
    .form-group input[type="date"],
    .form-group input[type="time"],
    .form-group select,
    .form-group textarea {
        width: 100%;
        padding: 0.875rem 1rem;
        border: 2px solid var(--border-color);
        border-radius: 10px;
        font-size: 1rem;
        font-family: inherit;
        transition: all 0.3s ease;
        background: white;
        color: var(--dark-color);
    }

    .form-group input[type="text"]:focus,
    .form-group input[type="number"]:focus,
    .form-group input[type="date"]:focus,
    .form-group input[type="time"]:focus,
    .form-group select:focus,
    .form-group textarea:focus {
        outline: none;
        border-color: var(--primary-color);
        box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.1);
        background: rgba(37, 99, 235, 0.02);
    }

    .form-group input::placeholder,
    .form-group textarea::placeholder {
        color: #9ca3af;
    }

    .form-group select {
        cursor: pointer;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' fill='%236b7280' viewBox='0 0 16 16'%3E%3Cpath d='M7.247 11.14L2.451 5.658C1.885 5.013 2.345 4 3.204 4h9.592a1 1 0 0 1 .753 1.659l-4.796 5.48a1 1 0 0 1-1.506 0z'/%3E%3C/svg%3E");
        background-repeat: no-repeat;
        background-position: right 1rem center;
        background-size: 1rem;
        padding-right: 3rem;
        appearance: none;
    }

    .form-group textarea {
        resize: vertical;
        min-height: 120px;
        line-height: 1.6;
    }

    /* Input dengan ikon */
    .input-with-icon {
        position: relative;
    }

    .input-with-icon i {
        position: absolute;
        left: 1rem;
        top: 50%;
        transform: translateY(-50%);
        color: var(--gray-color);
        font-size: 1rem;
    }

    .input-with-icon input,
    .input-with-icon select {
        padding-left: 3rem;
    }

    /* Required asterisk */
    .required {
        color: var(--danger-color);
        font-weight: bold;
    }

    /* Form hints */
    .form-hint {
        display: block;
        margin-top: 0.5rem;
        font-size: 0.85rem;
        color: var(--gray-color);
        font-style: italic;
    }

    /* ===== IMAGE UPLOAD AREA ===== */
    .image-upload-area {
        border: 2px dashed var(--border-color);
        border-radius: 12px;
        padding: 2rem;
        text-align: center;
        background: var(--light-color);
        transition: var(--transition);
        cursor: pointer;
        position: relative;
        overflow: hidden;
    }

    .image-upload-area::before {
        content: '';
        position: absolute;
        top: 0;
        left: -100%;
        width: 100%;
        height: 100%;
        background: linear-gradient(90deg, transparent, rgba(37, 99, 235, 0.1), transparent);
        transition: left 0.5s ease;
    }

    .image-upload-area:hover::before {
        left: 100%;
    }

    .image-upload-area:hover {
        border-color: var(--primary-color);
        background: rgba(37, 99, 235, 0.05);
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(37, 99, 235, 0.15);
    }

    .image-upload-area.has-image {
        border-color: var(--success-color);
        border-style: solid;
        background: rgba(16, 185, 129, 0.05);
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

    .upload-icon {
        font-size: 3rem;
        color: var(--gray-color);
        margin-bottom: 1rem;
        animation: bounce 2s infinite;
    }

    .image-upload-area.has-image .upload-icon {
        display: none;
    }

    /* ===== ANIMATIONS ===== */
    @keyframes fadeInDown {
        from {
            opacity: 0;
            transform: translateY(-20px);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    @keyframes bounce {

        0%,
        100% {
            transform: translateY(0);
        }

        50% {
            transform: translateY(-10px);
        }
    }

    /* ===== INFO BOX ENHANCED ===== */
    .info-box {
        background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
        border-left: 4px solid var(--info-color);
        padding: 1.25rem;
        border-radius: 10px;
        display: flex;
        align-items: start;
        gap: 0.75rem;
        margin-top: 1rem;
        animation: fadeInUp 0.6s ease;
    }

    .info-box i {
        color: var(--info-color);
        font-size: 1.5rem;
        margin-top: 2px;
    }

    .info-box p {
        margin: 0;
        color: #1e40af;
        font-size: 0.9rem;
        line-height: 1.6;
    }

    /* ===== BUTTON ENHANCEMENTS ===== */
    .btn {
        position: relative;
        overflow: hidden;
    }

    .btn::before {
        content: '';
        position: absolute;
        top: 50%;
        left: 50%;
        width: 0;
        height: 0;
        border-radius: 50%;
        background: rgba(255, 255, 255, 0.3);
        transform: translate(-50%, -50%);
        transition: width 0.6s, height 0.6s;
    }

    .btn:hover::before {
        width: 300px;
        height: 300px;
    }

    .btn i {
        position: relative;
        z-index: 1;
    }

    .btn span {
        position: relative;
        z-index: 1;
    }

    /* ===== RESPONSIVE ===== */
    @media (max-width: 768px) {
        .form-row-2 {
            grid-template-columns: 1fr;
        }

        .create-event-card {
            padding: 1.5rem;
        }

        .page-header h1 {
            font-size: 1.5rem;
        }

        .form-section-title {
            font-size: 1.1rem;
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
                        <!-- <a href="dashboard.php">
                            <i class="fas fa-gauge"></i> Dashboard
                        </a> -->
                        <a href="my-events.php">
                            <i class="fas fa-list"></i> Event Saya
                        </a>
                        <a href="create-event.php">
                            <i class="fas fa-plus"></i> Buat Event
                        </a>
                        <a href="../logout.php">
                            <i class="fas fa-right-from-bracket"></i> Logout
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </nav>

    <!-- Create Event Container -->
    <div class="create-event-container">
        <div class="container">
            <div class="create-event-card">

                <!-- Page Header -->
                <div class="page-header">
                    <i class="fas fa-calendar-plus"></i>
                    <h1>Buat Event Baru</h1>
                    <p>Isi formulir di bawah untuk membuat event kampus</p>
                </div>

                <!-- Error Messages -->
                <?php if (!empty($errors)): ?>
                <div class="alert alert-error">
                    <?php foreach ($errors as $error): ?>
                    <p><i class="fas fa-exclamation-circle"></i> <?= $error ?></p>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <!-- Success Message -->
                <?php if ($success): ?>
                <div class="alert alert-success">
                    <p><i class="fas fa-check-circle"></i> <?= $success ?></p>
                    <p style="margin-top: 0.5rem; font-size: 0.9rem;">Mengalihkan ke halaman Event Saya...</p>
                </div>
                <?php endif; ?>

                <!-- Create Event Form -->
                <form method="POST" enctype="multipart/form-data">

                    <!-- Section: Informasi Dasar -->
                    <div class="form-section">
                        <h3 class="form-section-title">
                            <i class="fas fa-info-circle"></i>
                            Informasi Dasar Event
                        </h3>

                        <div class="form-group">
                            <label for="title">Judul Event <span class="required">*</span></label>
                            <input type="text" id="title" name="title" required
                                placeholder="Contoh: Seminar Teknologi AI 2025"
                                value="<?= isset($_POST['title']) ? htmlspecialchars($_POST['title']) : '' ?>">
                        </div>

                        <div class="form-row-2">
                            <div class="form-group">
                                <label for="category">Kategori <span class="required">*</span></label>
                                <select id="category" name="category" required>
                                    <option value="">Pilih Kategori</option>
                                    <option value="seminar"
                                        <?= (isset($_POST['category']) && $_POST['category'] === 'seminar') ? 'selected' : '' ?>>
                                        Seminar</option>
                                    <option value="workshop"
                                        <?= (isset($_POST['category']) && $_POST['category'] === 'workshop') ? 'selected' : '' ?>>
                                        Workshop</option>
                                    <option value="kompetisi"
                                        <?= (isset($_POST['category']) && $_POST['category'] === 'kompetisi') ? 'selected' : '' ?>>
                                        Kompetisi</option>
                                    <option value="festival"
                                        <?= (isset($_POST['category']) && $_POST['category'] === 'festival') ? 'selected' : '' ?>>
                                        Festival</option>
                                    <option value="olahraga"
                                        <?= (isset($_POST['category']) && $_POST['category'] === 'olahraga') ? 'selected' : '' ?>>
                                        Olahraga</option>
                                    <option value="seni"
                                        <?= (isset($_POST['category']) && $_POST['category'] === 'seni') ? 'selected' : '' ?>>
                                        Seni & Budaya</option>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="capacity">Kapasitas Peserta <span class="required">*</span></label>
                                <input type="number" id="capacity" name="capacity" required min="1"
                                    placeholder="Contoh: 100"
                                    value="<?= isset($_POST['capacity']) ? htmlspecialchars($_POST['capacity']) : '' ?>">
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="description">Deskripsi Event <span class="required">*</span></label>
                            <textarea id="description" name="description" required rows="5"
                                placeholder="Jelaskan detail event, agenda, dan informasi penting lainnya..."><?= isset($_POST['description']) ? htmlspecialchars($_POST['description']) : '' ?></textarea>
                        </div>
                    </div>

                    <!-- Section: Waktu & Lokasi -->
                    <div class="form-section">
                        <h3 class="form-section-title">
                            <i class="fas fa-clock"></i>
                            Waktu & Lokasi
                        </h3>

                        <div class="form-row-2">
                            <div class="form-group">
                                <label for="date">Tanggal <span class="required">*</span></label>
                                <input type="date" id="date" name="date" required min="<?= date('Y-m-d') ?>"
                                    value="<?= isset($_POST['date']) ? htmlspecialchars($_POST['date']) : '' ?>">
                            </div>

                            <div class="form-group">
                                <label for="time">Waktu <span class="required">*</span></label>
                                <input type="time" id="time" name="time" required
                                    value="<?= isset($_POST['time']) ? htmlspecialchars($_POST['time']) : '' ?>">
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="location">Lokasi <span class="required">*</span></label>
                            <input type="text" id="location" name="location" required
                                placeholder="Contoh: Auditorium Kampus Bukit Jimbaran"
                                value="<?= isset($_POST['location']) ? htmlspecialchars($_POST['location']) : '' ?>">
                        </div>
                    </div>

                    <!-- Section: Penyelenggara -->
                    <div class="form-section">
                        <h3 class="form-section-title">
                            <i class="fas fa-users"></i>
                            Informasi Penyelenggara
                        </h3>

                        <div class="form-group">
                            <label for="organizer">Nama Penyelenggara <span class="required">*</span></label>
                            <input type="text" id="organizer" name="organizer" required
                                placeholder="Contoh: HMTI Udayana"
                                value="<?= isset($_POST['organizer']) ? htmlspecialchars($_POST['organizer']) : '' ?>">
                        </div>

                        <div class="form-row-2">
                            <div class="form-group">
                                <label for="faculty">Fakultas</label>
                                <select id="faculty" name="faculty">
                                    <option value="">Pilih Fakultas (Opsional)</option>
                                    <?php foreach (array_keys($faculties) as $faculty): ?>
                                    <option value="<?= $faculty ?>"
                                        <?= (isset($_POST['faculty']) && $_POST['faculty'] === $faculty) ? 'selected' : '' ?>>
                                        <?= $faculty ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="study_program">Program Studi</label>
                                <select id="study_program" name="study_program">
                                    <option value="">Pilih Fakultas Terlebih Dahulu</option>
                                </select>
                                <small class="form-hint">Pilih fakultas terlebih dahulu</small>
                            </div>
                        </div>
                    </div>

                    <!-- Section: Upload Gambar -->
                    <div class="form-section">
                        <h3 class="form-section-title">
                            <i class="fas fa-image"></i>
                            Gambar Event (Opsional)
                        </h3>

                        <div class="form-group">
                            <label class="image-upload-area" for="image" id="uploadArea">
                                <i class="fas fa-cloud-upload-alt upload-icon"></i>
                                <div id="uploadText">
                                    <p style="font-weight: 600; margin-bottom: 0.5rem;">Klik untuk upload gambar</p>
                                    <p style="font-size: 0.85rem; color: var(--gray-color);">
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

                    <!-- Info Box -->
                    <div class="info-box">
                        <i class="fas fa-info-circle"></i>
                        <p>
                            Event yang Anda buat akan ditinjau oleh admin terlebih dahulu.
                            Anda akan menerima notifikasi setelah event disetujui atau ditolak.
                        </p>
                    </div>

                    <!-- Action Buttons -->
                    <div style="display: flex; gap: 1rem; margin-top: 2rem;">
                        <a href="my-events.php" class="btn btn-outline" style="flex: 1;">
                            <i class="fas fa-arrow-left"></i> Batal
                        </a>
                        <button type="submit" class="btn btn-primary" style="flex: 2;">
                            <i class="fas fa-paper-plane"></i> Kirim untuk Ditinjau
                        </button>
                    </div>

                </form>
            </div>
        </div>
    </div>

    <!-- Footer -->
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
    // Fakultas & Prodi Data
    const facultyData = <?= json_encode($faculties) ?>;

    // Handle Fakultas Change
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