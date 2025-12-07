<?php
session_start();
include "config/db_connection.php";

$errors = [];
$success = "";
$redirectURL = "";

// ======================================================
// PROSES FORM REGISTER
// ======================================================
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $username = trim($_POST['username']);
    $email    = trim($_POST['email']);
    $password = trim($_POST['password']);
    $confirm  = trim($_POST['confirmPassword']);

    // --------------------------------------------------
    // VALIDASI FORM
    // --------------------------------------------------
    if ($username === "" || $email === "" || $password === "" || $confirm === "") {
        $errors[] = "Semua field wajib diisi.";
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Format email tidak valid.";
    }

    if ($password !== $confirm) {
        $errors[] = "Password dan konfirmasi tidak cocok.";
    }

    if (strlen($password) < 6) {
        $errors[] = "Password minimal 6 karakter.";
    }

    // --------------------------------------------------
    // CEK EMAIL SUDAH DIGUNAKAN
    // --------------------------------------------------
    if (empty($errors)) {
        $checkEmail = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $checkEmail->bind_param("s", $email);
        $checkEmail->execute();
        $resEmail = $checkEmail->get_result();

        if ($resEmail->num_rows > 0) {
            $errors[] = "Email sudah terdaftar.";
        }
    }

    // --------------------------------------------------
    // CEK USERNAME SUDAH DIGUNAKAN
    // --------------------------------------------------
    if (empty($errors)) {
        $checkUsername = $conn->prepare("SELECT id FROM users WHERE username = ?");
        $checkUsername->bind_param("s", $username);
        $checkUsername->execute();
        $resUser = $checkUsername->get_result();

        if ($resUser->num_rows > 0) {
            $errors[] = "Username sudah digunakan.";
        }
    }

    // --------------------------------------------------
    // INSERT USER BARU
    // --------------------------------------------------
    if (empty($errors)) {

        $hashed = password_hash($password, PASSWORD_DEFAULT);
        $role = "user"; // Default role

        $stmt = $conn->prepare("
            INSERT INTO users (username, email, password, role, created_at)
            VALUES (?, ?, ?, ?, NOW())
        ");

        $stmt->bind_param("ssss", $username, $email, $hashed, $role);

        if ($stmt->execute()) {

            // ===========================================
            // AUTO LOGIN SETELAH REGISTER
            // ===========================================
            $_SESSION['user_id']   = $stmt->insert_id;
            $_SESSION['username']  = $username;
            $_SESSION['role']      = $role;
            $_SESSION['logged_in'] = true;

            $success = "Registrasi berhasil! Mengarahkan...";

            // Redirect sesuai role
            $redirectURL = ($role === "admin") ? "dashboard.php" : "index.php";
        } else {
            $errors[] = "Terjadi kesalahan pada server.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - Udayana Event</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>

<body class="auth-page">
    <div class="auth-container">
        <div class="auth-card">
            <div class="auth-header">
                <i class="fas fa-user-plus"></i>
                <h1>Buat Akun Baru</h1>
                <p>Daftar untuk membuat dan mengelola event</p>
            </div>

            <!-- ERROR MESSAGE -->
            <?php if (!empty($errors)): ?>
            <div class="alert alert-error" style="display: block;">
                <?php foreach ($errors as $e): ?>
                <p><?php echo $e; ?></p>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <!-- SUCCESS MESSAGE -->
            <?php if ($success): ?>
            <div class="alert alert-success" style="display: block;">
                <p><?php echo $success; ?></p>
            </div>

            <script>
            setTimeout(() => {
                window.location.href = "<?php echo $redirectURL; ?>";
            }, 1500);
            </script>
            <?php endif; ?>

            <form class="auth-form" method="POST">

                <div class="form-group">
                    <label>Username</label>
                    <div class="input-group">
                        <i class="fas fa-user"></i>
                        <input type="text" name="username" minlength="4" placeholder="Minimal 4 karakter" required>
                    </div>
                </div>

                <div class="form-group">
                    <label>Email</label>
                    <div class="input-group">
                        <i class="fas fa-envelope"></i>
                        <input type="email" name="email" placeholder="contoh@email.com" required>
                    </div>
                </div>

                <div class="form-group">
                    <label>Password</label>
                    <div class="input-group">
                        <input type="password" name="password" minlength="6" placeholder="Minimal 6 karakter" required>
                        <i class="fas fa-eye toggle-password"></i>
                    </div>
                </div>

                <div class="form-group">
                    <label>Konfirmasi Password</label>
                    <div class="input-group">
                        <input type="password" name="confirmPassword" placeholder="Masukkan password yang sama"
                            required>
                        <i class="fas fa-eye toggle-password"></i>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary btn-block">
                    <span class="btn-text">Daftar Sekarang</span>
                </button>
            </form>

            <div class="auth-footer">
                <p>Sudah punya akun? <a href="login.php">Masuk di sini</a></p>
                <a href="index.php" class="back-link"><i class="fas fa-arrow-left"></i> Kembali ke beranda</a>
            </div>
        </div>
    </div>


</body>

</html>