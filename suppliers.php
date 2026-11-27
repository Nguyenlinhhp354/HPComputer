<?php
// =====================================================
// HP COMPUTER
// FILE: suppliers.php
// CHUC NANG: DIEU HUONG QUAN LY NHA CUNG CAP
// =====================================================

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/permission_check.php';

$action = $_GET['action'] ?? 'index';

$allowedActions = [
    'index',
    'create',
    'edit',
    'toggle'
];

if (!in_array($action, $allowedActions, true)) {
    http_response_code(404);
    exit('Không tìm thấy chức năng yêu cầu.');
}

// Kiem tra quyen truy cap
switch ($action) {

    case 'create':
        yeu_cau_quyen('suppliers.create');
        break;

    case 'edit':
        yeu_cau_quyen('suppliers.edit');
        break;

    case 'toggle':
        yeu_cau_quyen('suppliers.delete');
        break;

    default:
        yeu_cau_quyen('suppliers.view');
        break;
}

// Tieu de trang
$pageTitles = [
    'index' => 'Quản lý nhà cung cấp',
    'create' => 'Thêm nhà cung cấp',
    'edit' => 'Cập nhật nhà cung cấp',
    'toggle' => 'Cập nhật trạng thái nhà cung cấp'
];

$pageTitle = $pageTitles[$action];

// Xu ly module truoc khi hien thi giao dien
ob_start();

switch ($action) {

    case 'create':
        require __DIR__ . '/modules/suppliers/create.php';
        break;

    case 'edit':
        require __DIR__ . '/modules/suppliers/edit.php';
        break;

    case 'toggle':
        require __DIR__ . '/modules/suppliers/delete.php';
        break;

    default:
        require __DIR__ . '/modules/suppliers/index.php';
        break;
}

$pageContent = ob_get_clean();

// Hien thi giao dien chung
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<div class="admin-layout">

    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <?= $pageContent ?>

    </main>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
