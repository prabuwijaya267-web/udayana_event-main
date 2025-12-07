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

// Update expired events untuk user ini
$updateExpiredSql = "UPDATE events 
                     SET expired = 1 
                     WHERE user_id = ? 
                     AND expired = 0 
                     AND CONCAT(date, ' ', time, ':00') < NOW()";
$stmtUpdate = $conn->prepare($updateExpiredSql);
$stmtUpdate->bind_param("i", $user_id);
$stmtUpdate->execute();

// ======================================================
// AMBIL STATISTIK EVENT USER
// ======================================================
$stats = [
    'total' => 0,
    'pending' => 0,
    'approved' => 0,
    'rejected' => 0
];

// Total Event
$sqlTotal = "SELECT COUNT(*) as total FROM events WHERE user_id = ?";
$stmtTotal = $conn->prepare($sqlTotal);
$stmtTotal->bind_param("i", $user_id);
$stmtTotal->execute();
$resultTotal = $stmtTotal->get_result();
$stats['total'] = $resultTotal->fetch_assoc()['total'];

// Pending Events
$sqlPending = "SELECT COUNT(*) as pending FROM events WHERE user_id = ? AND status = 'pending'";
$stmtPending = $conn->prepare($sqlPending);
$stmtPending->bind_param("i", $user_id);
$stmtPending->execute();
$resultPending = $stmtPending->get_result();
$stats['pending'] = $resultPending->fetch_assoc()['pending'];

// Approved Events
$sqlApproved = "SELECT COUNT(*) as approved FROM events WHERE user_id = ? AND status = 'approved'";
$stmtApproved = $conn->prepare($sqlApproved);
$stmtApproved->bind_param("i", $user_id);
$stmtApproved->execute();
$resultApproved = $stmtApproved->get_result();
$stats['approved'] = $resultApproved->fetch_assoc()['approved'];

// Rejected Events
$sqlRejected = "SELECT COUNT(*) as rejected FROM events WHERE user_id = ? AND status = 'rejected'";
$stmtRejected = $conn->prepare($sqlRejected);
$stmtRejected->bind_param("i", $user_id);
$stmtRejected->execute();
$resultRejected = $stmtRejected->get_result();
$stats['rejected'] = $resultRejected->fetch_assoc()['rejected'];

// ======================================================
// AMBIL EVENT TERBARU SAYA (5 EVENT TERAKHIR)
// ======================================================
$sqlMyEvents = "SELECT * FROM events 
                WHERE user_id = ? 
                ORDER BY created_at DESC 
                LIMIT 5";
$stmtMyEvents = $conn->prepare($sqlMyEvents);
$stmtMyEvents->bind_param("i", $user_id);
$stmtMyEvents->execute();
$myEvents = $stmtMyEvents->get_result();

// Simpan data my events untuk JavaScript
$myEventsData = [];
$stmtMyEvents->execute();
$tempResult = $stmtMyEvents->get_result();
while ($row = $tempResult->fetch_assoc()) {
    $myEventsData[] = $row;
}

// ======================================================
// AMBIL EVENT MENDATANG (PUBLIC - APPROVED & NOT EXPIRED)
// ======================================================
$sqlUpcoming = "SELECT * FROM events 
                WHERE status = 'approved' 
                AND expired = 0 
                AND CONCAT(date, ' ', time, ':00') > NOW()
                ORDER BY date ASC 
                LIMIT 6";
$resultUpcoming = $conn->query($sqlUpcoming);

// Simpan data upcoming events untuk JavaScript
$upcomingEventsData = [];
while ($row = $resultUpcoming->fetch_assoc()) {
    $upcomingEventsData[] = $row;
}

