<?php

require_once __DIR__ . '/config/database.php';

echo '<h2>HP COMPUTER</h2>';

echo '<p>Kết nối MySQL thành công!</p>';

echo '<p>Database: ';
echo htmlspecialchars(
    $pdo->query('SELECT DATABASE()')->fetchColumn()
);
echo '</p>';

echo '<p>MySQL Version: ';
echo htmlspecialchars(
    $pdo->query('SELECT VERSION()')->fetchColumn()
);
echo '</p>';

echo '<p>Tổng số bảng: ';
$count = $pdo->query("
    SELECT COUNT(*)
    FROM information_schema.tables
    WHERE table_schema = DATABASE()
")->fetchColumn();

echo (int) $count;
echo '</p>';