<?php
// =====================================================
// HP COMPUTER - CUSTOMER NAVBAR
// FILE: modules/customers/includes/navbar.php
// CHUC NANG: THANH DIEU HUONG KHACH HANG
// =====================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../../config/app.php';

$customerBase = rtrim(BASE_URL, '/');

$customerHomeUrl = $customerBase . '/modules/customers/index.php';
$customerAccountUrl = $customerBase . '/modules/customers/account.php';
$customerChangePasswordUrl = $customerBase . '/modules/customers/change_password.php';
$customerCartUrl = $customerBase . '/modules/customers/cart.php';
$customerProductsUrl = $customerBase . '/modules/customers/products.php';
$customerLogoUrl = $customerBase . '/assets/images/logo.png';

$customerName = $_SESSION['ho_ten'] ?? '';

$isCustomerLoggedIn = (
    !empty($_SESSION['ma_nguoi_dung']) &&
    (int)($_SESSION['ma_vai_tro'] ?? 0) === 6
);

// Tao CSRF token cho chuc nang dang xuat
if (
    $isCustomerLoggedIn &&
    empty($_SESSION['customer_logout_csrf'])
) {
    $_SESSION['customer_logout_csrf'] = bin2hex(random_bytes(32));
}
?>

<!-- =====================================================
     1. TOPBAR
===================================================== -->

<div class="customer-topbar">

    <div class="container d-flex justify-content-between flex-wrap gap-2">

        <span>
            <i class="bi bi-truck me-1"></i>
            Giao hàng toàn quốc
        </span>

        <span>
            <i class="bi bi-headset me-1"></i>
            Hỗ trợ khách hàng HP COMPUTER
        </span>

    </div>

</div>

<!-- =====================================================
     2. HEADER
===================================================== -->

<header class="customer-header">

    <div class="container">

        <div class="row align-items-center g-3">

            <!-- LOGO -->
            <div class="col-6 col-lg-3">

                <a href="<?= htmlspecialchars($customerHomeUrl, ENT_QUOTES, 'UTF-8') ?>"
                class="customer-logo"
                title="HP COMPUTER - Trang chủ">

                    <img
                        src="<?= htmlspecialchars($customerLogoUrl, ENT_QUOTES, 'UTF-8') ?>"
                        alt="HP COMPUTER"
                    >

                    <span class="customer-logo-content">
                        <span class="customer-logo-name">
                            <span class="logo-hp">HP</span>
                            <span class="logo-computer">COMPUTER</span>
                        </span>

                        <span class="customer-logo-slogan">
                            CÔNG NGHỆ TRONG TẦM TAY
                        </span>
                    </span>

                </a>

            </div>


            <!-- TIM KIEM -->
            <div class="col-12 col-lg-6 order-3 order-lg-2">

                <form action="<?= htmlspecialchars($customerProductsUrl, ENT_QUOTES, 'UTF-8') ?>"
                      method="GET"
                      class="customer-search">

                    <input
                        type="text"
                        name="q"
                        placeholder="Bạn muốn tìm sản phẩm nào?"
                        aria-label="Tìm kiếm sản phẩm"
                    >

                    <button type="submit">

                        <i class="bi bi-search"></i>

                        <span class="d-none d-sm-inline">
                            Tìm kiếm
                        </span>

                    </button>

                </form>

            </div>

            <!-- TAI KHOAN VA GIO HANG -->
            <div class="col-6 col-lg-3 order-2 order-lg-3">

                <div class="d-flex justify-content-end align-items-center gap-3 flex-wrap">

                    <?php if ($isCustomerLoggedIn): ?>

                        <!-- TAI KHOAN -->
                        <a href="<?= htmlspecialchars($customerAccountUrl, ENT_QUOTES, 'UTF-8') ?>"
                           class="header-action"
                           title="Tài khoản của tôi">

                            <i class="bi bi-person-circle"></i>

                            <span class="d-none d-md-inline">
                                <?= htmlspecialchars($customerName, ENT_QUOTES, 'UTF-8') ?>
                            </span>

                        </a>

                        <!-- DANG XUAT -->
                        <form action="<?= htmlspecialchars($customerBase, ENT_QUOTES, 'UTF-8') ?>/modules/customers/logout.php"
                              method="POST"
                              class="m-0">

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= htmlspecialchars($_SESSION['customer_logout_csrf'], ENT_QUOTES, 'UTF-8') ?>"
                            >

                            <button
                                type="submit"
                                class="header-action border-0 bg-transparent"
                                style="cursor: pointer;"
                                title="Đăng xuất"
                            >

                                <i class="bi bi-box-arrow-right"></i>

                                <span class="d-none d-md-inline">
                                    Đăng xuất
                                </span>

                            </button>

                        </form>

                    <?php else: ?>

                        <!-- DANG NHAP -->
                        <a href="<?= htmlspecialchars($customerBase, ENT_QUOTES, 'UTF-8') ?>/login.php"
                           class="header-action">

                            <i class="bi bi-person-circle"></i>

                            <span class="d-none d-md-inline">
                                Đăng nhập
                            </span>

                        </a>

                    <?php endif; ?>

                    <!-- GIO HANG -->
                    <a href="<?= htmlspecialchars($customerCartUrl, ENT_QUOTES, 'UTF-8') ?>"
                       class="header-action"
                       title="Giỏ hàng">

                        <i class="bi bi-cart3"></i>

                        <span class="d-none d-md-inline">
                            Giỏ hàng
                        </span>

                    </a>

                </div>

            </div>

        </div>

    </div>

