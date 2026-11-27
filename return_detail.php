<?php
// =====================================================
// HP COMPUTER
// FILE: return_detail.php
// CHUC NANG: CHI TIET YEU CAU DOI TRA
// =====================================================

// =====================================================
// 1. KIEM TRA DANG NHAP
// =====================================================

require_once __DIR__ . '/includes/auth_check.php';

// =====================================================
// 2. NAP CAU HINH VA DATABASE
// =====================================================

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/permission_check.php';

// =====================================================
// 3. KIEM TRA QUYEN
// =====================================================

yeu_cau_quyen('return.view');

// =====================================================
// 4. KIEM TRA ID
// =====================================================

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    $_SESSION['error'] = 'Mã yêu cầu đổi trả không hợp lệ.';
    header('Location: ' . rtrim(BASE_URL, '/') . '/returns.php');
    exit;
}

// =====================================================
// 5. GIAO DIEN ADMIN
// =====================================================

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<div class="admin-layout">

    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <?php
        // =====================================================
        // 6. NOI DUNG CHI TIET
        // =====================================================

        require __DIR__ . '/modules/returns/detail.php';
        ?>

    </main>

</div>

<?php
// =====================================================
// 7. FOOTER
// =====================================================

require_once __DIR__ . '/includes/footer.php';
?>
