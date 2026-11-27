<?php
// =====================================================
// HP COMPUTER
// FILE: inventory_import_edit_save.php
// CHUC NANG: LUU CHINH SUA PHIEU NHAP
// =====================================================

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/permission_check.php';

yeu_cau_quyen('inventory.import');

// =====================================================
// 1. HAM CHUYEN HUONG VA THONG BAO
// =====================================================

function import_edit_save_redirect($importId, $type, $message)
{
    $_SESSION['inventory_import_confirm_message'] = [
        'type' => $type,
        'text' => $message
    ];

    if ($importId > 0) {
        header(
            'Location: ' . BASE_URL .
            '/inventory_import_detail.php?id=' . $importId
        );
    } else {
        header('Location: ' . BASE_URL . '/inventory_imports.php');
    }

    exit;
}

// =====================================================
// 2. KIEM TRA REQUEST
// =====================================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/inventory_imports.php');
    exit;
}

$importId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

if (!$importId || $importId <= 0) {
    import_edit_save_redirect(
        0,
        'danger',
        'Mã phiếu nhập không hợp lệ.'
    );
}

// =====================================================
// 3. KIEM TRA CSRF
// =====================================================

$csrfToken = $_POST['csrf_token'] ?? '';
$sessionToken = $_SESSION['inventory_import_edit_csrf'] ?? '';

if (
    empty($csrfToken) ||
    empty($sessionToken) ||
    !hash_equals($sessionToken, $csrfToken)
) {
    import_edit_save_redirect(
        $importId,
        'danger',
        'Phiên làm việc không hợp lệ. Vui lòng thử lại.'
    );
}

// =====================================================
// 4. LAY DU LIEU FORM
// =====================================================

$supplierId = filter_var(
    $_POST['ma_nha_cung_cap'] ?? null,
    FILTER_VALIDATE_INT
);

$importDate = trim($_POST['ngay_nhap'] ?? '');
$note = trim($_POST['ghi_chu'] ?? '');
$items = $_POST['items'] ?? [];

if (!$supplierId || $supplierId <= 0) {
    import_edit_save_redirect(
        $importId,
        'danger',
        'Vui lòng chọn nhà cung cấp hợp lệ.'
    );
}

if (mb_strlen($note, 'UTF-8') > 5000) {
    import_edit_save_redirect(
        $importId,
        'danger',
        'Ghi chú không được vượt quá 5000 ký tự.'
    );
}

// =====================================================
// 5. KIEM TRA NGAY NHAP
// =====================================================

$dateObject = DateTime::createFromFormat(
    'Y-m-d\TH:i',
    $importDate
);

$dateErrors = DateTime::getLastErrors();

if (
    !$dateObject ||
    ($dateErrors !== false &&
        ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0)) ||
    $dateObject->format('Y-m-d\TH:i') !== $importDate
) {
    import_edit_save_redirect(
        $importId,
        'danger',
        'Ngày nhập không hợp lệ.'
    );
}

$importDateSql = $dateObject->format('Y-m-d H:i:s');

// =====================================================
// 6. KIEM TRA DANH SACH SAN PHAM
// =====================================================

if (!is_array($items) || empty($items)) {
    import_edit_save_redirect(
        $importId,
        'danger',
        'Phiếu nhập phải có ít nhất một sản phẩm.'
    );
}

if (count($items) > 100) {
    import_edit_save_redirect(
        $importId,
        'danger',
        'Mỗi phiếu nhập chỉ được có tối đa 100 dòng sản phẩm.'
    );
}

$validatedItems = [];
$selectedProductIds = [];

foreach ($items as $item) {

    if (!is_array($item)) {
        import_edit_save_redirect(
            $importId,
            'danger',
            'Dữ liệu sản phẩm không hợp lệ.'
        );
    }

    $productId = filter_var(
        $item['ma_san_pham'] ?? null,
        FILTER_VALIDATE_INT
    );

    $quantity = filter_var(
        $item['so_luong'] ?? null,
        FILTER_VALIDATE_INT
    );

    $priceRaw = trim((string)($item['don_gia_nhap'] ?? ''));

    if (
        !$productId ||
        $productId <= 0 ||
        !$quantity ||
        $quantity <= 0 ||
        !preg_match('/^\d+(\.\d{1,2})?$/', $priceRaw)
    ) {
        import_edit_save_redirect(
            $importId,
            'danger',
            'Sản phẩm, số lượng hoặc đơn giá không hợp lệ.'
        );
    }

    $price = (float)$priceRaw;

    if (
        !is_finite($price) ||
        $price < 0 ||
        $price > 9999999999999.99
    ) {
        import_edit_save_redirect(
            $importId,
            'danger',
            'Đơn giá nhập vượt quá giới hạn cho phép.'
        );
    }

    if (in_array($productId, $selectedProductIds, true)) {
        import_edit_save_redirect(
            $importId,
            'danger',
            'Không được chọn trùng sản phẩm trong cùng một phiếu.'
        );
    }

    $selectedProductIds[] = $productId;

    $lineTotal = round($quantity * $price, 2);

    $validatedItems[] = [
        'ma_san_pham' => $productId,
        'so_luong' => $quantity,
        'don_gia_nhap' => number_format($price, 2, '.', ''),
        'thanh_tien' => number_format($lineTotal, 2, '.', '')
    ];
}

// =====================================================
// 7. TINH TONG TIEN
// =====================================================

$totalAmount = 0;

