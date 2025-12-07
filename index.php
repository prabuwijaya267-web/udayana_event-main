<?php
session_start();
include "config/db_connection.php";

/**
 * Fungsi untuk menandai event yang sudah lewat sebagai expired
 */
function updateExpiredEvents($conn) {
    $sql = "SELECT id, date FROM events WHERE status='approved' AND expired = 0";
    $result = $conn->query($sql);

    if ($result && $result->num_rows > 0) {
        $today = date('Y-m-d');

        while ($row = $result->fetch_assoc()) {
            $eventDate = $row['date'];

            if ($eventDate < $today) {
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

$sql = "SELECT * FROM events
        WHERE status = 'approved'
          AND expired = 0";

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
$result = $stmt->get_result();   // ← pakai $result ini di bagian HTML

// ========== LINK DASHBOARD ==========
$dashboardLink = "user/dashboard.php";
if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
    $dashboardLink = "admin/dashboard.php";
}

// Untuk tombol hero "Buat Event"
$createEventUrl = isset($_SESSION['logged_in']) && $_SESSION['logged_in']
    ? $dashboardLink          // sudah login → ke dashboard
    : 'login.php';            // belum login → ke login

?>


<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Udayana Event - Portal Event Universitas Udayana</title>
    <link rel="stylesheet" href="css/style.css" />
    <link rel="stylesheet" href="css/style2.css" />
    <link rel="stylesheet" href="/css/navbar.css" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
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
                        <a href="user/create_event.php">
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
                    <!-- <a href="#events" class="btn btn-primary">Lihat Event</a> -->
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
                    <img src="<?= $image ?>" alt="<?= $row['title'] ?>">
                </div>

                <div class="event-info">

                    <h3 class="event-title"><?= $row['title'] ?></h3>

                    <div class="event-meta">
                        <p><i class="fas fa-calendar"></i> <?= date("d M Y", strtotime($row['date'])) ?></p>
                        <p><i class="fas fa-clock"></i> <?= $row['time'] ?></p>
                        <p><i class="fas fa-map-marker-alt"></i> <?= $row['location'] ?></p>
                    </div>

                    <span class="badge badge-<?= strtolower($row['category']) ?>">
                        <?= ($row['category']) ?>
                    </span>

                    <div class="event-footer">
                        <button class="btn btn-primary" onclick="viewEvent(<?= $row['id'] ?>)">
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

        $conn->close();
        ?>

        </div>
    </section>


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

</body>

</html>