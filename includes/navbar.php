<?php
// =====================================================
// HP COMPUTER
// FILE: includes/navbar.php
// CHUC NANG: THANH DIEU HUONG HE THONG
// =====================================================

$hoTen = $_SESSION['ho_ten'] ?? 'Chưa đăng nhập';
$tenVaiTro = $_SESSION['ten_vai_tro'] ?? 'Chưa xác định';
$maVaiTro = (int) ($_SESSION['ma_vai_tro'] ?? 0);

// =====================================================
// KHOI TAO CSRF TOKEN
// =====================================================

if (
    !isset($_SESSION['csrf_token']) ||
    !is_string($_SESSION['csrf_token']) ||
    $_SESSION['csrf_token'] === ''
) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

// =====================================================
// KIEM TRA QUYEN DOI TRA
// =====================================================

$canViewReturns = function_exists('co_quyen')
    && co_quyen('return.view');

// =====================================================
// DUONG DAN
// =====================================================

$baseUrl = rtrim(BASE_URL, '/');
$logoUrl = $baseUrl . '/assets/images/logo.png';

// =====================================================
// CAC VAI TRO DUOC DOI MAT KHAU CA NHAN
// =====================================================

$canChangePassword = in_array(
    $maVaiTro,
    [1, 3, 4, 5, 6],
    true
);

?>

<header class="topbar">

    <div class="topbar-left">

        <button
            class="btn-toggle-sidebar"
            id="sidebarToggle"
            type="button"
            aria-label="Đóng hoặc mở menu"
        >
            <i class="bi bi-list"></i>
        </button>

        <!-- LOGO HP COMPUTER -->
        <a
            href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/index.php"
            class="brand"
            aria-label="HP Computer - Trang chủ"
        >
            <span class="brand-logo-wrap">

                <img
                    src="<?= htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') ?>?v=2"
                    alt="HP Computer"
                    class="brand-logo"
                >

            </span>

            <span class="brand-name">
                HP COMPUTER
            </span>

        </a>

    </div>

    <div class="topbar-right">

        <!-- NGAY HIEN TAI -->
        <div class="topbar-date">

            <i class="bi bi-calendar3"></i>

            <?= date('d/m/Y') ?>

        </div>

        <!-- CHUC NANG DOI TRA -->
        <?php if ($canViewReturns): ?>

            <a
                href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/returns.php"
                class="btn btn-outline-primary btn-sm"
            >

                <i class="bi bi-arrow-left-right me-1"></i>

                Đổi trả hàng

            </a>

        <?php endif; ?>

        <!-- THONG TIN NGUOI DUNG -->
        <div class="admin-profile">

            <div class="admin-avatar">

                <i class="bi bi-person-fill"></i>

            </div>

            <div class="admin-info">

                <strong>
                    <?= htmlspecialchars($hoTen, ENT_QUOTES, 'UTF-8') ?>
                </strong>

                <small>
                    <?= htmlspecialchars($tenVaiTro, ENT_QUOTES, 'UTF-8') ?>
                </small>

            </div>

            <!-- DOI MAT KHAU -->
            <?php if ($canChangePassword): ?>

                <a
                    href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/modules/users/change_password.php"
                    class="btn btn-outline-primary btn-sm ms-3"
                    title="Đổi mật khẩu cá nhân"
                >

                    <i class="bi bi-key me-1"></i>

                    Đổi mật khẩu

                </a>

            <?php endif; ?>

            <!-- DANG XUAT -->
            <form
                action="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/logout.php"
                method="POST"
                class="ms-2"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"
                >

                <button
                    type="submit"
                    class="btn btn-outline-secondary btn-sm"
                    onclick="return confirm('Bạn có chắc chắn muốn đăng xuất?');"
                >

                    <i class="bi bi-box-arrow-right me-1"></i>

                    Đăng xuất

                </button>

            </form>

        </div>

    </div>

</header>

<style>
/* =====================================================
   LOGO HP COMPUTER
===================================================== */

.brand {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    text-decoration: none;
}

.brand-logo-wrap {
    width: 42px;
    height: 42px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    overflow: hidden;
}

.brand-logo {
    width: 100%;
    height: 100%;
    object-fit: contain;
}

.brand-name {
    font-weight: 800;
    letter-spacing: .5px;
    white-space: nowrap;
}

/* =====================================================
   RESPONSIVE
===================================================== */

@media (max-width: 992px) {
    .topbar-right {
        gap: 8px;
    }

    .admin-profile {
        gap: 6px;
    }
}

@media (max-width: 576px) {

    .brand-logo-wrap {
        width: 34px;
        height: 34px;
    }

    .brand-name {
        font-size: 14px;
    }

    .topbar-date {
        display: none;
    }

    .admin-info {
        display: none;
    }

    .admin-profile {
        gap: 5px;
    }

    .admin-profile .btn {
        font-size: 12px;
        padding: 5px 7px;
    }
}
</style>
