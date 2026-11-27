<?php
// =====================================================
// HP COMPUTER
// FILE: includes/header.php
// CHUC NANG: HEADER HTML VA KHAI BAO FAVICON
// =====================================================

if (!defined('APP_NAME')) {
    require_once __DIR__ . '/../config/app.php';
}

$baseUrl = rtrim(BASE_URL, '/');
$logoUrl = $baseUrl . '/assets/images/logo.png';
$pageTitle = $pageTitle ?? 'Trang quản trị';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
        <?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?>
        - <?= htmlspecialchars(APP_NAME, ENT_QUOTES, 'UTF-8') ?>
    </title>

    <!-- LOGO VA FAVICON -->
    <link rel="icon" type="image/png" href="<?= htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') ?>?v=2">
    <link rel="shortcut icon" type="image/png" href="<?= htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') ?>?v=2">
    <link rel="apple-touch-icon" href="<?= htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') ?>?v=2">

    <!-- BOOTSTRAP -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <!-- BOOTSTRAP ICONS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
          rel="stylesheet">

    <!-- CSS QUAN TRI -->
    <link rel="stylesheet"
          href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/assets/css/admin.css?v=2">
</head>
<body>
