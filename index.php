<?php
session_start();
include "config/db_connection.php";

/**
 * Fungsi untuk menandai event yang sudah lewat sebagai expired
 * Mengecek tanggal DAN waktu event
 */
function updateExpiredEvents($conn) {
    $sql = "SELECT id, date, time FROM events WHERE status='approved' AND expired = 0";
    $result = $conn->query($sql);

    if ($result && $result->num_rows > 0) {
        $currentDateTime = date('Y-m-d H:i:s');

        while ($row = $result->fetch_assoc()) {
            $eventDate = $row['date'];
            $eventTime = $row['time'];
            
            // Gabungkan tanggal dan waktu event
            $eventDateTime = $eventDate . ' ' . $eventTime . ':00';
            
            // Bandingkan dengan waktu sekarang
            if ($eventDateTime < $currentDateTime) {
                $id = (int)$row['id'];
                $conn->query("UPDATE events SET expired = 1 WHERE id = $id");
            }
        }
    }
}

// Panggil fungsi setelah koneksi
updateExpiredEvents($conn);

// ================== FILTER SEARCH & CATEGORY ==================
$search   = isset($_GET['search'])   ? trim($_GET['search'])   : '';
$category = isset($_GET['category']) ? trim($_GET['category']) : '';

// Query dengan pengecekan expired berdasarkan tanggal DAN waktu
$sql = "SELECT * FROM events
        WHERE status = 'approved'
          AND expired = 0
          AND CONCAT(date, ' ', time, ':00') > NOW()";

// Filter kategori
if ($category !== '' && $category !== 'all') {
    $sql .= " AND category = ?";
}

// Filter search
if ($search !== '') {
    $sql .= " AND (title         LIKE ?
               OR  faculty       LIKE ?
               OR  study_program LIKE ?
               OR  organizer     LIKE ?)";
}

$sql .= " ORDER BY date ASC, time ASC";

$stmt = $conn->prepare($sql);

// Binding parameter
$params = [];
$types  = '';

if ($category !== '' && $category !== 'all') {
    $types   .= 's';
    $params[] = $category;
}

if ($search !== '') {
    $like = "%{$search}%";
    $types   .= 'ssss';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

// Simpan semua event dalam array untuk JavaScript
$events_data = [];
while ($row = $result->fetch_assoc()) {
    $events_data[] = $row;
}

// Reset pointer result untuk loop tampilan
$stmt->execute();
$result = $stmt->get_result();

// ========== LINK DASHBOARD ==========
$dashboardLink = "user/dashboard.php";
if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
    $dashboardLink = "admin/dashboard.php";
}

