
<?php
// =====================================================
// HP COMPUTER
// FILE: config/app.php
// CHUC NANG: CAU HINH CHUNG TOAN HE THONG
// TU DONG NHAN DIEN LOCALHOST VA HOSTING
// =====================================================

// =====================================================
// 1. TEN WEBSITE
// =====================================================

define('APP_NAME', 'HP COMPUTER');

// =====================================================
// 2. NHAN DIEN MOI TRUONG
// =====================================================

$httpHost = strtolower($_SERVER['HTTP_HOST'] ?? '');

$isLocalhost = (
    $httpHost === 'localhost' ||
    strpos($httpHost, 'localhost:') === 0 ||
    $httpHost === '127.0.0.1' ||
    strpos($httpHost, '127.0.0.1:') === 0
);

// =====================================================
// 3. CAU HINH BASE_URL
// =====================================================

// Cho phep ghi de bang bien moi truong HPC_BASE_URL
$customBaseUrl = getenv('HPC_BASE_URL');

if ($customBaseUrl !== false) {

    $baseUrl = rtrim((string)$customBaseUrl, '/');

} elseif ($isLocalhost) {

    // XAMPP LOCALHOST
    $baseUrl = '/HPComputer_final';

} else {

    // HOSTING EZYRO - MA NGUON NAM TRUC TIEP TRONG HTDOCS
    $baseUrl = '';
}

define('BASE_URL', $baseUrl);

// =====================================================
// 4. CAU HINH TIMEZONE
// =====================================================

date_default_timezone_set('Asia/Ho_Chi_Minh');

