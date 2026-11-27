<?php
// =====================================================
// HP COMPUTER
// FILE: brands.php
// CHUC NANG: DIEU HUONG QUAN LY THUONG HIEU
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

// Kiem tra quyen truoc khi xu ly
switch ($action) {

    case 'create':
        yeu_cau_quyen('brands.create');
        break;

    case 'edit':
        yeu_cau_quyen('brands.edit');
        break;

    case 'toggle':
        yeu_cau_quyen('brands.delete');
        break;

    default:
        yeu_cau_quyen('brands.view');
        break;
}

$pageTitles = [
    'index' => 'Quản lý thương hiệu',
    'create' => 'Thêm thương hiệu',
    'edit' => 'Cập nhật thương hiệu',
    'toggle' => 'Cập nhật trạng thái thương hiệu'
];

$pageTitle = $pageTitles[$action];

// Xu ly module truoc khi hien thi giao dien
// De cac lenh header('Location: ...') hoat dong
ob_start();

switch ($action) {

    case 'create':
        require __DIR__ . '/modules/brands/create.php';
        break;

    case 'edit':
        require __DIR__ . '/modules/brands/edit.php';
        break;

    case 'toggle':
        require __DIR__ . '/modules/brands/delete.php';
        break;

    default:
        require __DIR__ . '/modules/brands/index.php';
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