foreach ($validatedItems as $item) {
    $totalAmount += (float)$item['thanh_tien'];
}

$totalAmount = round($totalAmount, 2);

if (
    !is_finite($totalAmount) ||
    $totalAmount > 9999999999999.99
) {
    import_edit_save_redirect(
        $importId,
        'danger',
        'Tổng tiền phiếu nhập vượt quá giới hạn cho phép.'
    );
}

// =====================================================
// 8. CAP NHAT DATABASE BANG TRANSACTION
// =====================================================

try {

    $pdo->beginTransaction();

    // -------------------------------------------------
    // 8.1 KHOA PHIEU NHAP
    // -------------------------------------------------

    $stmtImport = $pdo->prepare("
        SELECT
            ma_phieu_nhap,
            ma_so_phieu,
            trang_thai
        FROM phieu_nhap
        WHERE ma_phieu_nhap = :id
        LIMIT 1
        FOR UPDATE
    ");

    $stmtImport->execute([
        ':id' => $importId
    ]);

    $import = $stmtImport->fetch(PDO::FETCH_ASSOC);

    if (!$import) {
        throw new Exception('Không tìm thấy phiếu nhập kho.');
    }

    if ($import['trang_thai'] !== 'DRAFT') {
        throw new Exception(
            'Phiếu nhập không còn ở trạng thái Bản nháp. Không thể chỉnh sửa.'
        );
    }

    // -------------------------------------------------
    // 8.2 KIEM TRA NHA CUNG CAP
    // -------------------------------------------------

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

    // -------------------------------------------------
    // 8.3 KHOA CHI TIET PHIEU CU
    // -------------------------------------------------

    $stmtOldDetails = $pdo->prepare("
        SELECT ma_san_pham
        FROM chi_tiet_phieu_nhap
        WHERE ma_phieu_nhap = :id
        FOR UPDATE
    ");

    $stmtOldDetails->execute([
        ':id' => $importId
    ]);

    $oldProductIds = array_map(
        'intval',
        $stmtOldDetails->fetchAll(PDO::FETCH_COLUMN)
    );

    if (empty($oldProductIds)) {
        throw new Exception(
            'Phiếu nhập không có chi tiết sản phẩm.'
        );
    }

    // -------------------------------------------------
    // 8.4 KIEM TRA TUNG SAN PHAM
    // -------------------------------------------------

    $stmtProduct = $pdo->prepare("
        SELECT ma_san_pham, trang_thai
        FROM san_pham
        WHERE ma_san_pham = :id
        LIMIT 1
    ");

    foreach ($validatedItems as $item) {

        $stmtProduct->execute([
            ':id' => $item['ma_san_pham']
        ]);

        $product = $stmtProduct->fetch(PDO::FETCH_ASSOC);

        if (!$product) {
            throw new Exception(
                'Có sản phẩm không còn tồn tại trong hệ thống.'
            );
        }

        // Cho phép giữ lại sản phẩm cũ đã ngừng kinh doanh,
        // nhưng không cho thêm sản phẩm mới đã ngừng kinh doanh.
        if (
            $product['trang_thai'] !== 'ACTIVE' &&
            !in_array(
                (int)$item['ma_san_pham'],
                $oldProductIds,
                true
            )
        ) {
            throw new Exception(
                'Không thể thêm sản phẩm đã ngừng kinh doanh vào phiếu nhập.'
            );
        }
    }

    // -------------------------------------------------
    // 8.5 CAP NHAT THONG TIN PHIEU
    // -------------------------------------------------

    $stmtUpdateImport = $pdo->prepare("
        UPDATE phieu_nhap
        SET
            ma_nha_cung_cap = :supplier_id,
            ngay_nhap = :import_date,
            tong_tien = :total_amount,
            ghi_chu = :note
        WHERE ma_phieu_nhap = :id
          AND trang_thai = 'DRAFT'
    ");

    $stmtUpdateImport->execute([
        ':supplier_id' => $supplierId,
        ':import_date' => $importDateSql,
        ':total_amount' => number_format($totalAmount, 2, '.', ''),
        ':note' => $note !== '' ? $note : null,
        ':id' => $importId
    ]);

    // -------------------------------------------------
    // 8.6 XOA CHI TIET CU
    // -------------------------------------------------

    $stmtDelete = $pdo->prepare("
        DELETE FROM chi_tiet_phieu_nhap
        WHERE ma_phieu_nhap = :id
    ");

    $stmtDelete->execute([
        ':id' => $importId
    ]);

    // -------------------------------------------------
    // 8.7 THEM CHI TIET MOI
    // -------------------------------------------------

    $stmtInsert = $pdo->prepare("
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

    foreach ($validatedItems as $item) {

        $stmtInsert->execute([
            ':import_id' => $importId,
            ':product_id' => $item['ma_san_pham'],
            ':quantity' => $item['so_luong'],
            ':unit_price' => $item['don_gia_nhap'],
            ':line_total' => $item['thanh_tien']
        ]);
    }

    // -------------------------------------------------
    // 8.8 HOAN TAT
    // -------------------------------------------------

    $pdo->commit();

    import_edit_save_redirect(
        $importId,
        'success',
        'Cập nhật phiếu nhập ' .
        $import['ma_so_phieu'] .
        ' thành công. Tồn kho không thay đổi.'
    );

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    import_edit_save_redirect(
        $importId,
        'danger',
        'Không thể cập nhật phiếu nhập: ' . $e->getMessage()
    );
}
