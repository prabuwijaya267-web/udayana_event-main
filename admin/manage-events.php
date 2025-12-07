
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

// ==== FILTER & DATA UNTUK LIST EVENT DI HALAMAN INI ====
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'pending';

$sqlList = "SELECT e.*, u.username 
            FROM events e 
            LEFT JOIN users u ON e.user_id = u.id";

if ($filter === 'pending') {
    $sqlList .= " WHERE e.status = 'pending'";
} elseif ($filter === 'approved') {
    $sqlList .= " WHERE e.status = 'approved'";
} elseif ($filter === 'rejected') {
    $sqlList .= " WHERE e.status = 'rejected'";
} elseif ($filter === 'all') {
    // semua status
} else {
    $sqlList .= " WHERE e.status = 'pending'";
    $filter = 'pending';
}

$sqlList .= " ORDER BY e.created_at DESC";
$listEvents = $conn->query($sqlList);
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
    .admin-nav {
        background: linear-gradient(135deg, #7c2d12, #991b1b) !important;
    }


    .admin-welcome {
        background: linear-gradient(135deg, #fee2e2, #fecaca);
        border-left: 4px solid #dc2626;
    }


    .notification-badge {
        position: relative;
        background: white;
        padding: 1rem;
        border-radius: 50%;
        cursor: pointer;
        transition: var(--transition);
    }


    .notification-badge:hover {
        transform: scale(1.1);
        box-shadow: var(--shadow-lg);
    }


    .notification-badge .badge {
        position: absolute;
        top: -5px;
        right: -5px;
        background: var(--danger-color);
        color: white;
        border-radius: 50%;
        width: 24px;
        height: 24px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.75rem;
        font-weight: bold;
        border: 2px solid white;
    }


    .event-card-admin {
        position: relative;
    }


    .event-actions {
        display: flex;
        gap: 0.5rem;
        margin-top: 1rem;
    }


    .event-actions .btn {
        flex: 1;
        padding: 0.6rem;
        font-size: 0.9rem;
    }


    .modal.active {
        display: flex !important;
    }


    .event-preview {
        background: var(--light-color);
        padding: 1rem;
        border-radius: 8px;
        margin: 1rem 0;
    }


    .event-preview h4 {
        margin-bottom: 0.5rem;
        color: var(--dark-color);
    }


    .event-preview p {
        margin: 0.25rem 0;
        color: var(--gray-color);
        font-size: 0.9rem;
    }


    .activity-item {
        animation: slideInLeft 0.5s ease;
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


    .user-info-badge {
        background: rgba(255, 255, 255, 0.2);
        padding: 0.4rem 0.8rem;
        border-radius: 20px;
        font-size: 0.85rem;
        display: inline-flex;
        align-items: center;
        gap: 0.3rem;
        margin-top: 0.5rem;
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


    <!-- Page Content -->
    <div class="dashboard-container">
        <div class="container">
            <!-- Page Header -->
            <div class="welcome-section admin-welcome">
                <div class="welcome-content">
                    <h1><i class="fas fa-tasks"></i> Kelola Event</h1>
                    <p>Tinjau, setujui, atau tolak event dari pengguna</p>
                </div>
                <div class="stats-mini">
                    <div class="stat-mini">
                        <span class="stat-label">Pending:</span>
                        <span class="stat-value" id="pendingCount">0</span>
                    </div>
                </div>
            </div>


            <!-- Filter Tabs -->
            <div class="tabs-container">
    <a href="manage-events.php?filter=pending"
       class="tab-btn <?php echo ($filter==='pending')?'active':''; ?>">
        <i class="fas fa-clock"></i>
        Pending
        <span class="badge-tab" id="pendingBadge">
            <?php echo $stats['pending']; ?>
        </span>
    </a>

    <a href="manage-events.php?filter=approved"
       class="tab-btn <?php echo ($filter==='approved')?'active':''; ?>">
        <i class="fas fa-check-circle"></i>
        Disetujui
        <span class="badge-tab" id="approvedBadge">
            <?php echo $stats['approved']; ?>
        </span>
    </a>

    <a href="manage-events.php?filter=rejected"
       class="tab-btn <?php echo ($filter==='rejected')?'active':''; ?>">
        <i class="fas fa-times-circle"></i>
        Ditolak
        <span class="badge-tab" id="rejectedBadge">
            <?php echo $stats['rejected']; ?>
        </span>
    </a>

    <a href="manage-events.php?filter=all"
       class="tab-btn <?php echo ($filter==='all')?'active':''; ?>">
        <i class="fas fa-th"></i>
        Semua Event
        <span class="badge-tab" id="allBadge">
            <?php echo $stats['total']; ?>
        </span>
    </a>
</div>



            <!-- Search Bar -->
            <div class="search-container" style="margin: 2rem 0;">
                <div class="search-bar">
                    <i class="fas fa-search"></i>
                    <input type="text" id="searchInput"
                        placeholder="Cari event berdasarkan judul, penyelenggara, atau pembuat...">
                </div>
            </div>


            <!-- Events Grid -->
            <div class="dashboard-section">
    <div id="manageEventsGrid" class="events-grid">
        <?php if ($listEvents && $listEvents->num_rows > 0): ?>
            <?php while ($ev = $listEvents->fetch_assoc()): ?>
                <div class="event-card">
                     <?php if (!empty($ev['image'])): ?>
                        <div class="event-image">
                <img src="../uploads/<?php echo htmlspecialchars($ev['image']); ?>"
                     alt="Poster event" class="event-thumb">
            </div>
        <?php endif; ?>

                    <div class="event-info">
                        <h4 class="event-title"><?php echo htmlspecialchars($ev['title']); ?></h4>
                        <p class="event-meta">
                            <span><?php echo htmlspecialchars($ev['organizer']); ?></span> ·
                            <span><?php echo htmlspecialchars($ev['faculty']); ?> - <?php echo htmlspecialchars($ev['study_program']); ?></span> ·
                            <span><?php echo htmlspecialchars($ev['date']); ?> <?php echo htmlspecialchars($ev['time']); ?></span> ·
                            <span><?php echo htmlspecialchars($ev['location']); ?></span>
                        </p>
                        <p class="event-meta">
                            Dibuat oleh: <?php echo htmlspecialchars($ev['username']); ?>
                        </p>
                        <?php if (!empty($ev['rejected_reason'])): ?>
                            <p class="event-reject-reason">
                                Alasan ditolak: <?php echo htmlspecialchars($ev['rejected_reason']); ?>
                            </p>
                        <?php endif; ?>
                    </div>

                    <div class="event-actions">
                        <span class="status-badge status-<?php echo htmlspecialchars($ev['status']); ?>">
                            <?php echo ucfirst($ev['status']); ?>
                        </span>

                        <?php if ($ev['status'] === 'pending'): ?>
                            <form action="manage-events.php?filter=<?php echo urlencode($filter); ?>" method="post">
                                <input type="hidden" name="event_id" value="<?php echo (int)$ev['id']; ?>">
                                <input type="hidden" name="action" value="approve">
                                <button type="submit" class="btn-approve">Setujui</button>
                            </form>

                            <form action="manage-events.php?filter=<?php echo urlencode($filter); ?>" method="post" onsubmit="return confirmReject(this);">
                                <input type="hidden" name="event_id" value="<?php echo (int)$ev['id']; ?>">
                                <input type="hidden" name="action" value="reject">
                                <input type="hidden" name="reject_reason" value="">
                                <button type="submit" class="btn-reject">Tolak</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endwhile; ?>
        <?php else: ?>
            <div class="loading">
                <i class="fas fa-info-circle"></i>
                <p>Tidak ada event untuk filter ini.</p>
            </div>
        <?php endif; ?>
    </div>
</div>

        </div>
    </div>


    <!-- View Details Modal -->
    <div id="viewEventModal" class="modal">
        <div class="modal-content modal-large">
            <div class="modal-header">
                <h2><i class="fas fa-info-circle"></i> Detail Event</h2>
                <button class="modal-close" onclick="closeViewModal()">&times;</button>
            </div>
            <div class="modal-body" id="eventDetailsContent">
                <!-- Content will be loaded dynamically -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeViewModal()">Tutup</button>
            </div>
        </div>
    </div>


    <!-- Approve Modal -->
    <div id="approveModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2><i class="fas fa-check-circle"></i> Setujui Event</h2>
                <button class="modal-close">&times;</button>
            </div>
            <div class="modal-body">
                <div class="confirm-box success">
                    <i class="fas fa-question-circle"></i>
                    <p>Apakah Anda yakin ingin menyetujui event ini?</p>
                </div>
                <div class="event-preview" id="approveEventPreview"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" id="cancelApproveBtn">Batal</button>
                <button type="button" class="btn btn-success" id="confirmApproveBtn">
                    <i class="fas fa-check"></i> Setujui Event
                </button>
            </div>
        </div>
    </div>


    <!-- Reject Modal -->
    <div id="rejectModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2><i class="fas fa-times-circle"></i> Tolak Event</h2>
                <button class="modal-close">&times;</button>
            </div>
            <div class="modal-body">
                <div class="confirm-box danger">
                    <i class="fas fa-exclamation-triangle"></i>
                    <p>Event yang ditolak akan diberi notifikasi ke pembuat event</p>
                </div>
                <div class="event-preview" id="rejectEventPreview"></div>
                <div class="form-group">
                    <label for="rejectReason">Alasan Penolakan *</label>
                    <textarea id="rejectReason" rows="4" required
                        placeholder="Jelaskan alasan penolakan event ini..."></textarea>
                    <small class="form-hint">Alasan ini akan dilihat oleh pembuat event</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" id="cancelRejectBtn">Batal</button>
                <button type="button" class="btn btn-danger" id="confirmRejectBtn">
                    <i class="fas fa-times"></i> Tolak Event
                </button>
            </div>
        </div>
    </div>


    <!-- Delete Confirmation Modal -->
    <div id="deleteModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2><i class="fas fa-trash"></i> Hapus Event</h2>
                <button class="modal-close">&times;</button>
            </div>
            <div class="modal-body">
                <div class="confirm-box danger">
                    <i class="fas fa-exclamation-triangle"></i>
                    <p><strong>Peringatan!</strong> Event yang dihapus tidak dapat dikembalikan.</p>
                </div>
                <div class="event-preview" id="deleteEventPreview"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" id="cancelDeleteBtn">Batal</button>
                <button type="button" class="btn btn-danger" id="confirmDeleteBtn">
                    <i class="fas fa-trash"></i> Hapus Permanen
                </button>
            </div>
        </div>
    </div>


</body>


</html>


