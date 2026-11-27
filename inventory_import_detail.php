<?php

// =====================================================
// HP COMPUTER
// FILE: inventory_import_detail.php
// CHUC NANG: CHI TIET PHIEU NHAP KHO
// =====================================================

// 1. KIEM TRA DANG NHAP

require_once __DIR__ . '/includes/auth_check.php';

// 2. NAP CAU HINH VA DATABASE

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';

// 3. KIEM TRA QUYEN

require_once __DIR__ . '/includes/permission_check.php';

yeu_cau_quyen('inventory.view');

// 4. TIEU DE

$pageTitle = 'Chi tiết phiếu nhập kho';

// 5. GIAO DIEN ADMIN

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';

?>

<div class="admin-layout">

    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <?php
        require __DIR__ . '/modules/inventory/imports/detail.php';
        ?>

    </main>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
