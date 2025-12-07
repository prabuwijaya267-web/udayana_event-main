<?php
session_start();

// Cek apakah user adalah admin
if (!isset($_SESSION['logged_in']) || !isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

include "../config/db_connection.php";

$admin_username = $_SESSION['username'];

// ======================================================
// HANDLE APPROVE/REJECT EVENT
// ======================================================
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    
    if (isset($_POST['action']) && isset($_POST['event_id'])) {
        
        $event_id = intval($_POST['event_id']);
        $action = $_POST['action'];
        
        if ($action === 'approve') {
            // Approve event
            $stmt = $conn->prepare("UPDATE events SET status = 'approved' WHERE id = ?");
            $stmt->bind_param("i", $event_id);
            
            if ($stmt->execute()) {
                $_SESSION['success_message'] = "Event berhasil disetujui!";
            } else {
                $_SESSION['error_message'] = "Gagal menyetujui event.";
            }
            
        } elseif ($action === 'reject') {
            // Reject event with reason
            $reject_reason = trim($_POST['reject_reason']);
            
            if (empty($reject_reason)) {
                $_SESSION['error_message'] = "Alasan penolakan harus diisi!";
            } else {
                $stmt = $conn->prepare("UPDATE events SET status = 'rejected', rejected_reason = ? WHERE id = ?");
                $stmt->bind_param("si", $reject_reason, $event_id);
                
                if ($stmt->execute()) {
                    $_SESSION['success_message'] = "Event berhasil ditolak.";
                } else {
                    $_SESSION['error_message'] = "Gagal menolak event.";
                }
            }
        }
        
        header("Location: dashboard.php");
        exit();
    }
}

// ======================================================
// AMBIL STATISTIK
// ======================================================
$stats = [
    'total' => 0,
    'pending' => 0,
    'approved' => 0,
    'rejected' => 0,
    'users' => 0
];

// Total Events
$sqlTotal = "SELECT COUNT(*) as total FROM events";
$resultTotal = $conn->query($sqlTotal);
$stats['total'] = $resultTotal->fetch_assoc()['total'];

// Pending Events
$sqlPending = "SELECT COUNT(*) as pending FROM events WHERE status = 'pending'";
$resultPending = $conn->query($sqlPending);
$stats['pending'] = $resultPending->fetch_assoc()['pending'];

// Approved Events
$sqlApproved = "SELECT COUNT(*) as approved FROM events WHERE status = 'approved'";
$resultApproved = $conn->query($sqlApproved);
$stats['approved'] = $resultApproved->fetch_assoc()['approved'];

// Rejected Events
$sqlRejected = "SELECT COUNT(*) as rejected FROM events WHERE status = 'rejected'";
$resultRejected = $conn->query($sqlRejected);
$stats['rejected'] = $resultRejected->fetch_assoc()['rejected'];

// Total Users (exclude admin)
$sqlUsers = "SELECT COUNT(*) as users FROM users WHERE role != 'admin'";
$resultUsers = $conn->query($sqlUsers);
$stats['users'] = $resultUsers->fetch_assoc()['users'];

// ======================================================
// AMBIL EVENT PENDING (UNTUK REVIEW)
// ======================================================
$sqlPendingEvents = "SELECT e.*, u.username 
                     FROM events e 
                     LEFT JOIN users u ON e.user_id = u.id 
                     WHERE e.status = 'pending' 
                     ORDER BY e.created_at DESC 
                     LIMIT 6";
$pendingEvents = $conn->query($sqlPendingEvents);

// ======================================================
// AMBIL AKTIVITAS TERBARU (5 TERAKHIR)
// ======================================================
$sqlActivity = "SELECT e.title, e.status, e.created_at, u.username 
                FROM events e 
                LEFT JOIN users u ON e.user_id = u.id 
                ORDER BY e.created_at DESC 
                LIMIT 5";
$activities = $conn->query($sqlActivity);

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Udayana Event</title>
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
    /* Admin Event Card - Layout Diperbaiki */
.event-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 1.5rem;
    margin-top: 2rem;
}

.event-card-admin {
    background: #ffffff;
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
    transition: all 0.3s ease;
    display: flex;
    flex-direction: column;
    height: 100%;
}

.event-card-admin:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 20px rgba(0, 0, 0, 0.12);
}

/* Event Image */
.event-card-admin .event-image {
    width: 100%;
    height: 220px;
    overflow: hidden;
    position: relative;
}

.event-card-admin .event-image img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform 0.3s ease;
}

.event-card-admin:hover .event-image img {
    transform: scale(1.05);
}

/* Event Info */
.event-card-admin .event-info {
    padding: 1.25rem;
    display: flex;
    flex-direction: column;
    flex: 1;
}

