<?php
// =====================================================
// HP COMPUTER - CUSTOMER LOGOUT
// FILE: modules/customers/logout.php
// CHUC NANG: DANG XUAT TAI KHOAN KHACH HANG
// =====================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Nap cau hinh ung dung
require_once __DIR__ . '/../../config/app.php';

// URL trang chu mua hang
$customerHomeUrl = rtrim(BASE_URL, '/') . '/modules/customers/index.php';

// Chi chap nhan POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $customerHomeUrl);
    exit;
}

// Kiem tra CSRF token
$submittedToken = $_POST['csrf_token'] ?? '';
$sessionToken = $_SESSION['customer_logout_csrf'] ?? '';

if (
    !is_string($submittedToken) ||
    !is_string($sessionToken) ||
    $submittedToken === '' ||
    $sessionToken === '' ||
    !hash_equals($sessionToken, $submittedToken)
) {
    header('Location: ' . $customerHomeUrl);
    exit;
}

// Chi xu ly dang xuat khach hang
if ((int)($_SESSION['ma_vai_tro'] ?? 0) !== 6) {
    header('Location: ' . $customerHomeUrl);
    exit;
}

// Xoa thong tin xac thuc tai khoan
unset(
    $_SESSION['ma_nguoi_dung'],
    $_SESSION['ma_vai_tro'],
    $_SESSION['ten_dang_nhap'],
    $_SESSION['ho_ten'],
    $_SESSION['email'],
    $_SESSION['ten_vai_tro'],
    $_SESSION['csrf_token'],
    $_SESSION['customer_logout_csrf']
);

// Doi session ID de han che session fixation
session_regenerate_id(true);

// Giu lai cac du lieu khong lien quan den dang nhap,
// vi du gio hang dang luu trong session.

// Chuyen ve trang chu mua hang
header('Location: ' . $customerHomeUrl);
exit;