// Untuk tombol hero "Buat Event"
$createEventUrl = isset($_SESSION['logged_in']) && $_SESSION['logged_in']
    ? $dashboardLink
    : 'login.php';

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Udayana Event - Portal Event Universitas Udayana</title>
    <link rel="stylesheet" href="css/style.css" />
    <link rel="stylesheet" href="css/style2.css" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
    
    <style>
        /* Modal Styles */
        .event-modal {
            display: none;
            position: fixed;
            z-index: 9999;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            overflow: auto;
            background-color: rgba(0, 0, 0, 0.6);
            animation: fadeIn 0.3s ease;
        }

        .event-modal.active {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .modal-content {
            background-color: #fff;
            border-radius: 16px;
            max-width: 900px;
            width: 100%;
            max-height: 90vh;
            overflow-y: auto;
            position: relative;
            animation: slideUp 0.4s ease;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.3);
        }

        .modal-header {
            position: sticky;
            top: 0;
            background: linear-gradient(135deg, #2563eb, #1e40af);
            color: white;
            padding: 1.5rem 2rem;
            border-radius: 16px 16px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            z-index: 10;
        }

        .modal-header h2 {
            margin: 0;
            font-size: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .modal-close {
            background: rgba(255, 255, 255, 0.2);
            border: none;
            color: white;
            font-size: 1.5rem;
            cursor: pointer;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s ease;
        }

        .modal-close:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: rotate(90deg);
        }

        .modal-body {
            padding: 2rem;
        }

        .modal-image {
            width: 100%;
            height: 400px;
            object-fit: cover;
            border-radius: 12px;
            margin-bottom: 2rem;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
        }

        .event-detail-section {
            margin-bottom: 2rem;
        }

        .event-detail-section h3 {
            font-size: 1.3rem;
            color: #1f2937;
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid #e5e7eb;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .detail-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-top: 1rem;
        }

        .detail-item {
            display: flex;
            align-items: start;
            gap: 1rem;
            padding: 1rem;
            background: #f9fafb;
            border-radius: 10px;
            transition: all 0.3s ease;
        }

        .detail-item:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }

        .detail-icon {
            width: 40px;
            height: 40px;
            background: #2563eb;
            color: white;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            flex-shrink: 0;
        }

        .detail-info {
            flex: 1;
        }

        .detail-label {
            font-size: 0.85rem;
            color: #6b7280;
            margin-bottom: 0.25rem;
            font-weight: 500;
        }

        .detail-value {
            font-size: 1rem;
            color: #1f2937;
            font-weight: 600;
        }

        .event-description-box {
            background: #f9fafb;
            padding: 1.5rem;
            border-radius: 10px;
            line-height: 1.8;
            color: #1f2937;
        }

        .modal-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: 600;
            text-transform: capitalize;
            margin-bottom: 1rem;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
            }
            to {
                opacity: 1;
            }
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(50px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @media (max-width: 768px) {
            .modal-content {
                margin: 10px;
            }

            .modal-body {
                padding: 1.5rem;
            }

            .modal-image {
                height: 250px;
            }

            .detail-grid {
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
                <a href="#">Home</a>
                <a href="#events">Events</a>
                <a href="#about">Tentang</a>

                <?php if (!isset($_SESSION['logged_in'])): ?>

                <!-- USER BELUM LOGIN -->
                <a href="login.php" class="btn-login">Login</a>
                <a href="register.php" class="btn-register">Register</a>

                <?php else: ?>

                <!-- USER SUDAH LOGIN → TAMPILKAN USER MENU -->
                <div class="user-dropdown">
                    <button class="user-btn">
                        <i class="fas fa-user-circle"></i>
                        <?= htmlspecialchars($_SESSION['username']) ?>
                        <i class="fas fa-chevron-down"></i>
                    </button>

                    <div class="dropdown-menu">
                        <a href="<?php echo $dashboardLink; ?>">
                            <i class="fas fa-gauge"></i> Dashboard
                        </a>
                        <a href="user/my-events.php">
                            <i class="fas fa-list"></i> Event Saya
                        </a>
                        <a href="user/create-event.php">
                            <i class="fas fa-plus"></i> Buat Event
                        </a>
                        <a href="logout.php">
                            <i class="fas fa-right-from-bracket"></i> Logout
                        </a>
                    </div>
                </div>

                <?php endif; ?>
            </div>
        </div>
    </nav>

    <!-- Hero Section -->
    <section class="hero">
        <div class="container">
            <div class="hero-content">
                <h1>Jelajahi Event Kampus Terbaik</h1>
                <p>Portal informasi lengkap untuk semua kegiatan dan acara di Universitas Udayana</p>
                <div class="hero-buttons">
                    <a href="<?php echo $createEventUrl; ?>" class="btn btn-outline">
                        Buat Event
                    </a>
                </div>
            </div>
        </div>
    </section>

    <!-- Search & Filter Section -->
    <section class="search-section" id="events">
        <div class="container">
            <!-- Search -->
            <form method="get" class="search-bar">
                <i class="fas fa-search"></i>
                <input
                    type="text"
                    id="searchInput"
                    name="search"
                    placeholder="Cari event / Fakultas..."
                    value="<?php echo htmlspecialchars($search ?? ''); ?>" />
            </form>

            <!-- Helper untuk bikin URL kategori -->
            <?php
            if (!function_exists('buildCategoryUrl')) {
                function buildCategoryUrl($cat, $search) {
                    $q = [];
                    if ($cat !== '' && $cat !== 'all') $q['category'] = $cat;
                    if ($search !== '')               $q['search']   = $search;
                    return 'index.php' . (!empty($q) ? ('?' . http_build_query($q)) : '');
                }
            }
            ?>

            <!-- Filter buttons -->
            <div class="filter-buttons">
                <a href="<?php echo buildCategoryUrl('all', $search ?? ''); ?>"
                   class="filter-btn <?php echo (empty($category) || $category==='all') ? 'active' : ''; ?>"
                   data-category="all">Semua</a>

                <a href="<?php echo buildCategoryUrl('seminar', $search ?? ''); ?>"
                   class="filter-btn <?php echo ($category==='seminar') ? 'active' : ''; ?>"
                   data-category="seminar">Seminar</a>

                <a href="<?php echo buildCategoryUrl('workshop', $search ?? ''); ?>"
                   class="filter-btn <?php echo ($category==='workshop') ? 'active' : ''; ?>"
                   data-category="workshop">Workshop</a>

                <a href="<?php echo buildCategoryUrl('kompetisi', $search ?? ''); ?>"
                   class="filter-btn <?php echo ($category==='kompetisi') ? 'active' : ''; ?>"
                   data-category="kompetisi">Kompetisi</a>

                <a href="<?php echo buildCategoryUrl('festival', $search ?? ''); ?>"
                   class="filter-btn <?php echo ($category==='festival') ? 'active' : ''; ?>"
                   data-category="festival">Festival</a>

                <a href="<?php echo buildCategoryUrl('olahraga', $search ?? ''); ?>"
                   class="filter-btn <?php echo ($category==='olahraga') ? 'active' : ''; ?>"
                   data-category="olahraga">Olahraga</a>

                <a href="<?php echo buildCategoryUrl('seni', $search ?? ''); ?>"
                   class="filter-btn <?php echo ($category==='seni') ? 'active' : ''; ?>"
                   data-category="seni">Seni</a>
            </div>
        </div>
    </section>

    <!-- Events Grid -->
    <section class="events-section">
        <div class="container event-grid">

            <?php 
            if ($result->num_rows > 0):
                while ($row = $result->fetch_assoc()):
                    $image = !empty($row['image']) 
                        ? "uploads/" . $row['image'] 
                        : "assets/default-event.jpg";
            ?>

            <div class="event-card">
                <div class="event-image">
                    <img src="<?= $image ?>" alt="<?= htmlspecialchars($row['title']) ?>">
                </div>

                <div class="event-info">
                    <h3 class="event-title"><?= htmlspecialchars($row['title']) ?></h3>

                    <div class="event-meta">
                        <p><i class="fas fa-calendar"></i> <?= date("d M Y", strtotime($row['date'])) ?></p>
                        <p><i class="fas fa-clock"></i> <?= htmlspecialchars($row['time']) ?></p>
                        <p><i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($row['location']) ?></p>
                    </div>

                    <span class="badge badge-<?= strtolower($row['category']) ?>">
                        <?= htmlspecialchars($row['category']) ?>
                    </span>

                    <div class="event-footer">
                        <button class="btn btn-primary" onclick="viewEventDetail(<?= $row['id'] ?>)">
                            Detail Event
                        </button>
                    </div>
                </div>
            </div>

            <?php 
                endwhile;
            else:
                echo "<p class='no-event'>Belum ada event.</p>";
            endif;
            ?>

        </div>
    </section>

    <!-- Modal Detail Event -->
    <div id="eventModal" class="event-modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2><i class="fas fa-info-circle"></i> Detail Event</h2>
                <button class="modal-close" onclick="closeModal()">&times;</button>
            </div>
            <div class="modal-body" id="modalBody">
                <!-- Content will be loaded here -->
            </div>
        </div>
    </div>

    <!-- About Section -->
    <section class="about-section" id="about">
        <div class="container">
            <h2>Tentang Udayana Event</h2>
            <div class="about-grid">
                <div class="about-card">
                    <i class="fas fa-users"></i>
                    <h3>Komunitas Aktif</h3>
                    <p>Ribuan mahasiswa dan organisasi aktif menggunakan platform ini</p>
                </div>
                <div class="about-card">
                    <i class="fas fa-check-circle"></i>
                    <h3>Terverifikasi</h3>
                    <p>Semua event diverifikasi oleh admin untuk memastikan kualitas</p>
                </div>
                <div class="about-card">
                    <i class="fas fa-calendar-check"></i>
                    <h3>Update Real-time</h3>
                    <p>Informasi event selalu update dan akurat</p>
                </div>
            </div>
        </div>
    </section>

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
                    <a href="#events">Events</a>
                    <a href="#about">Tentang</a>
                    <a href="login.php">Login</a>
                    <a href="register.php">Register</a>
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
        // Data event dari PHP
        const eventsData = <?php echo json_encode($events_data); ?>;

        // Function to view event detail
        function viewEventDetail(eventId) {
            const modal = document.getElementById('eventModal');
            const modalBody = document.getElementById('modalBody');
            
            // Find event by ID
            const event = eventsData.find(e => e.id == eventId);
            
            if (event) {
                displayEventDetail(event);
                modal.classList.add('active');
                document.body.style.overflow = 'hidden'; // Prevent body scroll
            } else {
                alert('Event tidak ditemukan');
            }
        }

        // Function to display event detail
        function displayEventDetail(event) {
            const modalBody = document.getElementById('modalBody');
            const imageSrc = event.image ? 'uploads/' + event.image : 'assets/default-event.jpg';
            
            // Badge colors
            const badgeClass = 'badge-' + (event.category || 'other').toLowerCase();
            
            // Safely get values with defaults
            const title = escapeHtml(event.title || 'Tanpa Judul');
            const category = escapeHtml(event.category || 'Lainnya');
            const date = event.date ? formatDate(event.date) : 'Tanggal belum ditentukan';
            const time = escapeHtml(event.time || '-');
            const location = escapeHtml(event.location || '-');
            const capacity = escapeHtml(event.capacity || '0');
            const organizer = escapeHtml(event.organizer || '-');
            const faculty = event.faculty && event.faculty.trim() !== '' ? escapeHtml(event.faculty) : null;
            const studyProgram = event.study_program && event.study_program.trim() !== '' ? escapeHtml(event.study_program) : null;
            const description = escapeHtml(event.description || 'Tidak ada deskripsi').replace(/\n/g, '<br>');
            
            modalBody.innerHTML = `
                <img src="${imageSrc}" alt="${title}" class="modal-image" onerror="this.src='assets/default-event.jpg'">
                
                <div class="event-detail-section">
                    <h3><i class="fas fa-calendar-alt"></i> ${title}</h3>
                    <span class="modal-badge ${badgeClass}">
                        ${category}
                    </span>
                </div>

                <div class="event-detail-section">
                    <h3><i class="fas fa-info-circle"></i> Informasi Event</h3>
                    <div class="detail-grid">
                        <div class="detail-item">
                            <div class="detail-icon">
                                <i class="fas fa-calendar"></i>
                            </div>
                            <div class="detail-info">
                                <div class="detail-label">Tanggal</div>
                                <div class="detail-value">${date}</div>
                            </div>
                        </div>
                        
                        <div class="detail-item">
                            <div class="detail-icon">
                                <i class="fas fa-clock"></i>
                            </div>
                            <div class="detail-info">
                                <div class="detail-label">Waktu</div>
                                <div class="detail-value">${time}</div>
                            </div>
                        </div>
                        
                        <div class="detail-item">
                            <div class="detail-icon">
                                <i class="fas fa-map-marker-alt"></i>
                            </div>
                            <div class="detail-info">
                                <div class="detail-label">Lokasi</div>
                                <div class="detail-value">${location}</div>
                            </div>
                        </div>
                        
                        <div class="detail-item">
                            <div class="detail-icon">
                                <i class="fas fa-users"></i>
                            </div>
                            <div class="detail-info">
                                <div class="detail-label">Kapasitas</div>
                                <div class="detail-value">${capacity} Orang</div>
                            </div>
                        </div>
                        
                        <div class="detail-item">
                            <div class="detail-icon">
                                <i class="fas fa-user"></i>
                            </div>
                            <div class="detail-info">
                                <div class="detail-label">Penyelenggara</div>
                                <div class="detail-value">${organizer}</div>
                            </div>
                        </div>
                        
                        ${faculty ? `
                        <div class="detail-item">
                            <div class="detail-icon">
                                <i class="fas fa-building"></i>
                            </div>
                            <div class="detail-info">
                                <div class="detail-label">Fakultas</div>
                                <div class="detail-value">${faculty}</div>
                            </div>
                        </div>
                        ` : ''}
                        
                        ${studyProgram ? `
                        <div class="detail-item">
                            <div class="detail-icon">
                                <i class="fas fa-graduation-cap"></i>
                            </div>
                            <div class="detail-info">
                                <div class="detail-label">Program Studi</div>
                                <div class="detail-value">${studyProgram}</div>
                            </div>
                        </div>
                        ` : ''}
                    </div>
                </div>

                <div class="event-detail-section">
                    <h3><i class="fas fa-align-left"></i> Deskripsi</h3>
                    <div class="event-description-box">
                        ${description}
                    </div>
                </div>
            `;
        }

        // Function to close modal
        function closeModal() {
            const modal = document.getElementById('eventModal');
            modal.classList.remove('active');
            document.body.style.overflow = ''; // Restore body scroll
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('eventModal');
            if (event.target === modal) {
                closeModal();
            }
        }

        // Close modal with Escape key
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                closeModal();
            }
        });

        // Format date function
        function formatDate(dateString) {
            if (!dateString) return 'Tanggal belum ditentukan';
            
            try {
                const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
                const date = new Date(dateString);
                
                if (isNaN(date.getTime())) {
                    return dateString; // Return original if invalid
                }
                
                return `${date.getDate()} ${months[date.getMonth()]} ${date.getFullYear()}`;
            } catch (e) {
                return dateString;
            }
        }

        // Escape HTML to prevent XSS
        function escapeHtml(text) {
            if (!text) return '';
            if (typeof text !== 'string') {
                text = String(text);
            }
            const map = {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            };
            return text.replace(/[&<>"']/g, m => map[m]);
        }
    </script>

</body>

</html>

<?php
$conn->close();
?>