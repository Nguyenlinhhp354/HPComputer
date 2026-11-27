<?php
// =====================================================
// HP COMPUTER
// FILE: includes/sidebar.php
// CHUC NANG: SIDEBAR HIEN THI THEO PHAN QUYEN RBAC
// =====================================================

$currentPage = basename($_SERVER['PHP_SELF']);

require_once __DIR__ . '/permission_check.php';

$baseUrl = rtrim(BASE_URL, '/');

// =====================================================
// KIEM TRA QUYEN HIEN THI NHOM MENU
// =====================================================

$coNhomQuanTri =
    co_quyen('users.view') ||
    co_quyen('permissions.view');

$coNhomDanhMuc =
    co_quyen('products.view') ||
    co_quyen('categories.view') ||
    co_quyen('brands.view') ||
    co_quyen('suppliers.view') ||
    co_quyen('inventory.view');

$coNhomKinhDoanh =
    co_quyen('customers.view') ||
    co_quyen('orders.view') ||
    co_quyen('promotions.view');

$coNhomHauMai =
    co_quyen('warranty.view') ||
    co_quyen('return.view');

$coNhomBaoCao =
    co_quyen('reports.view');

?>

<aside class="sidebar" id="sidebar">

    <div class="sidebar-heading">
        QUẢN LÝ HỆ THỐNG
    </div>

    <nav class="sidebar-menu">

        <!-- =================================================
             1. TONG QUAN
        ================================================== -->

        <?php if (co_quyen('dashboard.view')): ?>

            <a href="<?= $baseUrl ?>/index.php"
               class="menu-item <?= $currentPage === 'index.php' ? 'active' : '' ?>">

                <i class="bi bi-speedometer2"></i>
                <span>Tổng quan</span>

            </a>

        <?php endif; ?>


        <!-- =================================================
             2. QUAN TRI HE THONG
        ================================================== -->

        <?php if ($coNhomQuanTri): ?>

            <div class="sidebar-heading">
                QUẢN TRỊ HỆ THỐNG
            </div>

        <?php endif; ?>


        <?php if (co_quyen('users.view')): ?>

            <a href="<?= $baseUrl ?>/users.php"
               class="menu-item <?= $currentPage === 'users.php' ? 'active' : '' ?>">

                <i class="bi bi-people"></i>
                <span>Quản lý tài khoản</span>

            </a>

        <?php endif; ?>


        <?php if (co_quyen('permissions.view')): ?>

            <a href="<?= $baseUrl ?>/permissions.php"
               class="menu-item <?= $currentPage === 'permissions.php' ? 'active' : '' ?>">

                <i class="bi bi-shield-lock"></i>
                <span>Phân quyền hệ thống</span>

            </a>

        <?php endif; ?>


        <!-- =================================================
             3. DANH MUC QUAN LY
        ================================================== -->

        <?php if ($coNhomDanhMuc): ?>

            <div class="sidebar-heading">
                DANH MỤC QUẢN LÝ
            </div>

        <?php endif; ?>


        <?php if (co_quyen('products.view')): ?>

            <a href="<?= $baseUrl ?>/products.php"
               class="menu-item <?= $currentPage === 'products.php' ? 'active' : '' ?>">

                <i class="bi bi-box-seam"></i>
                <span>Quản lý sản phẩm</span>

            </a>

        <?php endif; ?>


        <?php if (co_quyen('categories.view')): ?>

            <a href="<?= $baseUrl ?>/categories.php"
               class="menu-item <?= $currentPage === 'categories.php' ? 'active' : '' ?>">

                <i class="bi bi-tags"></i>
                <span>Danh mục sản phẩm</span>

            </a>

        <?php endif; ?>


        <?php if (co_quyen('brands.view')): ?>

            <a href="<?= $baseUrl ?>/brands.php"
               class="menu-item <?= $currentPage === 'brands.php' ? 'active' : '' ?>">

                <i class="bi bi-award"></i>
                <span>Thương hiệu</span>

            </a>

        <?php endif; ?>


        <?php if (co_quyen('suppliers.view')): ?>

            <a href="<?= $baseUrl ?>/suppliers.php"
               class="menu-item <?= $currentPage === 'suppliers.php' ? 'active' : '' ?>">

                <i class="bi bi-truck"></i>
                <span>Nhà cung cấp</span>

            </a>

        <?php endif; ?>


        <?php if (co_quyen('inventory.view')): ?>

            <a href="<?= $baseUrl ?>/inventory.php"
               class="menu-item <?= $currentPage === 'inventory.php' ? 'active' : '' ?>">

                <i class="bi bi-boxes"></i>
                <span>Quản lý kho</span>

            </a>

        <?php endif; ?>


        <!-- =================================================
             4. KINH DOANH
        ================================================== -->

        <?php if ($coNhomKinhDoanh): ?>

            <div class="sidebar-heading">
                KINH DOANH
            </div>

        <?php endif; ?>


        <?php if (co_quyen('customers.view')): ?>

            <a href="<?= $baseUrl ?>/customers.php"
               class="menu-item <?= $currentPage === 'customers.php' ? 'active' : '' ?>">

                <i class="bi bi-person-lines-fill"></i>
                <span>Khách hàng</span>

            </a>

        <?php endif; ?>


        <?php if (co_quyen('orders.view')): ?>

            <a href="<?= $baseUrl ?>/orders.php"
               class="menu-item <?= in_array($currentPage, ['orders.php', 'order_detail.php'], true) ? 'active' : '' ?>">

                <i class="bi bi-receipt"></i>
                <span>Đơn hàng</span>

            </a>

        <?php endif; ?>


        <?php if (co_quyen('promotions.view')): ?>

            <a href="<?= $baseUrl ?>/promotions.php"
               class="menu-item <?= $currentPage === 'promotions.php' ? 'active' : '' ?>">

                <i class="bi bi-megaphone"></i>
                <span>Khuyến mãi</span>

            </a>

        <?php endif; ?>


        <!-- =================================================
             5. BAO HANH VA DOI TRA
        ================================================== -->

        <?php if ($coNhomHauMai): ?>

            <div class="sidebar-heading">
                HẬU MÃI &amp; BẢO HÀNH
            </div>

        <?php endif; ?>


        <?php if (co_quyen('warranty.view')): ?>

            <a href="<?= $baseUrl ?>/warranty.php"
               class="menu-item <?= in_array($currentPage, ['warranty.php', 'warranty_detail.php', 'warranty_lookup.php', 'warranty_create.php'], true) ? 'active' : '' ?>">

                <i class="bi bi-shield-check"></i>
                <span>Bảo hành</span>

            </a>

        <?php endif; ?>


        <?php if (co_quyen('return.view')): ?>

            <a href="<?= $baseUrl ?>/returns.php"
               class="menu-item <?= in_array($currentPage, ['returns.php', 'return_detail.php'], true) ? 'active' : '' ?>">

                <i class="bi bi-arrow-left-right"></i>
                <span>Yêu cầu đổi trả</span>

            </a>

        <?php endif; ?>


        <!-- =================================================
             6. BAO CAO THONG KE
        ================================================== -->

        <?php if ($coNhomBaoCao): ?>

            <div class="sidebar-heading">
                BÁO CÁO
            </div>

            <a href="<?= $baseUrl ?>/reports.php"
                class="menu-item <?= $currentPage === 'reports.php' ? 'active' : '' ?>">

                <i class="bi bi-bar-chart"></i>
                <span>Thống kê báo cáo</span>

            </a>

        <?php endif; ?>

    </nav>

    <div class="sidebar-bottom">
        <i class="bi bi-pc-display-horizontal"></i>
        <span>HP COMPUTER MANAGEMENT</span>
    </div>

</aside>