// Reset untuk tampilan
$resultUpcoming = $conn->query($sqlUpcoming);

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard User - Udayana Event</title>
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        /* Style khusus untuk event expired */
        .event-card.expired {
            opacity: 0.7;
            position: relative;
            border: 2px solid #f59e0b;
            background: linear-gradient(to bottom, #fff 0%, #fef3c7 100%);
        }

        .event-card.expired::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: repeating-linear-gradient(
                45deg,
                transparent,
                transparent 10px,
                rgba(245, 158, 11, 0.05) 10px,
                rgba(245, 158, 11, 0.05) 20px
            );
            pointer-events: none;
            border-radius: 10px;
        }

        .event-card.expired .event-title {
            color: #92400e;
        }

        .event-card.expired .event-image {
            filter: grayscale(50%);
        }

        .expired-overlay {
            position: absolute;
            top: 1rem;
            right: 1rem;
            background: linear-gradient(135deg, #f59e0b, #d97706);
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-weight: bold;
            font-size: 0.85rem;
            box-shadow: 0 4px 12px rgba(245, 158, 11, 0.4);
            z-index: 10;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            animation: pulse 2s ease-in-out infinite;
        }

        @keyframes pulse {
            0%, 100% {
                transform: scale(1);
            }
            50% {
                transform: scale(1.05);
            }
        }

        .expired-banner {
            background: linear-gradient(135deg, #fef3c7, #fde68a);
            border-left: 4px solid #f59e0b;
            padding: 1rem 1.5rem;
            border-radius: 8px;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 1rem;
            animation: slideInLeft 0.5s ease;
        }

        .expired-banner i {
            font-size: 1.5rem;
            color: #d97706;
        }

        .expired-banner .banner-content {
            flex: 1;
        }

        .expired-banner .banner-title {
            font-weight: 600;
            color: #92400e;
            margin-bottom: 0.25rem;
        }

        .expired-banner .banner-text {
            font-size: 0.9rem;
            color: #b45309;
            margin: 0;
        }

        @keyframes slideInLeft {
            from {
                opacity: 0;
                transform: translateX(-20px);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }

        /* Status badge untuk expired */
        .status-expired {
            background: linear-gradient(135deg, #fef3c7, #fde68a);
            color: #92400e;
            border: 1px solid #fbbf24;
        }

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
                <a href="../index.php">Home</a>
                <a href="../index.php#events">Events</a>
                <a href="../index.php#about">Tentang</a>

                <!-- USER SUDAH LOGIN → TAMPILKAN USER MENU -->
                <div class="user-dropdown">
                    <button class="user-btn">
                        <i class="fas fa-user-circle"></i>
                        <?= htmlspecialchars($username) ?>
                        <i class="fas fa-chevron-down"></i>
                    </button>

                    <div class="dropdown-menu">
                        <a href="dashboard.php">
                            <i class="fas fa-gauge"></i> Dashboard
                        </a>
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

    <!-- Dashboard Content -->
    <div class="dashboard-container">
        <div class="container">
            <!-- Welcome Section -->
            <div class="welcome-section">
                <div class="welcome-content">
                    <h1>Selamat Datang, <?= htmlspecialchars($username) ?>! 👋</h1>
                    <p>Kelola event Anda dan jelajahi event kampus lainnya</p>
                </div>
                <a href="create-event.php" class="btn btn-primary">
                    <i class="fas fa-plus"></i> Buat Event Baru
                </a>
            </div>

            <!-- Stats Cards -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon blue">
                        <i class="fas fa-calendar-check"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?= $stats['total'] ?></h3>
                        <p>Total Event</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon yellow">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?= $stats['pending'] ?></h3>
                        <p>Menunggu Approve</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon green">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?= $stats['approved'] ?></h3>
                        <p>Disetujui</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon red">
                        <i class="fas fa-times-circle"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?= $stats['rejected'] ?></h3>
                        <p>Ditolak</p>
                    </div>
                </div>
            </div>

            <!-- Recent Events -->
            <div class="dashboard-section">
                <div class="section-header">
                    <h2><i class="fas fa-calendar"></i> Event Terbaru Saya</h2>
                    <a href="my-events.php" class="btn btn-outline-sm">Lihat Semua</a>
                </div>

                <div class="event-grid">
                    <?php if ($myEvents->num_rows > 0): ?>
                    <?php 
                    $myEvents->data_seek(0); // Reset pointer
                    while ($event = $myEvents->fetch_assoc()): ?>
                    <?php 
                        $image = !empty($event['image']) ? "../uploads/" . $event['image'] : "../assets/default-event.jpg";
                        
                        // Cek apakah event expired
                        $is_expired = ($event['expired'] == 1);
                        
                        // Status badge
                        $statusClass = '';
                        $statusIcon = '';
                        $statusText = '';
                        
                        if ($is_expired) {
                            $statusClass = 'status-expired';
                            $statusIcon = 'fa-clock';
                            $statusText = 'Expired';
                        } else {
                            switch($event['status']) {
                                case 'pending':
                                    $statusClass = 'status-pending';
                                    $statusIcon = 'fa-clock';
                                    $statusText = 'Menunggu';
                                    break;
                                case 'approved':
                                    $statusClass = 'status-approved';
                                    $statusIcon = 'fa-check-circle';
                                    $statusText = 'Disetujui';
                                    break;
                                case 'rejected':
                                    $statusClass = 'status-rejected';
                                    $statusIcon = 'fa-times-circle';
                                    $statusText = 'Ditolak';
                                    break;
                            }
                        }
                    ?>

                    <div class="event-card <?= $is_expired ? 'expired' : '' ?>">
                        <?php if ($is_expired): ?>
                        <div class="expired-overlay">
                            <i class="fas fa-history"></i>
                            <span>EVENT EXPIRED</span>
                        </div>
                        <?php endif; ?>
                        
                        <div class="event-image">
                            <img src="<?= $image ?>" alt="<?= htmlspecialchars($event['title']) ?>">
                        </div>

                        <div class="event-info">
                            <h3 class="event-title"><?= htmlspecialchars($event['title']) ?></h3>

                            <?php if ($is_expired): ?>
                            <div class="expired-banner">
                                <i class="fas fa-exclamation-triangle"></i>
                                <div class="banner-content">
                                    <div class="banner-title">Event Sudah Berakhir</div>
                                    <p class="banner-text">Event ini telah melewati tanggal dan waktunya</p>
                                </div>
                            </div>
                            <?php endif; ?>

                            <div class="event-meta">
                                <p><i class="fas fa-calendar"></i> <?= date("d M Y", strtotime($event['date'])) ?></p>
                                <p><i class="fas fa-clock"></i> <?= $event['time'] ?></p>
                                <p><i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($event['location']) ?></p>
                            </div>

                            <span class="badge badge-<?= strtolower($event['category']) ?>">
                                <?= htmlspecialchars($event['category']) ?>
                            </span>

                            <span class="status-badge <?= $statusClass ?>">
                                <i class="fas <?= $statusIcon ?>"></i>
                                <?= $statusText ?>
                            </span>

                            <div class="event-footer">
                                <button class="btn btn-primary" onclick="viewEventDetail(<?= $event['id'] ?>)">
                                    Detail Event
                                </button>
                            </div>
                        </div>
                    </div>

                    <?php endwhile; ?>
                    <?php else: ?>
                    <div class="loading">
                        <i class="fas fa-calendar-times"></i>
                        <p>Belum ada event yang dibuat</p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Upcoming Events (Public) -->
            <div class="dashboard-section">
                <div class="section-header">
                    <h2><i class="fas fa-fire"></i> Event Mendatang</h2>
                    <a href="../index.php#events" class="btn btn-outline-sm">Lihat Semua</a>
                </div>

                <div class="event-grid">
                    <?php if ($resultUpcoming->num_rows > 0): ?>
                    <?php while ($event = $resultUpcoming->fetch_assoc()): ?>
                    <?php 
                        $image = !empty($event['image']) ? "../uploads/" . $event['image'] : "../assets/default-event.jpg";
                    ?>

                    <div class="event-card">
                        <div class="event-image">
                            <img src="<?= $image ?>" alt="<?= htmlspecialchars($event['title']) ?>">
                        </div>

                        <div class="event-info">
                            <h3 class="event-title"><?= htmlspecialchars($event['title']) ?></h3>

                            <div class="event-meta">
                                <p><i class="fas fa-calendar"></i> <?= date("d M Y", strtotime($event['date'])) ?></p>
                                <p><i class="fas fa-clock"></i> <?= $event['time'] ?></p>
                                <p><i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($event['location']) ?></p>
                            </div>

                            <span class="badge badge-<?= strtolower($event['category']) ?>">
                                <?= htmlspecialchars($event['category']) ?>
                            </span>

                            <div class="event-footer">
                                <button class="btn btn-primary" onclick="viewUpcomingEventDetail(<?= $event['id'] ?>)">
                                    Detail Event
                                </button>
                            </div>
                        </div>
                    </div>

                    <?php endwhile; ?>
                    <?php else: ?>
                    <div class="loading">
                        <i class="fas fa-calendar-times"></i>
                        <p>Belum ada event mendatang</p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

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
                    <a href="dashboard.php">Dashboard</a>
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
        const myEventsData = <?php echo json_encode($myEventsData); ?>;
        const upcomingEventsData = <?php echo json_encode($upcomingEventsData); ?>;

        // Function to view MY event detail
        function viewEventDetail(eventId) {
            const modal = document.getElementById('eventModal');
            const modalBody = document.getElementById('modalBody');
            
            // Find event by ID in myEventsData
            const event = myEventsData.find(e => e.id == eventId);
            
            if (event) {
                displayEventDetail(event);
                modal.classList.add('active');
                document.body.style.overflow = 'hidden';
            } else {
                alert('Event tidak ditemukan');
            }
        }

        // Function to view UPCOMING event detail
        function viewUpcomingEventDetail(eventId) {
            const modal = document.getElementById('eventModal');
            const modalBody = document.getElementById('modalBody');
            
            // Find event by ID in upcomingEventsData
            const event = upcomingEventsData.find(e => e.id == eventId);
            
            if (event) {
                displayEventDetail(event);
                modal.classList.add('active');
                document.body.style.overflow = 'hidden';
            } else {
                alert('Event tidak ditemukan');
            }
        }

        // Function to display event detail
        function displayEventDetail(event) {
            const modalBody = document.getElementById('modalBody');
            const imageSrc = event.image ? '../uploads/' + event.image : '../assets/default-event.jpg';
            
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
                <img src="${imageSrc}" alt="${title}" class="modal-image" onerror="this.src='../assets/default-event.jpg'">
                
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
            document.body.style.overflow = '';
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
                    return dateString;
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