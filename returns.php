<?php
// =====================================================
// HP COMPUTER
// FILE: returns.php
// CHUC NANG: QUAN LY YEU CAU DOI TRA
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
// 4. GIAO DIEN ADMIN
// =====================================================

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';

// =====================================================
// 5. KHUNG LAYOUT ADMIN
// =====================================================

?>

<div class="admin-layout">

    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <?php
        // =====================================================
        // 6. NOI DUNG QUAN LY DOI TRA
        // =====================================================

        require_once __DIR__ . '/modules/returns/index.php';
        ?>

    </main>

</div>

<?php

// =====================================================
// 7. FOOTER
// =====================================================

require_once __DIR__ . '/includes/footer.php';

?>
