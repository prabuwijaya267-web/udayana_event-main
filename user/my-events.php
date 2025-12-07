<?php
session_start();

if (!isset($_SESSION['logged_in']) || !isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

include "../config/db_connection.php";

$user_id = $_SESSION['user_id'];
$username = $_SESSION['username'];

// Update expired events
$updateExpiredSql = "UPDATE events SET expired = 1 WHERE user_id = ? AND expired = 0 AND CONCAT(date, ' ', time, ':00') < NOW()";
$stmtUpdate = $conn->prepare($updateExpiredSql);
$stmtUpdate->bind_param("i", $user_id);
$stmtUpdate->execute();

// Filter
$filter_status = isset($_GET['status']) ? $_GET['status'] : 'all';

$sql = "SELECT * FROM events WHERE user_id = ?";
if ($filter_status !== 'all') {
    $sql .= " AND status = ?";
}
$sql .= " ORDER BY created_at DESC";

if ($filter_status !== 'all') {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("is", $user_id, $filter_status);
} else {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $user_id);
}

$stmt->execute();
$result = $stmt->get_result();

// Simpan untuk JavaScript
$eventsData = [];
$result->data_seek(0);
while ($row = $result->fetch_assoc()) {
    $eventsData[] = $row;
}
$result->data_seek(0);

