<?php
// =====================================================
// HP COMPUTER
// FILE: inventory_serial_detail.php
// CHUC NANG: CHI TIET SERIAL SAN PHAM
// =====================================================

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/permission_check.php';

// Kiểm tra quyền trước khi xuất HTML
yeu_cau_quyen('inventory.view');

$pageTitle = 'Chi tiết serial sản phẩm';

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<div class="admin-layout">

    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <?php
        require __DIR__ . '/modules/inventory/serials/detail.php';
        ?>

    </main>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
