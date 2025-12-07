<?php
session_start();
include "config/db_connection.php";

$errors = [];
$success = "";
$redirectURL = "";

// ======================================================
// PROSES LOGIN
// ======================================================
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email    = trim($_POST['email']);
    $password = trim($_POST['password']);

    if ($email === "" || $password === "") {
        $errors[] = "Email dan password wajib diisi.";
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Format email tidak valid.";
    }

    // Jika tidak ada error → cek user
    if (empty($errors)) {

        $stmt = $conn->prepare("SELECT id, username, password, role FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();

        $result = $stmt->get_result();

        // Jika user ditemukan
        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();

            // Cek password
            if (password_verify($password, $user['password'])) {

                // SET SESSION LOGIN
                $_SESSION['user_id']   = $user['id'];
                $_SESSION['username']  = $user['username'];
                $_SESSION['role']      = $user['role'];
                $_SESSION['logged_in'] = true;

                $success = "Login berhasil! Mengarahkan...";

                // Redirect berdasarkan role
                $redirectURL = ($user['role'] === "admin")
                    ? "admin/dashboard.php"
                    : "index.php";

            } else {
                $errors[] = "Password salah.";
            }

        } else {
            $errors[] = "Email tidak ditemukan.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Udayana Event</title>

    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>

<body class="auth-page">

    <div class="auth-container">
        <div class="auth-card">

            <div class="auth-header">
                <i class="fas fa-right-to-bracket"></i>
                <h1>Masuk ke Akun</h1>
                <p>Login untuk melanjutkan</p>
            </div>

            <!-- ERROR -->
            <?php if (!empty($errors)): ?>
            <div class="alert alert-error" style="display: block;">
                <?php foreach ($errors as $e): ?>
                <p><?= $e ?></p>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <!-- SUCCESS -->
            <?php if ($success): ?>
            <div class="alert alert-success" style="display: block;">
                <p><?= $success ?></p>
            </div>

            <script>
            setTimeout(() => {
                window.location.href = "<?= $redirectURL ?>";
            }, 1500);
            </script>
            <?php endif; ?>


            <form class="auth-form" method="POST">

                <div class="form-group">
                    <label>Email</label>
                    <div class="input-group">
                        <i class="fas fa-envelope"></i>
                        <input type="email" name="email" placeholder="Email terdaftar" required>
                    </div>
                </div>

                <div class="form-group">
                    <label>Password</label>
                    <div class="input-group">
                        <input type="password" name="password" placeholder="Masukkan password" required>
                        <i class="fas fa-eye toggle-password"></i>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary btn-block">
                    <span class="btn-text">Masuk</span>
                </button>
            </form>

            <div class="auth-footer">
                <p>Belum punya akun? <a href="register.php">Daftar di sini</a></p>
                <a href="index.php" class="back-link"><i class="fas fa-arrow-left"></i> Kembali ke beranda</a>
            </div>

        </div>
    </div>

</body>

</html>