</header>

<!-- =====================================================
     3. MENU DIEU HUONG
===================================================== -->

<nav class="navbar navbar-expand-lg customer-navbar">

    <div class="container">

        <!-- NUT MO MENU MOBILE -->
        <button
            class="navbar-toggler border-light"
            type="button"
            data-bs-toggle="collapse"
            data-bs-target="#customerMenu"
            aria-controls="customerMenu"
            aria-expanded="false"
            aria-label="Mở menu"
        >

            <i class="bi bi-list text-white fs-3"></i>

        </button>

        <div class="collapse navbar-collapse" id="customerMenu">

            <ul class="navbar-nav">

                <!-- TRANG CHU -->
                <li class="nav-item">

                    <a class="nav-link"
                       href="<?= htmlspecialchars($customerHomeUrl, ENT_QUOTES, 'UTF-8') ?>">

                        <i class="bi bi-house-door me-1"></i>
                        Trang chủ

                    </a>

                </li>

                <!-- SAN PHAM -->
                <li class="nav-item">

                    <a class="nav-link"
                       href="<?= htmlspecialchars($customerProductsUrl, ENT_QUOTES, 'UTF-8') ?>">

                        <i class="bi bi-grid me-1"></i>
                        Sản phẩm

                    </a>

                </li>

                <!-- KHUYEN MAI -->
                <li class="nav-item">

                    <a class="nav-link"
                       href="<?= htmlspecialchars($customerBase, ENT_QUOTES, 'UTF-8') ?>/modules/customers/promotions.php">

                        <i class="bi bi-tag me-1"></i>
                        Khuyến mãi

                    </a>

                </li>

                <?php if ($isCustomerLoggedIn): ?>

                    <!-- DON HANG -->
                    <li class="nav-item">

                        <a class="nav-link"
                           href="<?= htmlspecialchars($customerBase, ENT_QUOTES, 'UTF-8') ?>/modules/customers/orders.php">

                            <i class="bi bi-receipt me-1"></i>
                            Đơn hàng của tôi

                        </a>

                    </li>

                    <!-- DOI TRA -->
                    <li class="nav-item">

                        <a class="nav-link"
                           href="<?= htmlspecialchars($customerBase, ENT_QUOTES, 'UTF-8') ?>/modules/customers/return.php">

                            <i class="bi bi-arrow-left-right me-1"></i>
                            Đổi trả hàng

                        </a>

                    </li>

                    <!-- BAO HANH -->
                    <li class="nav-item">

                        <a class="nav-link"
                           href="<?= htmlspecialchars($customerBase, ENT_QUOTES, 'UTF-8') ?>/modules/customers/warranty.php">

                            <i class="bi bi-shield-check me-1"></i>
                            Bảo hành

                        </a>

                    </li>

                    <!-- DOI MAT KHAU -->
                    <li class="nav-item">

                        <a class="nav-link"
                           href="<?= htmlspecialchars($customerChangePasswordUrl, ENT_QUOTES, 'UTF-8') ?>">

                            <i class="bi bi-key me-1"></i>
                            Đổi mật khẩu

                        </a>

                    </li>

                <?php endif; ?>

                <!-- MAY TINH -->
                <li class="nav-item">

                    <a class="nav-link"
                       href="<?= htmlspecialchars($customerProductsUrl, ENT_QUOTES, 'UTF-8') ?>?category=computer">

                        <i class="bi bi-pc me-1"></i>
                        Máy tính

                    </a>

                </li>

                <!-- PHU KIEN -->
                <li class="nav-item">

                    <a class="nav-link"
                       href="<?= htmlspecialchars($customerProductsUrl, ENT_QUOTES, 'UTF-8') ?>?category=accessory">

                        <i class="bi bi-keyboard me-1"></i>
                        Phụ kiện

                    </a>

                </li>

            </ul>

        </div>

    </div>

</nav>