/* Event Title */
.event-card-admin .event-title {
    font-size: 1.15rem;
    font-weight: 700;
    color: #1f2937;
    margin-bottom: 1rem;
    line-height: 1.4;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    min-height: 2.8em;
}

/* Event Meta */
.event-card-admin .event-meta {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    margin-bottom: 1rem;
}

.event-card-admin .event-meta p {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 0.875rem;
    color: #6b7280;
    margin: 0;
}

.event-card-admin .event-meta i {
    color: #2563eb;
    width: 16px;
    font-size: 0.9rem;
}

/* Badge Category */
.event-card-admin .badge {
    display: inline-block;
    padding: 0.4rem 0.8rem;
    border-radius: 20px;
    font-size: 0.75rem;
    font-weight: 600;
    text-transform: uppercase;
    margin-bottom: 0.75rem;
    width: fit-content;
}

/* User Info Badge */
.user-info-badge {
    background: linear-gradient(135deg, #eff6ff, #dbeafe);
    border: 1px solid #bfdbfe;
    padding: 0.6rem 0.8rem;
    border-radius: 8px;
    font-size: 0.85rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    margin-bottom: 1rem;
    color: #1e40af;
}

.user-info-badge i {
    color: #2563eb;
    font-size: 1rem;
}

.user-info-badge strong {
    color: #1e3a8a;
    font-weight: 600;
}

/* Event Actions */
.event-actions {
    display: flex;
    gap: 0.75rem;
    margin-top: auto;
    padding-top: 1rem;
}

.event-actions .btn {
    flex: 1;
    padding: 0.75rem 1rem;
    font-size: 0.875rem;
    font-weight: 600;
    border: none;
    border-radius: 8px;
    cursor: pointer;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
}

.event-actions .btn-success {
    background: linear-gradient(135deg, #10b981, #059669);
    color: white;
}

.event-actions .btn-success:hover {
    background: linear-gradient(135deg, #059669, #047857);
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
}

.event-actions .btn-danger {
    background: linear-gradient(135deg, #ef4444, #dc2626);
    color: white;
}

.event-actions .btn-danger:hover {
    background: linear-gradient(135deg, #dc2626, #b91c1c);
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(239, 68, 68, 0.3);
}

.event-actions .btn i {
    font-size: 0.9rem;
}

/* Empty State */
.loading {
    grid-column: 1 / -1;
    text-align: center;
    padding: 4rem 2rem;
    background: #f9fafb;
    border-radius: 12px;
}

.loading i {
    font-size: 3rem;
    color: #10b981;
    margin-bottom: 1rem;
}

.loading p {
    color: #6b7280;
    font-size: 1.1rem;
}

/* Responsive Design */
@media (max-width: 1200px) {
    .event-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 768px) {
    .event-grid {
        grid-template-columns: 1fr;
    }
    
    .event-card-admin .event-image {
        height: 200px;
    }
    
    .event-card-admin .event-title {
        font-size: 1rem;
    }
    
    .event-actions {
        flex-direction: column;
    }
    
    .event-actions .btn {
        width: 100%;
    }
}
    </style>
</head>

<body>
    <!-- Navbar -->
    <nav class="navbar dashboard-nav admin-nav">
        <div class="container">
            <div class="nav-brand">
                <i class="fas fa-shield-alt"></i>
                <span>Admin Panel</span>
            </div>
            <div class="nav-menu">
                <a href="../index.php"><i class="fas fa-house"></i> Home</a>
                <a href="dashboard.php" class="active"><i class="fas fa-gauge"></i> Dashboard</a>
                <a href="manage-events.php"><i class="fas fa-tasks"></i> Kelola Event</a>

                <div class="user-dropdown">
                    <button class="user-btn">
                        <i class="fas fa-user-shield"></i>
                        <?= htmlspecialchars($admin_username) ?>
                        <i class="fas fa-chevron-down"></i>
                    </button>

                    <div class="dropdown-menu">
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

            <!-- Success/Error Messages -->
            <?php if (isset($_SESSION['success_message'])): ?>
            <div class="alert alert-success" style="margin-bottom: 2rem;">
                <i class="fas fa-check-circle"></i> <?= $_SESSION['success_message'] ?>
            </div>
            <?php unset($_SESSION['success_message']); ?>
            <?php endif; ?>

            <?php if (isset($_SESSION['error_message'])): ?>
            <div class="alert alert-error" style="margin-bottom: 2rem;">
                <i class="fas fa-exclamation-circle"></i> <?= $_SESSION['error_message'] ?>
            </div>
            <?php unset($_SESSION['error_message']); ?>
            <?php endif; ?>

            <!-- Welcome Section -->
            <div class="welcome-section admin-welcome">
                <div class="welcome-content">
                    <h1>Dashboard Admin 🛡️</h1>
                    <p>Kelola dan tinjau semua event yang dibuat pengguna</p>
                </div>
                <div class="notification-badge">
                    <i class="fas fa-bell" style="color: #dc2626; font-size: 1.5rem;"></i>
                    <?php if ($stats['pending'] > 0): ?>
                    <span class="badge"><?= $stats['pending'] ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Stats Cards -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon blue">
                        <i class="fas fa-calendar"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?= $stats['total'] ?></h3>
                        <p>Total Event</p>
                    </div>
                </div>
                <div class="stat-card highlight">
                    <div class="stat-icon yellow">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?= $stats['pending'] ?></h3>
                        <p>Menunggu Review</p>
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
                <div class="stat-card">
                    <div class="stat-icon purple">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?= $stats['users'] ?></h3>
                        <p>Total Pengguna</p>
                    </div>
                </div>
            </div>

            <!-- Pending Events -->
            <div class="dashboard-section">
                <div class="section-header">
                    <h2><i class="fas fa-hourglass-half"></i> Event Menunggu Review</h2>
                    <a href="manage-events.php" class="btn btn-outline-sm">
                        <i class="fas fa-tasks"></i> Kelola Semua
                    </a>
                </div>

                <div class="event-grid">
                    <?php if ($pendingEvents->num_rows > 0): ?>
                    <?php while ($event = $pendingEvents->fetch_assoc()): ?>
                    <?php 
                        $image = !empty($event['image']) ? "../uploads/" . $event['image'] : "../assets/default-event.jpg";
                    ?>

                    <div class="event-card event-card-admin">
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

                            <span class="badge badge-<?= strtolower($event['category']) ?>">
                                <?= htmlspecialchars($event['category']) ?>
                            </span>

                            <div class="user-info-badge">
                                <i class="fas fa-user-circle"></i>
                                Dibuat oleh: <strong><?= htmlspecialchars($event['username']) ?></strong>
                            </div>

                            <div class="event-actions">
                                <button class="btn btn-success btn-approve" data-id="<?= $event['id'] ?>"
                                    data-title="<?= htmlspecialchars($event['title']) ?>"
                                    data-date="<?= date('d M Y', strtotime($event['date'])) ?>"
                                    data-location="<?= htmlspecialchars($event['location']) ?>">
                                    <i class="fas fa-check"></i> Setujui
                                </button>
                                <button class="btn btn-danger btn-reject" data-id="<?= $event['id'] ?>"
                                    data-title="<?= htmlspecialchars($event['title']) ?>"
                                    data-date="<?= date('d M Y', strtotime($event['date'])) ?>"
                                    data-location="<?= htmlspecialchars($event['location']) ?>">
                                    <i class="fas fa-times"></i> Tolak
                                </button>
                            </div>
                        </div>
                    </div>

                    <?php endwhile; ?>
                    <?php else: ?>
                    <div class="loading" style="grid-column: 1 / -1;">
                        <i class="fas fa-check-double" style="font-size: 3rem; color: var(--success-color);"></i>
                        <p style="font-size: 1.1rem; color: var(--gray-color); margin-top: 1rem;">
                            Tidak ada event yang menunggu review 🎉
                        </p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Recent Activity -->
            <div class="dashboard-section">
                <div class="section-header">
                    <h2><i class="fas fa-history"></i> Aktivitas Terbaru</h2>
                </div>
                <div class="activity-list">
                    <?php if ($activities->num_rows > 0): ?>
                    <?php while ($activity = $activities->fetch_assoc()): ?>
                    <?php
                        $icon_class = '';
                        $icon_color = '';
                        $action_text = '';
                        
                        switch($activity['status']) {
                            case 'pending':
                                $icon_class = 'fa-plus';
                                $icon_color = 'blue';
                                $action_text = 'dibuat';
                                break;
                            case 'approved':
                                $icon_class = 'fa-check';
                                $icon_color = 'green';
                                $action_text = 'disetujui';
                                break;
                            case 'rejected':
                                $icon_class = 'fa-times';
                                $icon_color = 'red';
                                $action_text = 'ditolak';
                                break;
                        }
                        
                        $time_diff = time() - strtotime($activity['created_at']);
                        $time_text = '';
                        
                        if ($time_diff < 60) {
                            $time_text = 'Baru saja';
                        } elseif ($time_diff < 3600) {
                            $minutes = floor($time_diff / 60);
                            $time_text = $minutes . ' menit yang lalu';
                        } elseif ($time_diff < 86400) {
                            $hours = floor($time_diff / 3600);
                            $time_text = $hours . ' jam yang lalu';
                        } else {
                            $days = floor($time_diff / 86400);
                            $time_text = $days . ' hari yang lalu';
                        }
                    ?>
                    <div class="activity-item">
                        <div class="activity-icon <?= $icon_color ?>">
                            <i class="fas <?= $icon_class ?>"></i>
                        </div>
                        <div class="activity-content">
                            <p><strong>Event "<?= htmlspecialchars($activity['title']) ?>" <?= $action_text ?></strong>
                            </p>
                            <small>oleh <?= htmlspecialchars($activity['username']) ?> · <?= $time_text ?></small>
                        </div>
                    </div>
                    <?php endwhile; ?>
                    <?php else: ?>
                    <p style="text-align: center; color: var(--gray-color);">Belum ada aktivitas</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Approve Modal -->
    <div id="approveModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2><i class="fas fa-check-circle"></i> Setujui Event</h2>
                <button class="modal-close" onclick="closeApproveModal()">&times;</button>
            </div>
            <form method="POST" action="">
                <div class="modal-body">
                    <div class="confirm-box success">
                        <i class="fas fa-check-circle"></i>
                        <p>Apakah Anda yakin ingin menyetujui event ini? Event akan langsung tampil di halaman publik.
                        </p>
                    </div>
                    <div class="event-preview" id="approveEventPreview"></div>
                    <input type="hidden" name="action" value="approve">
                    <input type="hidden" name="event_id" id="approveEventId">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeApproveModal()">Batal</button>
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-check"></i> Setujui Event
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Reject Modal -->
    <div id="rejectModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2><i class="fas fa-times-circle"></i> Tolak Event</h2>
                <button class="modal-close" onclick="closeRejectModal()">&times;</button>
            </div>
            <form method="POST" action="">
                <div class="modal-body">
                    <div class="confirm-box danger">
                        <i class="fas fa-exclamation-triangle"></i>
                        <p>Event yang ditolak tidak akan tampil di halaman publik. Pembuat event akan menerima
                            notifikasi penolakan.</p>
                    </div>
                    <div class="event-preview" id="rejectEventPreview"></div>
                    <div class="form-group">
                        <label for="rejectReason">Alasan Penolakan <span class="required">*</span></label>
                        <textarea id="rejectReason" name="reject_reason" rows="4" required
                            placeholder="Jelaskan alasan penolakan event ini (wajib diisi)..."
                            style="width: 100%; padding: 0.875rem; border: 2px solid var(--border-color); border-radius: 10px; font-family: inherit;"></textarea>
                        <small class="form-hint">Alasan ini akan dikirim ke pembuat event</small>
                    </div>
                    <input type="hidden" name="action" value="reject">
                    <input type="hidden" name="event_id" id="rejectEventId">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeRejectModal()">Batal</button>
                    <button type="submit" class="btn btn-danger">
                        <i class="fas fa-times"></i> Tolak Event
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
    // Approve Modal
    const approveButtons = document.querySelectorAll('.btn-approve');
    const approveModal = document.getElementById('approveModal');

    approveButtons.forEach(btn => {
        btn.addEventListener('click', function() {
            const eventId = this.dataset.id;
            const eventTitle = this.dataset.title;
            const eventDate = this.dataset.date;
            const eventLocation = this.dataset.location;

            document.getElementById('approveEventId').value = eventId;
            document.getElementById('approveEventPreview').innerHTML = `
                    <h4>${eventTitle}</h4>
                    <p><i class="fas fa-calendar"></i> ${eventDate}</p>
                    <p><i class="fas fa-map-marker-alt"></i> ${eventLocation}</p>
                `;

            approveModal.classList.add('active');
        });
    });

    function closeApproveModal() {
        approveModal.classList.remove('active');
    }

    // Reject Modal
    const rejectButtons = document.querySelectorAll('.btn-reject');
    const rejectModal = document.getElementById('rejectModal');

    rejectButtons.forEach(btn => {
        btn.addEventListener('click', function() {
            const eventId = this.dataset.id;
            const eventTitle = this.dataset.title;
            const eventDate = this.dataset.date;
            const eventLocation = this.dataset.location;

            document.getElementById('rejectEventId').value = eventId;
            document.getElementById('rejectEventPreview').innerHTML = `
                    <h4>${eventTitle}</h4>
                    <p><i class="fas fa-calendar"></i> ${eventDate}</p>
                    <p><i class="fas fa-map-marker-alt"></i> ${eventLocation}</p>
                `;

            rejectModal.classList.add('active');
        });
    });

    function closeRejectModal() {
        rejectModal.classList.remove('active');
        document.getElementById('rejectReason').value = '';
    }

    // Close modal on backdrop click
    approveModal.addEventListener('click', function(e) {
        if (e.target === approveModal) {
            closeApproveModal();
        }
    });

    rejectModal.addEventListener('click', function(e) {
        if (e.target === rejectModal) {
            closeRejectModal();
        }
    });

    // Close modal with X button
    document.querySelectorAll('.modal-close').forEach(btn => {
        btn.addEventListener('click', function() {
            closeApproveModal();
            closeRejectModal();
        });
    });
    </script>

</body>

</html>

<?php
$conn->close();
?>