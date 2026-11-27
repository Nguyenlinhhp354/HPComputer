<?php
// =====================================================
// HP COMPUTER - CUSTOMER HEADER
// FILE: modules/customers/includes/header.php
// CHUC NANG: HEADER HTML VA CSS DUNG CHUNG
// =====================================================

if (!isset($pageTitle)) {
    $pageTitle = 'Cửa hàng máy tính';
}

require_once __DIR__ . '/../../../config/app.php';

$customerBase = rtrim(BASE_URL, '/');
$customerLogoUrl = $customerBase . '/assets/images/logo.png';
$customerHomeUrl = $customerBase . '/modules/customers/index.php';
?>

<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
        <?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?> - HP COMPUTER
    </title>

    <!-- FAVICON -->
    <link rel="icon"
          type="image/png"
          href="<?= htmlspecialchars($customerLogoUrl, ENT_QUOTES, 'UTF-8') ?>">

    <!-- BOOTSTRAP CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <!-- BOOTSTRAP ICONS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
          rel="stylesheet">

    <style>
        :root {
            --hp-primary: #123b70;
            --hp-secondary: #0878d1;
            --hp-dark: #10243e;
            --hp-light: #f4f7fb;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: var(--hp-light);
            color: #263445;
        }

        a {
            text-decoration: none;
        }

        /* =================================================
           1. TOPBAR
        ================================================= */

        .customer-topbar {
            background: var(--hp-dark);
            color: #fff;
            font-size: 13px;
            padding: 8px 0;
        }

        /* =================================================
           2. HEADER
        ================================================= */

        .customer-header {
            background: #fff;
            border-bottom: 1px solid #e8edf3;
            padding: 14px 0;
        }

                /* LOGO HP COMPUTER */
        .customer-logo {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            max-width: 100%;
            text-decoration: none;
            color: #123b70;
            transition: .2s ease;
        }

        .customer-logo:hover {
            opacity: .85;
        }

        .customer-logo img {
            display: block;
            width: 62px;
            height: 62px;
            object-fit: contain;
            flex-shrink: 0;
        }

        .customer-logo-content {
            display: flex;
            flex-direction: column;
            justify-content: center;
            min-width: 0;
        }

        .customer-logo-name {
            display: flex;
            align-items: baseline;
            gap: 5px;
            line-height: 1.1;
            white-space: nowrap;
        }

        .logo-hp {
            color: #123b70;
            font-size: 27px;
            font-weight: 900;
            letter-spacing: -1px;
        }

        .logo-computer {
            color: #0878d1;
            font-size: 21px;
            font-weight: 800;
            letter-spacing: .3px;
        }

        .customer-logo-slogan {
            margin-top: 5px;
            color: #718096;
            font-size: 9px;
            font-weight: 700;
            letter-spacing: 1px;
            white-space: nowrap;
        }

        @media (max-width: 400px) {
            .customer-logo {
                gap: 6px;
            }

            .customer-logo img {
                width: 42px;
                height: 42px;
            }

            .logo-hp {
                font-size: 21px;
            }

            .logo-computer {
                font-size: 15px;
            }

            .customer-logo-slogan {
                font-size: 7px;
                letter-spacing: .4px;
            }
        }

        .customer-logo:hover {
            opacity: .85;
        }

        /* =================================================
           3. SEARCH
        ================================================= */

        .customer-search {
            display: flex;
            width: 100%;
            border: 2px solid var(--hp-secondary);
            border-radius: 7px;
            overflow: hidden;
        }

        .customer-search input {
            border: 0;
            outline: none;
            padding: 11px 14px;
            width: 100%;
            min-width: 0;
        }

        .customer-search button {
            border: 0;
            background: var(--hp-secondary);
            color: #fff;
            padding: 0 20px;
            white-space: nowrap;
        }

        .customer-search button:hover {
            background: var(--hp-primary);
        }

        /* =================================================
           4. HEADER ACTIONS
        ================================================= */

        .header-action {
            color: #34465b;
            font-size: 14px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            white-space: nowrap;
        }

        .header-action i {
            font-size: 22px;
            color: var(--hp-primary);
        }

        .header-action:hover {
            color: var(--hp-secondary);
        }

        .header-action:hover i {
            color: var(--hp-secondary);
        }

        /* =================================================
           5. NAVBAR
        ================================================= */

        .customer-navbar {
            background: var(--hp-primary);
        }

        .customer-navbar .navbar-nav {
            list-style: none;
            margin: 0;
            padding: 0;
        }

        .customer-navbar .nav-link {
            color: #fff;
            font-size: 14px;
            font-weight: 600;
            padding: 13px 14px;
            white-space: nowrap;
        }

        .customer-navbar .nav-link:hover,
        .customer-navbar .nav-link:focus,
        .customer-navbar .nav-link.active {
            background: rgba(255, 255, 255, .12);
            color: #fff;
        }

        .customer-navbar .navbar-toggler {
            padding: 5px 10px;
            box-shadow: none;
        }

        /* =================================================
           6. MAIN CONTENT
        ================================================= */

        .customer-main {
            min-height: 500px;
            padding: 25px 0 45px;
        }

        /* =================================================
           7. HOME BANNER
        ================================================= */

        .home-banner {
            background: linear-gradient(120deg, #102e57, #0878d1);
            border-radius: 13px;
            min-height: 300px;
            color: #fff;
            padding: 45px;
            display: flex;
            align-items: center;
            overflow: hidden;
            position: relative;
        }

        .home-banner-content {
            position: relative;
            z-index: 1;
            max-width: 600px;
        }

        .home-banner h1 {
            font-size: 38px;
            font-weight: 800;
            line-height: 1.25;
        }

        .home-banner p {
            color: #e2efff;
            line-height: 1.7;
        }

        .banner-decoration {
            position: absolute;
            right: 8%;
            top: 50%;
            transform: translateY(-50%);
            font-size: 175px;
            color: rgba(255, 255, 255, .13);
        }

        /* =================================================
           8. SECTION HEADING
        ================================================= */

        .section-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin: 32px 0 17px;
        }

        .section-heading h2 {
            font-size: 22px;
            font-weight: 800;
            color: var(--hp-dark);
            margin: 0;
        }

        .section-heading a {
            color: var(--hp-secondary);
            font-size: 14px;
            font-weight: 600;
        }

        /* =================================================
           9. CATEGORY CARD
        ================================================= */

        .category-card {
            display: block;
            background: #fff;
            color: var(--hp-dark);
            border: 1px solid #e9eef5;
            border-radius: 10px;
            padding: 22px 12px;
            text-align: center;
            height: 100%;
            transition: .2s;
        }

        .category-card:hover {
            border-color: var(--hp-secondary);
            transform: translateY(-3px);
            color: var(--hp-secondary);
            box-shadow: 0 5px 18px rgba(0, 0, 0, .06);
        }

        .category-card i {
            display: block;
            font-size: 31px;
            color: var(--hp-secondary);
            margin-bottom: 10px;
        }

        .category-card span {
            font-weight: 700;
            font-size: 14px;
        }

        /* =================================================
           10. PRODUCT CARD
        ================================================= */

        .product-card {
            background: #fff;
            border: 1px solid #e8edf3;
            border-radius: 10px;
            overflow: hidden;
            height: 100%;
            transition: .2s;
        }

        .product-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 7px 22px rgba(0, 0, 0, .08);
        }

        .product-image {
            height: 175px;
            background: #f0f5fb;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #8aa5c4;
            font-size: 65px;
            position: relative;
        }

        .product-badge {
            position: absolute;
            top: 10px;
            left: 10px;
            background: #e53935;
            color: #fff;
            padding: 5px 9px;
            border-radius: 5px;
            font-size: 11px;
            font-weight: 700;
        }

        .product-info {
            padding: 14px;
        }

        .product-category {
            font-size: 12px;
            color: #7a899b;
            margin-bottom: 7px;
        }

        .product-name {
            color: var(--hp-dark);
            font-size: 14px;
            font-weight: 700;
            line-height: 1.5;
            min-height: 42px;
            display: block;
        }

        .product-name:hover {
            color: var(--hp-secondary);
        }

        .product-price {
            color: #dc3545;
            font-size: 17px;
            font-weight: 800;
            margin-top: 12px;
        }

        .product-old-price {
            color: #929eaa;
            text-decoration: line-through;
            font-size: 12px;
            margin-top: 3px;
        }

        .product-brand {
            font-size: 12px;
            color: #7a899b;
            margin-top: 5px;
        }

        .product-card-footer {
            padding: 0 14px 14px;
        }

        .btn-product {
            background: var(--hp-primary);
            color: #fff;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 600;
            width: 100%;
            padding: 9px;
        }

        .btn-product:hover {
            background: var(--hp-secondary);
            color: #fff;
        }

        /* =================================================
           11. SERVICE STRIP
        ================================================= */

        .service-strip {
            background: #fff;
            border: 1px solid #e8edf3;
            border-radius: 10px;
            padding: 20px;
            margin-top: 25px;
        }

        .service-item {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .service-item i {
            font-size: 27px;
            color: var(--hp-secondary);
        }

        .service-item strong {
            display: block;
            font-size: 13px;
        }

        .service-item small {
            color: #7a899b;
            font-size: 12px;
        }

        /* =================================================
           12. FOOTER
        ================================================= */

        .customer-footer {
            background: var(--hp-dark);
            color: #d6e0ec;
            padding: 35px 0 20px;
        }

        .customer-footer h5 {
            color: #fff;
            font-weight: 700;
            margin-bottom: 15px;
        }

        .customer-footer p,
        .customer-footer a {
            color: #c2cfdd;
            font-size: 13px;
            line-height: 1.9;
        }

        .customer-footer a:hover {
            color: #fff;
        }

        .customer-footer-logo {
            display: inline-block;
            margin-bottom: 15px;
        }

        .customer-footer-logo img {
            display: block;
            max-width: 180px;
            max-height: 65px;
            width: auto;
            height: auto;
            object-fit: contain;
        }

        /* =================================================
           13. DESKTOP NAVBAR
        ================================================= */

        @media (min-width: 992px) {

            .customer-navbar .navbar-collapse {
                display: flex !important;
                flex-basis: auto;
            }

            .customer-navbar .navbar-nav {
                display: flex !important;
                flex-direction: row !important;
                align-items: center;
                width: 100%;
            }

            .customer-navbar .nav-item {
                display: block;
                flex: 0 0 auto;
            }

            .customer-navbar .nav-link {
                display: block;
            }
        }

        /* =================================================
           14. TABLET / MOBILE
        ================================================= */

        @media (max-width: 991.98px) {

            .customer-navbar .navbar-nav {
                display: flex;
                flex-direction: column;
                width: 100%;
            }

            .customer-navbar .nav-item {
                width: 100%;
            }

            .customer-navbar .nav-link {
                display: block;
                padding: 12px 16px;
            }
        }

        @media (max-width: 768px) {

            .customer-logo img {
                height: 52px;
            }

            .home-banner {
                min-height: 250px;
                padding: 28px;
            }

            .home-banner h1 {
                font-size: 27px;
            }

            .banner-decoration {
                font-size: 110px;
                right: 2%;
            }

            .product-image {
                height: 145px;
            }
        }

        @media (max-width: 400px) {

            .customer-logo img {
                height: 43px;
            }

            .customer-header {
                padding: 10px 0;
            }

            .header-action {
                font-size: 12px;
                gap: 4px;
            }

            .header-action i {
                font-size: 19px;
            }
        }
    </style>
</head>

<body>
</body>
</html>
