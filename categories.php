<?php
// =====================================================
// HP COMPUTER
// FILE: categories.php
// CHUC NANG: DIEU HUONG QUAN LY DANH MUC
// =====================================================

// =====================================================
// 1. KHOI TAO HE THONG
// =====================================================

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/permission_check.php';

// =====================================================
// 2. XAC DINH ACTION
// =====================================================

$action = $_GET['action'] ?? 'index';

if (!is_string($action)) {
    http_response_code(400);
    exit('Tham số chức năng không hợp lệ.');
}

$allowedActions = [
    'index',
    'create',
    'edit',
    'toggle'
];

if (!in_array($action, $allowedActions, true)) {
    http_response_code(404);
    exit('Không tìm thấy chức năng.');
}

// =====================================================
// 3. KIEM TRA PHAN QUYEN
// =====================================================

switch ($action) {

    // Xem danh sách
    case 'index':
        yeu_cau_quyen('categories.view');
        break;

    // Thêm danh mục
    case 'create':
        yeu_cau_quyen('categories.create');
        break;

    // Sửa danh mục
    case 'edit':
        yeu_cau_quyen('categories.edit');
        break;

    // Ngừng hoạt động / Kích hoạt danh mục
    case 'toggle':
        yeu_cau_quyen('categories.delete');
        break;

    default:
        http_response_code(404);
        exit('Không tìm thấy chức năng.');
}

// =====================================================
// 4. KHAI BAO MODULE
// =====================================================

$modules = [
    'index' => __DIR__ . '/modules/categories/index.php',

    'create' => __DIR__ . '/modules/categories/create.php',

    'edit' => __DIR__ . '/modules/categories/edit.php',

    'toggle' => __DIR__ . '/modules/categories/toggle.php'
];

// =====================================================
// 5. TIEU DE TRANG
// =====================================================

$pageTitles = [
    'index' => 'Quản lý danh mục',

    'create' => 'Thêm danh mục',

    'edit' => 'Sửa danh mục',

    'toggle' => 'Cập nhật trạng thái danh mục'
];

$pageTitle = $pageTitles[$action];

// =====================================================
// 6. KIEM TRA FILE MODULE
// =====================================================

$moduleFile = $modules[$action];

if (!is_file($moduleFile)) {

    error_log(
        '[HPComputer Categories] Không tìm thấy module: '
        . $moduleFile
    );

    http_response_code(500);

    exit('Chức năng hiện chưa được cấu hình đầy đủ.');
}

// =====================================================
// 7. NAP MODULE
// =====================================================

// Sử dụng output buffering để tránh lỗi header already sent
ob_start();

try {

    require $moduleFile;

    $pageContent = ob_get_clean();

} catch (Throwable $e) {

    if (ob_get_level() > 0) {
        ob_end_clean();
    }

    error_log(
        '[HPComputer Categories Router] '
        . $e->getMessage()
        . ' tại '
        . $e->getFile()
        . ':'
        . $e->getLine()
    );

    http_response_code(500);

    exit('Đã xảy ra lỗi khi tải chức năng quản lý danh mục.');
}

// =====================================================
// 8. HIEN THI GIAO DIEN
// =====================================================

require_once __DIR__ . '/includes/header.php';

require_once __DIR__ . '/includes/navbar.php';

?>

<div class="admin-layout">

    <?php
    require_once __DIR__ . '/includes/sidebar.php';
    ?>

    <main class="main-content">

        <?= $pageContent ?>

    </main>

</div>

<?php

require_once __DIR__ . '/includes/footer.php';

?>
