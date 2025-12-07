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
// FILTER BERDASARKAN STATUS (DEFAULT: ALL)
// ======================================================
$filter_status = isset($_GET['status']) ? $_GET['status'] : 'all';

// Query dasar
$sql = "SELECT * FROM events WHERE user_id = ?";

// Tambahkan filter status jika bukan 'all'
if ($filter_status !== 'all') {
    $sql .= " AND status = ?";
}

$sql .= " ORDER BY created_at DESC";

// Prepare statement
if ($filter_status !== 'all') {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("is", $user_id, $filter_status);
} else {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $user_id);
}

$stmt->execute();
$result = $stmt->get_result();

// ======================================================
// HITUNG STATISTIK UNTUK BADGE
// ======================================================
$count_all = 0;
$count_pending = 0;
$count_approved = 0;
$count_rejected = 0;

$sqlCount = "SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved,
                SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected
             FROM events 
             WHERE user_id = ?";

$stmtCount = $conn->prepare($sqlCount);
$stmtCount->bind_param("i", $user_id);
$stmtCount->execute();
$countResult = $stmtCount->get_result()->fetch_assoc();

$count_all = $countResult['total'];
$count_pending = $countResult['pending'];
$count_approved = $countResult['approved'];
$count_rejected = $countResult['rejected'];

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Event Saya - Udayana Event</title>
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

    <!-- Page Content -->
    <div class="dashboard-container">
        <div class="container">
            <!-- Page Header -->
            <div class="welcome-section">
                <div class="welcome-content">
                    <h1><i class="fas fa-list"></i> Event Saya</h1>
                    <p>Kelola semua event yang telah Anda buat</p>
                </div>
                <a href="create-event.php" class="btn btn-primary">
                    <i class="fas fa-plus"></i> Buat Event Baru
                </a>
            </div>

            <!-- Filter Tabs -->
            <div class="tabs-container">
                <a href="my-events.php?status=all" class="tab-btn <?= $filter_status === 'all' ? 'active' : '' ?>">
                    <i class="fas fa-th"></i> Semua Event
                    <span class="badge-tab"><?= $count_all ?></span>
                </a>
                <a href="my-events.php?status=pending"
                    class="tab-btn <?= $filter_status === 'pending' ? 'active' : '' ?>">
                    <i class="fas fa-clock"></i> Pending
                    <span class="badge-tab"><?= $count_pending ?></span>
                </a>
                <a href="my-events.php?status=approved"
                    class="tab-btn <?= $filter_status === 'approved' ? 'active' : '' ?>">
                    <i class="fas fa-check-circle"></i> Disetujui
                    <span class="badge-tab"><?= $count_approved ?></span>
                </a>
                <a href="my-events.php?status=rejected"
                    class="tab-btn <?= $filter_status === 'rejected' ? 'active' : '' ?>">
                    <i class="fas fa-times-circle"></i> Ditolak
                    <span class="badge-tab"><?= $count_rejected ?></span>
                </a>
            </div>

            <!-- Events Grid -->
            <div class="dashboard-section">
                <div class="events-grid">
                    <?php if ($result->num_rows > 0): ?>
                    <?php while ($event = $result->fetch_assoc()): ?>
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
                            $statusIcon = 'fa-history';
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
                            <span>EXPIRED</span>
                        </div>
                        <?php endif; ?>
                        
                        <div class="event-image">
                            <img src="<?= $image ?>" alt="<?= htmlspecialchars($event['title']) ?>">
                        </div>

                        <div class="event-info">
                            <h3 class="event-title"><?= htmlspecialchars($event['title']) ?></h3>

                            <div class="event-meta">
                                <p><i class="fas fa-calendar"></i> <?= date("d M Y", strtotime($event['date'])) ?></p>
                                <p><i class="fas fa-clock"></i> <?= $event['time'] ?></p>
                                <p><i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($event['location']) ?></p>
                                <p><i class="fas fa-user"></i> <?= htmlspecialchars($event['organizer']) ?></p>
                            </div>

                            <div style="display: flex; gap: 0.5rem; align-items: center; margin: 1rem 0;">
                                <span class="badge badge-<?= strtolower($event['category']) ?>">
                                    <?= htmlspecialchars($event['category']) ?>
                                </span>

                                <span class="status-badge <?= $statusClass ?>">
                                    <i class="fas <?= $statusIcon ?>"></i>
                                    <?= $statusText ?>
                                </span>
                            </div>

                            <?php if ($event['status'] === 'rejected' && !empty($event['rejected_reason'])): ?>
                            <div class="alert alert-error"
                                style="margin-top: 0.5rem; padding: 0.5rem; font-size: 0.85rem;">
                                <strong>Alasan:</strong> <?= htmlspecialchars($event['rejected_reason']) ?>
                            </div>
                            <?php endif; ?>

                            <div class="event-footer">
                                <a href="event-detail.php?id=<?= $event['id'] ?>" class="btn btn-primary"
                                    style="flex: 1;">
                                    <i class="fas fa-eye"></i> Detail
                                </a>

                                <?php if (!$is_expired && ($event['status'] === 'pending' || $event['status'] === 'rejected')): ?>
                                <a href="edit-event.php?id=<?= $event['id'] ?>" class="btn btn-outline"
                                    style="flex: 1;">
                                    <i class="fas fa-edit"></i> Edit
                                </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <?php endwhile; ?>
                    <?php else: ?>
                    <div class="loading" style="grid-column: 1 / -1;">
                        <i class="fas fa-calendar-times" style="font-size: 3rem; color: var(--gray-color);"></i>
                        <p style="font-size: 1.1rem; color: var(--gray-color); margin-top: 1rem;">
                            <?php if ($filter_status === 'all'): ?>
                            Belum ada event yang dibuat
                            <?php elseif ($filter_status === 'pending'): ?>
                            Tidak ada event yang menunggu approval
                            <?php elseif ($filter_status === 'approved'): ?>
                            Tidak ada event yang disetujui
                            <?php else: ?>
                            Tidak ada event yang ditolak
                            <?php endif; ?>
                        </p>
                        <a href="create-event.php" class="btn btn-primary" style="margin-top: 1rem;">
                            <i class="fas fa-plus"></i> Buat Event Sekarang
                        </a>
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