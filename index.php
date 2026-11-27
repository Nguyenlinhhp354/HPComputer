<?php
// =====================================================
// HP COMPUTER
// FILE: index.php
// CHUC NANG: DIEU HUONG TRANG CHU WEBSITE
// =====================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';

// =====================================================
// 1. KHACH CHUA DANG NHAP
//    -> HIEN THI TRANG CHU MUA BAN
// =====================================================

if (empty($_SESSION['ma_nguoi_dung'])) {
    header(
        'Location: ' . BASE_URL . '/modules/customers/index.php'
    );
    exit;
}

// =====================================================
// 2. KIEM TRA THONG TIN TAI KHOAN
// =====================================================

try {
    $stmt = $pdo->prepare("
        SELECT ma_nguoi_dung, ma_vai_tro, trang_thai, ho_ten
        FROM nguoi_dung
        WHERE ma_nguoi_dung = :ma_nguoi_dung
        LIMIT 1
    ");

    $stmt->execute([
        ':ma_nguoi_dung' => $_SESSION['ma_nguoi_dung']
    ]);

    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    // Tai khoan khong ton tai hoac khong hoat dong
    if (!$user || $user['trang_thai'] !== 'ACTIVE') {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $cookieParams = session_get_cookie_params();

            setcookie(
                session_name(),
                '',
                time() - 42000,
                $cookieParams['path'],
                $cookieParams['domain'],
                $cookieParams['secure'],
                $cookieParams['httponly']
            );
        }

        session_destroy();

        header('Location: ' . BASE_URL . '/login.php?error=account');
        exit;
    }

    // Cap nhat thong tin tai khoan
    $_SESSION['ma_vai_tro'] = (int)$user['ma_vai_tro'];
    $_SESSION['ho_ten'] = $user['ho_ten'];

    // =================================================
    // 3. KHACH HANG
    //    -> TRANG CHU MUA BAN
    // =================================================

    if ((int)$user['ma_vai_tro'] === 6) {
        header(
            'Location: ' . BASE_URL . '/modules/customers/index.php'
        );
        exit;
    }

    // =================================================
    // 4. NHAN VIEN / QUAN TRI
    //    -> KHU VUC QUAN TRI
    // =================================================

    require_once __DIR__ . '/includes/auth_check.php';

    $pageTitle = 'Tổng quan';

    require_once __DIR__ . '/includes/header.php';
    require_once __DIR__ . '/includes/navbar.php';
    ?>

    <div class="admin-layout">
        <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

        <main class="main-content">
            <?php require_once __DIR__ . '/modules/dashboard/index.php'; ?>
        </main>
    </div>

    <?php
    require_once __DIR__ . '/includes/footer.php';

} catch (PDOException $e) {
    error_log($e->getMessage());

    http_response_code(500);
    exit('Không thể kiểm tra tài khoản. Vui lòng thử lại sau.');
}
