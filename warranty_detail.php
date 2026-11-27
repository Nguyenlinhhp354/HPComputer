<?php

// =====================================================
// HP COMPUTER
// FILE: warranty_detail.php
// CHUC NANG: CHI TIET PHIEU BAO HANH
// =====================================================

// 1. KIEM TRA DANG NHAP
require_once __DIR__ . '/includes/auth_check.php';

// 2. NAP CAU HINH VA DATABASE
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';

// 3. KIEM TRA QUYEN TRUOC KHI XUAT HTML
require_once __DIR__ . '/includes/permission_check.php';

yeu_cau_quyen('warranty.view');

// 4. TIEU DE
$pageTitle = 'Chi tiết phiếu bảo hành';

// 5. NAP GIAO DIEN ADMIN
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';

?>

<div class="admin-layout">

    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <?php
        require __DIR__ . '/modules/warranty/detail.php';
        ?>

    </main>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
