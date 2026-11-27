<?php
// =====================================================
// HP COMPUTER
// FILE: inventory_history.php
// CHUC NANG: LICH SU BIEN DONG KHO
// =====================================================

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/permission_check.php';

// Kiểm tra quyền trước khi xuất HTML
yeu_cau_quyen('inventory.view');

$pageTitle = 'Lịch sử biến động kho';

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<div class="admin-layout">

    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <?php
        require __DIR__ . '/modules/inventory/history.php';
        ?>

    </main>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
