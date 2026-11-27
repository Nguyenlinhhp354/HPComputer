
<?php

// =====================================================
// HP COMPUTER
// FILE: config/database.php
// TU DONG NHAN DIEN LOCALHOST VA HOSTING EZYRO
// KET NOI MYSQL BANG PDO
// =====================================================

// =====================================================
// 1. NHAN DIEN MOI TRUONG
// =====================================================

$httpHost = strtolower($_SERVER['HTTP_HOST'] ?? '');

$isLocalhost = (
    $httpHost === 'localhost' ||
    strpos($httpHost, 'localhost:') === 0 ||
    $httpHost === '127.0.0.1' ||
    strpos($httpHost, '127.0.0.1:') === 0
);

// =====================================================
// 2. CAU HINH DATABASE
// =====================================================

if ($isLocalhost) {

    // -----------------------------------------------
    // MOI TRUONG LOCALHOST - XAMPP
    // -----------------------------------------------

    $host = 'localhost';
    $dbname = 'hpcomputer_final';
    $username = 'root';
    $password = '';

} else {

    // -----------------------------------------------
    // MOI TRUONG HOSTING - EZYRO
    // -----------------------------------------------

    $host = 'sql208.ezyro.com';
    $dbname = 'ezyro_43436024_hpcomputer';
    $username = 'ezyro_43436024';

    // Thay bang mat khau MySQL hosting hien tai.
    $password = '12345678';

}

// =====================================================
// 3. CAU HINH PDO
// =====================================================

$charset = 'utf8mb4';

$dsn = "mysql:host={$host};dbname={$dbname};charset={$charset}";

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
    PDO::ATTR_PERSISTENT => false
];

// =====================================================
// 4. KHOI TAO KET NOI
// =====================================================

try {

    $pdo = new PDO(
        $dsn,
        $username,
        $password,
        $options
    );

} catch (PDOException $e) {

    error_log(
        '[HP COMPUTER] Database connection error: ' .
        $e->getMessage()
    );

    http_response_code(500);

    exit(
        'Không thể kết nối cơ sở dữ liệu. ' .
        'Vui lòng kiểm tra cấu hình database.php.'
    );
}
