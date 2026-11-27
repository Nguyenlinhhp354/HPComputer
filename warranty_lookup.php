<?php
// =====================================================
// HP COMPUTER
// FILE: warranty_lookup.php
// CHUC NANG: TRA CUU HAN BAO HANH (NV KY THUAT)
// =====================================================

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/permission_check.php';

yeu_cau_quyen('warranty.view');

$pageTitle = 'Tra cứu bảo hành';

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<div class="admin-layout">

    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <?php require __DIR__ . '/modules/warranty/lookup.php'; ?>

    </main>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
