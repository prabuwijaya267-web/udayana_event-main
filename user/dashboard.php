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
                    <?php while ($event = $myEvents->fetch_assoc()): ?>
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
                                <a href="event-detail.php?id=<?= $event['id'] ?>" class="btn btn-primary">
                                    Detail Event
                                </a>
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
                                <a href="event-detail.php?id=<?= $event['id'] ?>" class="btn btn-primary">
                                    Detail Event
                                </a>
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

</body>

</html>

<?php
$conn->close();
?>