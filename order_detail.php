<?php

// =====================================================
// HP COMPUTER
// FILE: order_detail.php
// CHUC NANG: CHI TIET DON HANG
// =====================================================

require_once __DIR__ . '/includes/auth_check.php';

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';

// Kiem tra quyen truoc khi xuat HTML
require_once __DIR__ . '/includes/permission_check.php';

yeu_cau_quyen('orders.view');

$pageTitle = 'Chi tiết đơn hàng';

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';

?>

<div class="admin-layout">

    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <?php require __DIR__ . '/modules/orders/order_detail.php'; ?>

    </main>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
