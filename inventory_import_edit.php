<?php
// =====================================================
// HP COMPUTER
// FILE: inventory_import_edit.php
// CHUC NANG: TRANG CHINH SUA PHIEU NHAP
// =====================================================

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/permission_check.php';

// Phải có quyền xem kho và nhập kho
yeu_cau_quyen('inventory.view');
yeu_cau_quyen('inventory.import');

$pageTitle = 'Chỉnh sửa phiếu nhập kho';

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<div class="admin-layout">

    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <?php
        require __DIR__ . '/modules/inventory/imports/edit.php';
        ?>

    </main>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
