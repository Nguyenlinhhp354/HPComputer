<?php

// =====================================================
// HP COMPUTER
// FILE: inventory_import_create.php
// CHUC NANG: TAO PHIEU NHAP KHO
// =====================================================

// =====================================================
// 1. NAP HE THONG VA KIEM TRA QUYEN
// =====================================================

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/permission_check.php';

yeu_cau_quyen('inventory.import');

// =====================================================
// 2. KHOI TAO CSRF TOKEN
// =====================================================

if (
    !isset($_SESSION['inventory_import_csrf']) ||
    !is_string($_SESSION['inventory_import_csrf']) ||
    $_SESSION['inventory_import_csrf'] === ''
) {
    $_SESSION['inventory_import_csrf'] = bin2hex(random_bytes(32));
}

$error = '';

// =====================================================
// 3. XU LY TAO PHIEU NHAP
// =====================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        // 3.1. KIEM TRA CSRF

        $submittedToken = $_POST['csrf_token'] ?? '';
        $sessionToken = $_SESSION['inventory_import_csrf'] ?? '';

        if (
            !is_string($submittedToken) ||
            !is_string($sessionToken) ||
            $sessionToken === '' ||
            !hash_equals($sessionToken, $submittedToken)
        ) {
            throw new Exception(
                'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.'
            );
        }

        // 3.2. LAY DU LIEU FORM

        $supplierId = (int)($_POST['ma_nha_cung_cap'] ?? 0);

        $importDate = $_POST['ngay_nhap'] ?? '';

        $note = trim((string)($_POST['ghi_chu'] ?? ''));

        $productIds = $_POST['ma_san_pham'] ?? [];
        $quantities = $_POST['so_luong'] ?? [];
        $unitPrices = $_POST['don_gia_nhap'] ?? [];

        // 3.3. KIEM TRA DU LIEU CHUNG

        if ($supplierId <= 0) {
            throw new Exception('Vui lòng chọn nhà cung cấp.');
        }

        if (!is_string($importDate)) {
            throw new Exception('Ngày nhập không hợp lệ.');
        }

        $dateObject = DateTime::createFromFormat(
            'Y-m-d\TH:i',
            $importDate
        );

        if (
            !$dateObject ||
            $dateObject->format('Y-m-d\TH:i') !== $importDate
        ) {
            throw new Exception('Ngày nhập không hợp lệ.');
        }

        $importDateSql = $dateObject->format('Y-m-d H:i:s');

        if (
            !is_array($productIds) ||
            !is_array($quantities) ||
            !is_array($unitPrices) ||
            count($productIds) === 0 ||
            count($productIds) !== count($quantities) ||
            count($productIds) !== count($unitPrices)
        ) {
            throw new Exception('Danh sách sản phẩm không hợp lệ.');
        }

        // 3.4. KIEM TRA NHA CUNG CAP

        $stmtSupplier = $pdo->prepare("
            SELECT ma_nha_cung_cap
            FROM nha_cung_cap
            WHERE ma_nha_cung_cap = :id
              AND trang_thai = 'ACTIVE'
            LIMIT 1
        ");

        $stmtSupplier->execute([
            ':id' => $supplierId
        ]);

        if (!$stmtSupplier->fetchColumn()) {
            throw new Exception(
                'Nhà cung cấp không tồn tại hoặc đã ngừng hoạt động.'
            );
        }

        // 3.5. KIEM TRA VA GOM SAN PHAM

        $items = [];

        foreach ($productIds as $index => $productIdRaw) {

            $quantityRaw = $quantities[$index] ?? null;
            $priceRaw = $unitPrices[$index] ?? null;

            $productId = filter_var(
                $productIdRaw,
                FILTER_VALIDATE_INT
            );

            $quantity = filter_var(
                $quantityRaw,
                FILTER_VALIDATE_INT
            );

            if (
                $productId === false ||
                $productId <= 0 ||
                $quantity === false ||
                $quantity <= 0 ||
                (!is_string($priceRaw) && !is_numeric($priceRaw))
            ) {
                throw new Exception(
                    'Thông tin sản phẩm hoặc số lượng không hợp lệ.'
                );
            }

            $priceRaw = trim((string)$priceRaw);

            if ($priceRaw === '' || !is_numeric($priceRaw)) {
                throw new Exception('Đơn giá nhập không hợp lệ.');
            }

            $unitPrice = (float)$priceRaw;

            if (
                !is_finite($unitPrice) ||
                $unitPrice < 0 ||
                $unitPrice > 999999999999999
            ) {
                throw new Exception('Đơn giá nhập không hợp lệ.');
            }

            if (!isset($items[$productId])) {

                $items[$productId] = [
                    'so_luong' => 0,
                    'don_gia_nhap' => $unitPrice
                ];

            } else {

                if ($items[$productId]['don_gia_nhap'] != $unitPrice) {
                    throw new Exception(
                        'Một sản phẩm không thể có hai đơn giá khác nhau trong cùng phiếu.'
                    );
                }
            }

            $items[$productId]['so_luong'] += $quantity;

            if ($items[$productId]['so_luong'] > 4294967295) {
                throw new Exception(
                    'Số lượng sản phẩm vượt giới hạn cho phép.'
                );
            }
        }

        if (empty($items)) {
            throw new Exception(
                'Phiếu nhập phải có ít nhất một sản phẩm.'
            );
        }

        // 3.6. KIEM TRA SAN PHAM CON HOAT DONG

        $placeholders = [];
        $productParams = [];

        foreach (array_keys($items) as $index => $productId) {

            $placeholder = ':product_' . $index;

            $placeholders[] = $placeholder;
            $productParams[$placeholder] = $productId;
        }

        $sqlProducts = "
            SELECT ma_san_pham
            FROM san_pham
            WHERE trang_thai = 'ACTIVE'
              AND ma_san_pham IN (" . implode(',', $placeholders) . ")
        ";

        $stmtCheckProducts = $pdo->prepare($sqlProducts);
        $stmtCheckProducts->execute($productParams);

        $validProductIds = array_map(
            'intval',
            $stmtCheckProducts->fetchAll(PDO::FETCH_COLUMN)
        );

        if (count($validProductIds) !== count($items)) {
            throw new Exception(
                'Có sản phẩm không tồn tại hoặc đã ngừng kinh doanh.'
            );
        }

        // 3.7. TINH TONG TIEN

        $totalAmount = 0;

        foreach ($items as $item) {

            $lineTotal = $item['so_luong'] * $item['don_gia_nhap'];

            if (
                !is_finite($lineTotal) ||
                $lineTotal > 999999999999999
            ) {
                throw new Exception(
                    'Thành tiền sản phẩm vượt giới hạn cho phép.'
                );
            }

            $totalAmount += $lineTotal;
        }

        if (
            !is_finite($totalAmount) ||
            $totalAmount > 999999999999999
        ) {
            throw new Exception(
                'Tổng tiền phiếu nhập vượt giới hạn cho phép.'
            );
        }

        // 3.8. KIEM TRA TAI KHOAN

        $userId = (int)($_SESSION['ma_nguoi_dung'] ?? 0);

        if ($userId <= 0) {
            throw new Exception(
                'Không xác định được tài khoản đang đăng nhập.'
            );
        }

        // 3.9. TAO PHIEU NHAP VA CHI TIET

        $pdo->beginTransaction();

        $importCode = 'PN'
            . date('YmdHis')
            . strtoupper(bin2hex(random_bytes(3)));

        $stmtInsertImport = $pdo->prepare("
            INSERT INTO phieu_nhap (
                ma_nha_cung_cap,
                ma_nguoi_dung,
                ma_so_phieu,
                ngay_nhap,
                tong_tien,
                trang_thai,
                ghi_chu
            ) VALUES (
                :supplier_id,
                :user_id,
                :import_code,
                :import_date,
                :total_amount,
                'DRAFT',
                :note
            )
        ");

        $stmtInsertImport->execute([
            ':supplier_id' => $supplierId,
            ':user_id' => $userId,
            ':import_code' => $importCode,
            ':import_date' => $importDateSql,
            ':total_amount' => $totalAmount,
            ':note' => $note !== '' ? $note : null
        ]);

        $importId = (int)$pdo->lastInsertId();

        // LUU CHI TIET PHIEU NHAP

        $stmtInsertDetail = $pdo->prepare("
            INSERT INTO chi_tiet_phieu_nhap (
                ma_phieu_nhap,
                ma_san_pham,
                so_luong,
                don_gia_nhap,
                thanh_tien
            ) VALUES (
                :import_id,
                :product_id,
                :quantity,
                :unit_price,
                :line_total
            )
        ");

        foreach ($items as $productId => $item) {

            $lineTotal = $item['so_luong'] * $item['don_gia_nhap'];

            $stmtInsertDetail->execute([
                ':import_id' => $importId,
                ':product_id' => $productId,
                ':quantity' => $item['so_luong'],
                ':unit_price' => $item['don_gia_nhap'],
                ':line_total' => $lineTotal
            ]);
        }

        // 3.10. HOAN TAT TRANSACTION

        $pdo->commit();

        // 3.11. CHUYEN HUONG

        header(
            'Location: ' . BASE_URL . '/inventory_imports.php?created=1'
        );
        exit;

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if ($e instanceof PDOException) {

            error_log(
                '[HP_IMPORT_DATABASE_ERROR] ' . $e->getMessage()
            );

            $error = 'Không thể tạo phiếu nhập. Vui lòng kiểm tra dữ liệu và thử lại.';

        } else {

            $error = $e->getMessage();
        }
    }
}

// =====================================================
// 4. LAY DU LIEU CHO FORM
// =====================================================

$stmtSuppliers = $pdo->query("
    SELECT
        ma_nha_cung_cap,
        ten_nha_cung_cap
    FROM nha_cung_cap
    WHERE trang_thai = 'ACTIVE'
    ORDER BY ten_nha_cung_cap ASC
");

$suppliers = $stmtSuppliers->fetchAll(PDO::FETCH_ASSOC);

$stmtProducts = $pdo->query("
    SELECT
        ma_san_pham,
        ma_sku,
        ten_san_pham
    FROM san_pham
    WHERE trang_thai = 'ACTIVE'
    ORDER BY ten_san_pham ASC
");

$products = $stmtProducts->fetchAll(PDO::FETCH_ASSOC);

$defaultImportDate = date('Y-m-d\TH:i');

// =====================================================
// 5. HIEN THI GIAO DIEN
// =====================================================

$pageTitle = 'Tạo phiếu nhập kho';

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';

?>

<div class="admin-layout">

    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <?php require __DIR__ . '/modules/inventory/imports/create.php'; ?>

    </main>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