// Count statistik
$sqlCount = "SELECT COUNT(*) as total, SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending, SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved, SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected FROM events WHERE user_id = ?";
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
        /* Event Card - Sama dengan dashboard */
        .events-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 20px;
            padding: 20px 0;
        }

        .event-card {
            background: #fff;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.08);
            transition: 0.2s ease;
            display: flex;
            flex-direction: column;
            height: 100%;
        }

        .event-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
        }

        .event-card.expired {
            opacity: 0.7;
            border: 2px solid #f59e0b;
            background: linear-gradient(to bottom, #fff 0%, #fef3c7 100%);
        }

        .event-image {
            width: 100%;
            height: 200px;
            overflow: hidden;
            position: relative;
        }

        .event-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .expired-overlay {
            position: absolute;
            top: 0.5rem;
            right: 0.5rem;
            background: linear-gradient(135deg, #f59e0b, #d97706);
            color: white;
            padding: 0.4rem 0.8rem;
            border-radius: 20px;
            font-weight: bold;
            font-size: 0.75rem;
            z-index: 10;
        }

        .event-info {
            padding: 1.25rem;
            flex: 1;
            display: flex;
            flex-direction: column;
        }

        .event-title {
            font-size: 1.25rem;
            font-weight: 700;
            margin-bottom: 1rem;
            color: #1f2937;
            line-height: 1.4;
        }

        .event-meta {
            margin-bottom: 1rem;
        }

        .event-meta p {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 0.5rem;
            color: #6b7280;
            font-size: 0.875rem;
        }

        .event-meta i {
            color: #2563eb;
            width: 16px;
        }

        .badge {
            display: inline-block;
            padding: 0.35rem 0.75rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            margin-right: 0.5rem;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            padding: 0.35rem 0.75rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        .status-pending { background: #fef3c7; color: #92400e; }
        .status-approved { background: #d1fae5; color: #065f46; }
        .status-rejected { background: #fee2e2; color: #991b1b; }
        .status-expired { background: #fde68a; color: #92400e; }

        .event-footer {
            margin-top: auto;
            display: flex;
            gap: 0.5rem;
            padding-top: 1rem;
        }

        .event-footer .btn {
            flex: 1;
            padding: 0.625rem 1rem;
            font-size: 0.875rem;
            text-align: center;
        }

        /* Tombol Edit dengan warna lebih kontras */
        .event-footer .btn-outline {
            background: white;
            color: #2563eb;
            border: 2px solid #2563eb;
            font-weight: 600;
        }

        .event-footer .btn-outline:hover {
            background: #2563eb;
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.3);
        }

        /* Modal sama seperti index.php */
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

        .badge-seminar { background: #3b82f6; color: white; }
        .badge-workshop { background: #10b981; color: white; }
        .badge-kompetisi { background: #ef4444; color: white; }
        .badge-festival { background: #a855f7; color: white; }
        .badge-olahraga { background: #f59e0b; color: white; }
        .badge-seni { background: #ec4899; color: white; }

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
            .events-grid {
                grid-template-columns: 1fr;
            }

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

                <div class="user-dropdown">
                    <button class="user-btn">
                        <i class="fas fa-user-circle"></i>
                        <?= htmlspecialchars($username) ?>
                        <i class="fas fa-chevron-down"></i>
                    </button>

                    <div class="dropdown-menu">
                        <a href="dashboard.php"><i class="fas fa-gauge"></i> Dashboard</a>
                        <a href="my-events.php"><i class="fas fa-list"></i> Event Saya</a>
                        <a href="create-event.php"><i class="fas fa-plus"></i> Buat Event</a>
                        <a href="../logout.php"><i class="fas fa-right-from-bracket"></i> Logout</a>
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
                <a href="my-events.php?status=pending" class="tab-btn <?= $filter_status === 'pending' ? 'active' : '' ?>">
                    <i class="fas fa-clock"></i> Pending
                    <span class="badge-tab"><?= $count_pending ?></span>
                </a>
                <a href="my-events.php?status=approved" class="tab-btn <?= $filter_status === 'approved' ? 'active' : '' ?>">
                    <i class="fas fa-check-circle"></i> Disetujui
                    <span class="badge-tab"><?= $count_approved ?></span>
                </a>
                <a href="my-events.php?status=rejected" class="tab-btn <?= $filter_status === 'rejected' ? 'active' : '' ?>">
                    <i class="fas fa-times-circle"></i> Ditolak
                    <span class="badge-tab"><?= $count_rejected ?></span>
                </a>
            </div>

            <!-- Events Grid -->
            <div class="dashboard-section">
                <div class="events-grid">
                    <?php if ($result->num_rows > 0): ?>
                    <?php 
                    $result->data_seek(0);
                    while ($event = $result->fetch_assoc()): 
                    ?>
                    <?php 
                        $image = !empty($event['image']) ? "../uploads/" . $event['image'] : "../assets/default-event.jpg";
                        $is_expired = ($event['expired'] == 1);
                        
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
                        <div class="event-image">
                            <?php if ($is_expired): ?>
                            <div class="expired-overlay">
                                <i class="fas fa-history"></i> EXPIRED
                            </div>
                            <?php endif; ?>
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

                            <div style="display: flex; gap: 0.5rem; flex-wrap: wrap; margin: 1rem 0;">
                                <span class="badge badge-<?= strtolower($event['category']) ?>">
                                    <?= htmlspecialchars($event['category']) ?>
                                </span>

                                <span class="status-badge <?= $statusClass ?>">
                                    <i class="fas <?= $statusIcon ?>"></i>
                                    <?= $statusText ?>
                                </span>
                            </div>

                            <?php if ($event['status'] === 'rejected' && !empty($event['rejected_reason'])): ?>
                            <div class="alert alert-error" style="margin-top: 0.5rem; padding: 0.5rem; font-size: 0.85rem;">
                                <strong>Alasan:</strong> <?= htmlspecialchars($event['rejected_reason']) ?>
                            </div>
                            <?php endif; ?>

                            <div class="event-footer">
                                <button class="btn btn-primary" onclick="viewEventDetail(<?= $event['id'] ?>)">
                                    <i class="fas fa-eye"></i> Detail
                                </button>

                                <?php if (!$is_expired && ($event['status'] === 'pending' || $event['status'] === 'rejected')): ?>
                                <a href="edit-event.php?id=<?= $event['id'] ?>" class="btn btn-outline">
                                    <i class="fas fa-edit"></i> Edit
                                </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <?php endwhile; ?>
                    <?php else: ?>
                    <div class="loading" style="grid-column: 1 / -1; text-align: center; padding: 3rem;">
                        <i class="fas fa-calendar-times" style="font-size: 3rem; color: #6b7280;"></i>
                        <p style="font-size: 1.1rem; color: #6b7280; margin-top: 1rem;">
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
        const eventsData = <?php echo json_encode($eventsData); ?>;

        // Function to view event detail
        function viewEventDetail(eventId) {
            const modal = document.getElementById('eventModal');
            const event = eventsData.find(e => e.id == eventId);
            
            if (event) {
                displayEventDetail(event);
                modal.classList.add('active');
                document.body.style.overflow = 'hidden';
            } else {
                alert('Event tidak ditemukan');
            }
        }

        // Function to display event detail in modal
        function displayEventDetail(event) {
            const modalBody = document.getElementById('modalBody');
            const imageSrc = event.image ? '../uploads/' + event.image : '../assets/default-event.jpg';
            
            const badgeClass = 'badge-' + (event.category || 'other').toLowerCase();
            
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
            
            let statusInfo = '';
            if (event.status === 'pending') {
                statusInfo = '<div style="background: #fef3c7; border-left: 4px solid #f59e0b; padding: 1rem 1.5rem; border-radius: 8px; margin-bottom: 1rem;"><i class="fas fa-clock" style="color: #d97706;"></i> <strong>Status: Menunggu persetujuan admin</strong></div>';
            } else if (event.status === 'rejected' && event.rejected_reason) {
                statusInfo = '<div style="background: #fee2e2; border-left: 4px solid #ef4444; padding: 1rem 1.5rem; border-radius: 8px; margin-bottom: 1rem;"><i class="fas fa-times-circle" style="color: #dc2626;"></i> <strong>Ditolak:</strong> ' + escapeHtml(event.rejected_reason) + '</div>';
            } else if (event.expired == 1) {
                statusInfo = '<div style="background: linear-gradient(135deg, #fef3c7, #fde68a); border-left: 4px solid #f59e0b; padding: 1rem 1.5rem; border-radius: 8px; margin-bottom: 1rem;"><i class="fas fa-exclamation-triangle" style="color: #d97706;"></i> <strong>Event Sudah Berakhir</strong> - Event ini telah melewati tanggal dan waktunya</div>';
            } else if (event.status === 'approved') {
                statusInfo = '<div style="background: #d1fae5; border-left: 4px solid #10b981; padding: 1rem 1.5rem; border-radius: 8px; margin-bottom: 1rem;"><i class="fas fa-check-circle" style="color: #059669;"></i> <strong>Event Disetujui</strong> - Event Anda telah disetujui dan dipublikasikan</div>';
            }
            
            modalBody.innerHTML = `
                <img src="${imageSrc}" alt="${title}" class="modal-image" onerror="this.src='../assets/default-event.jpg'">
                
                ${statusInfo}
                
                <div class="event-detail-section">
                    <h3><i class="fas fa-calendar-alt"></i> ${title}</h3>
                    <span class="modal-badge ${badgeClass}">${category}</span>
                </div>

                <div class="event-detail-section">
                    <h3><i class="fas fa-info-circle"></i> Informasi Event</h3>
                    <div class="detail-grid">
                        <div class="detail-item">
                            <div class="detail-icon"><i class="fas fa-calendar"></i></div>
                            <div class="detail-info">
                                <div class="detail-label">Tanggal</div>
                                <div class="detail-value">${date}</div>
                            </div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-icon"><i class="fas fa-clock"></i></div>
                            <div class="detail-info">
                                <div class="detail-label">Waktu</div>
                                <div class="detail-value">${time}</div>
                            </div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-icon"><i class="fas fa-map-marker-alt"></i></div>
                            <div class="detail-info">
                                <div class="detail-label">Lokasi</div>
                                <div class="detail-value">${location}</div>
                            </div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-icon"><i class="fas fa-users"></i></div>
                            <div class="detail-info">
                                <div class="detail-label">Kapasitas</div>
                                <div class="detail-value">${capacity} Orang</div>
                            </div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-icon"><i class="fas fa-user"></i></div>
                            <div class="detail-info">
                                <div class="detail-label">Penyelenggara</div>
                                <div class="detail-value">${organizer}</div>
                            </div>
                        </div>
                        ${faculty ? `
                        <div class="detail-item">
                            <div class="detail-icon"><i class="fas fa-building"></i></div>
                            <div class="detail-info">
                                <div class="detail-label">Fakultas</div>
                                <div class="detail-value">${faculty}</div>
                            </div>
                        </div>` : ''}
                        ${studyProgram ? `
                        <div class="detail-item">
                            <div class="detail-icon"><i class="fas fa-graduation-cap"></i></div>
                            <div class="detail-info">
                                <div class="detail-label">Program Studi</div>
                                <div class="detail-value">${studyProgram}</div>
                            </div>
                        </div>` : ''}
                    </div>
                </div>

                <div class="event-detail-section">
                    <h3><i class="fas fa-align-left"></i> Deskripsi</h3>
                    <div class="event-description-box">${description}</div>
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

        // Helper function to format date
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

        // Helper function to escape HTML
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