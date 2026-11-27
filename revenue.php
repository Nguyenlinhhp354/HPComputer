<?php
// =====================================================
// HP COMPUTER
// FILE: revenue.php
// CHUC NANG: BAO CAO DOANH THU
// =====================================================

require_once __DIR__ . '/includes/auth_check.php';

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/permission_check.php';

// Kiểm tra quyền xem báo cáo
yeu_cau_quyen('reports.view');

if (!isset($pdo) || !($pdo instanceof PDO)) {
    die('Lỗi: Không thể kết nối cơ sở dữ liệu.');
}

$pageTitle = 'Báo cáo doanh thu';

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<div class="admin-layout">

    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <?php require_once __DIR__ . '/modules/reports/revenue.php'; ?>

    </main>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
