<?php
// =====================================================
// HP COMPUTER
// FILE: modules/inventory/serials/detail.php
// CHUC NANG: CHI TIET SERIAL SAN PHAM
// =====================================================

require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../config/app.php';
require_once __DIR__ . '/../../../includes/permission_check.php';

yeu_cau_quyen('inventory.view');

// =====================================================
// 1. HAM HO TRO
// =====================================================

if (!function_exists('serial_detail_escape')) {
    function serial_detail_escape($value)
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('serial_detail_status_label')) {
    function serial_detail_status_label($status)
    {
        $labels = [
            'IN_STOCK' => 'Trong kho',
            'RESERVED' => 'Đã giữ hàng',
            'SOLD' => 'Đã bán',
            'WARRANTY' => 'Đang bảo hành',
            'RETURNED' => 'Đã trả hàng',
            'DAMAGED' => 'Hư hỏng',
            'EXPORTED' => 'Đã xuất nội bộ / khác',
            'MISSING' => 'Thiếu khi kiểm kê',
            'LIQUIDATED' => 'Đã thanh lý',
        ];

        return $labels[$status] ?? $status;
    }
}

if (!function_exists('serial_detail_status_class')) {
    function serial_detail_status_class($status)
    {
        $classes = [
            'IN_STOCK' => 'success',
            'RESERVED' => 'info',
            'SOLD' => 'primary',
            'WARRANTY' => 'warning',
            'RETURNED' => 'secondary',
            'DAMAGED' => 'danger',
            'EXPORTED' => 'secondary',
            'MISSING' => 'danger',
            'LIQUIDATED' => 'secondary',
        ];

        return $classes[$status] ?? 'secondary';
    }
}

// =====================================================
// 2. QUY TAC CHUYEN TRANG THAI
// =====================================================

$serialTransitions = [
    'SOLD' => ['WARRANTY'],
    'WARRANTY' => ['SOLD'],
];

$canAdjustSerial = function_exists('co_quyen')
    && co_quyen('inventory.adjust');

// Tạo CSRF riêng cho chức năng cập nhật serial.
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (empty($_SESSION['serial_status_csrf'])) {
    $_SESSION['serial_status_csrf'] = bin2hex(random_bytes(32));
}

// =====================================================
// 3. LAY MA SERIAL
// =====================================================

$serialId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

$error = '';
$serial = null;
$history = [];

if (!$serialId || $serialId <= 0) {
    $error = 'Mã serial không hợp lệ.';
} else {
    try {
        // -------------------------------------------------
        // 3.1. Chi tiet serial
        // -------------------------------------------------

        $sql = "
            SELECT
                ss.ma_serial,
                ss.so_serial,
                ss.trang_thai,
                ss.ma_don_hang,
                ss.ngay_tao,

                sp.ma_san_pham,
                sp.ma_sku,
                sp.ten_san_pham,
                sp.gia_ban,
                sp.thoi_han_bao_hanh,
                sp.trang_thai AS trang_thai_san_pham,

                ct.ma_chi_tiet_phieu_nhap,
                ct.so_luong,
                ct.don_gia_nhap,
                ct.thanh_tien,

                pn.ma_phieu_nhap,
                pn.ma_so_phieu,
                pn.ngay_nhap,
                pn.trang_thai AS trang_thai_phieu_nhap,
                pn.tong_tien,

                ncc.ten_nha_cung_cap,
                nd.ho_ten AS nguoi_nhap

            FROM serial_san_pham ss

            INNER JOIN san_pham sp
                ON ss.ma_san_pham = sp.ma_san_pham

            LEFT JOIN chi_tiet_phieu_nhap ct
                ON ss.ma_chi_tiet_phieu_nhap =
                   ct.ma_chi_tiet_phieu_nhap

            LEFT JOIN phieu_nhap pn
                ON ct.ma_phieu_nhap = pn.ma_phieu_nhap

            LEFT JOIN nha_cung_cap ncc
                ON pn.ma_nha_cung_cap = ncc.ma_nha_cung_cap

            LEFT JOIN nguoi_dung nd
                ON pn.ma_nguoi_dung = nd.ma_nguoi_dung

            WHERE ss.ma_serial = :ma_serial
            LIMIT 1
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([':ma_serial' => $serialId]);
        $serial = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$serial) {
            $error = 'Không tìm thấy serial này trong hệ thống.';
        } else {
            // ---------------------------------------------
            // 3.2. Lich su thay doi trang thai
            // ---------------------------------------------

            $stmtHistory = $pdo->prepare("
                SELECT
                    ls.ma_lich_su_serial,
                    ls.trang_thai_cu,
                    ls.trang_thai_moi,
                    ls.ly_do_thay_doi,
                    ls.ngay_thay_doi,
                    nd.ho_ten AS nguoi_thuc_hien,
                    nd.ten_dang_nhap

                FROM lich_su_serial ls

                LEFT JOIN nguoi_dung nd
                    ON ls.ma_nguoi_dung = nd.ma_nguoi_dung

                WHERE ls.ma_serial = :ma_serial

                ORDER BY
                    ls.ngay_thay_doi DESC,
                    ls.ma_lich_su_serial DESC
            ");

            $stmtHistory->execute([
                ':ma_serial' => $serialId
            ]);

            $history = $stmtHistory->fetchAll(PDO::FETCH_ASSOC);
        }

    } catch (PDOException $e) {
        $error = 'Không thể tải chi tiết serial: ' . $e->getMessage();
    }
}

$baseUrl = rtrim(BASE_URL, '/');

// =====================================================
// 4. THONG BAO KET QUA CAP NHAT
// =====================================================

$statusResult = $_GET['result'] ?? '';

$statusMessages = [
    'success' => [
        'class' => 'success',
        'message' => 'Cập nhật trạng thái serial thành công.'
    ],
    'invalid' => [
        'class' => 'danger',
        'message' => 'Dữ liệu cập nhật không hợp lệ.'
    ],
    'csrf' => [
        'class' => 'danger',
        'message' => 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.'
    ],
    'transition' => [
        'class' => 'warning',
        'message' => 'Không thể chuyển serial sang trạng thái được chọn.'
    ],
    'failed' => [
        'class' => 'danger',
        'message' => 'Không thể cập nhật trạng thái serial. Vui lòng thử lại.'
    ],
    'permission' => [
        'class' => 'danger',
        'message' => 'Bạn không có quyền cập nhật trạng thái serial.'
    ],
];

?>

<div class="container-fluid py-4">

    <!-- TIÊU ĐỀ -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold mb-1">
                <i class="bi bi-upc-scan me-2"></i>
                Chi tiết serial sản phẩm
            </h3>

            <p class="text-muted mb-0">
                Thông tin định danh và nguồn gốc sản phẩm.
            </p>
        </div>

        <a href="<?= serial_detail_escape($baseUrl) ?>/inventory_serials.php"
           class="btn btn-outline-secondary mt-2 mt-md-0">
            <i class="bi bi-arrow-left me-1"></i>
            Quay lại danh sách serial
        </a>
    </div>

    <!-- THÔNG BÁO -->
    <?php if ($error !== ''): ?>
        <div class="alert alert-danger">
            <i class="bi bi-exclamation-triangle me-2"></i>
            <?= serial_detail_escape($error) ?>
        </div>
    <?php endif; ?>

    <?php if (isset($statusMessages[$statusResult])): ?>
        <div class="alert alert-<?= serial_detail_escape(
            $statusMessages[$statusResult]['class']
        ) ?> alert-dismissible fade show">
            <?= serial_detail_escape(
                $statusMessages[$statusResult]['message']
            ) ?>

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($serial): ?>

        <!-- THÔNG TIN CHÍNH -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body p-4">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                    <div>
                        <p class="text-muted mb-1">Số serial</p>

                        <h3 class="fw-bold mb-2">
                            <?= serial_detail_escape($serial['so_serial']) ?>
                        </h3>

                        <span class="badge bg-<?= serial_detail_escape(
                            serial_detail_status_class($serial['trang_thai'])
                        ) ?> fs-6">
                            <?= serial_detail_escape(
                                serial_detail_status_label($serial['trang_thai'])
                            ) ?>
                        </span>
                    </div>

                    <div class="text-md-end">
                        <p class="text-muted mb-1">Mã serial nội bộ</p>
                        <h5 class="fw-semibold mb-0">
                            #<?= (int)$serial['ma_serial'] ?>
                        </h5>
                    </div>
                </div>
            </div>
        </div>

        <!-- CAP NHAT TRANG THAI SERIAL -->
        <?php if ($canAdjustSerial): ?>
            <?php
            $availableTransitions =
                ($serial['trang_thai']==='RESERVED' && $serial['ma_don_hang']!==null)
                ? [] : ($serialTransitions[$serial['trang_thai']] ?? []);
            ?>

            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white py-3">
                    <h5 class="fw-bold mb-0">
                        <i class="bi bi-arrow-left-right me-2"></i>
                        Cập nhật trạng thái serial
                    </h5>
                </div>

                <div class="card-body">
                    <?php if (!empty($availableTransitions)): ?>

                        <form method="POST"
                              action="<?= serial_detail_escape($baseUrl) ?>/inventory_serial_update_status.php"
                              onsubmit="return confirm('Bạn có chắc chắn muốn cập nhật trạng thái serial này?');">

                            <input type="hidden"
                                   name="ma_serial"
                                   value="<?= (int)$serial['ma_serial'] ?>">

                            <input type="hidden"
                                   name="csrf_token"
                                   value="<?= serial_detail_escape(
                                       $_SESSION['serial_status_csrf']
                                   ) ?>">

                            <div class="row g-3">

                                <div class="col-md-5">
                                    <label class="form-label fw-semibold">
                                        Trạng thái hiện tại
                                    </label>

                                    <input type="text"
                                           class="form-control"
                                           value="<?= serial_detail_escape(
                                               serial_detail_status_label($serial['trang_thai'])
                                           ) ?>"
                                           disabled>
                                </div>

                                <div class="col-md-7">
                                    <label for="trang_thai_moi"
                                           class="form-label fw-semibold">
                                        Trạng thái mới
                                        <span class="text-danger">*</span>
                                    </label>

                                    <select name="trang_thai_moi"
                                            id="trang_thai_moi"
                                            class="form-select"
                                            required>

                                        <option value="">
                                            -- Chọn trạng thái mới --
                                        </option>

                                        <?php foreach ($availableTransitions as $nextStatus): ?>
                                            <option value="<?= serial_detail_escape($nextStatus) ?>">
                                                <?= serial_detail_escape(
                                                    serial_detail_status_label($nextStatus)
                                                ) ?>
                                            </option>
                                        <?php endforeach; ?>

                                    </select>
                                </div>

                                <div class="col-12">
                                    <label for="ly_do_thay_doi"
                                           class="form-label fw-semibold">
                                        Lý do thay đổi
                                        <span class="text-danger">*</span>
                                    </label>

                                    <textarea name="ly_do_thay_doi"
                                              id="ly_do_thay_doi"
                                              class="form-control"
                                              rows="3"
                                              maxlength="2000"
                                              placeholder="Nhập lý do thay đổi trạng thái serial..."
                                              required></textarea>
                                </div>

                                <div class="col-12">
                                    <button type="submit"
                                            class="btn btn-primary">
                                        <i class="bi bi-check-circle me-1"></i>
                                        Cập nhật trạng thái
                                    </button>
                                </div>

                            </div>
                        </form>

                    <?php else: ?>

                        <div class="alert alert-secondary mb-0">
                            Serial đang ở trạng thái
                            <strong>
                                <?= serial_detail_escape(
                                    serial_detail_status_label($serial['trang_thai'])
                                ) ?>
                            </strong>.
                            Không thể đổi trạng thái thủ công làm thay đổi tồn kho. Hãy dùng phiếu xuất, kiểm kê, thanh lý hoặc đổi trả tương ứng.
                        </div>

                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- THÔNG TIN SẢN PHẨM -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white py-3">
                <h5 class="fw-bold mb-0">
                    <i class="bi bi-box-seam me-2"></i>
                    Thông tin sản phẩm
                </h5>
            </div>

            <div class="card-body">
                <div class="row g-3">

                    <div class="col-md-6">
                        <label class="text-muted small">Tên sản phẩm</label>
                        <div class="fw-semibold">
                            <?= serial_detail_escape($serial['ten_san_pham']) ?>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label class="text-muted small">Mã SKU</label>
                        <div class="fw-semibold">
                            <?= serial_detail_escape($serial['ma_sku']) ?>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label class="text-muted small">Giá bán hiện tại</label>
                        <div class="fw-semibold">
                            <?= number_format((float)$serial['gia_ban'], 0, ',', '.') ?>đ
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label class="text-muted small">Thời hạn bảo hành</label>
                        <div class="fw-semibold">
                            <?= (int)$serial['thoi_han_bao_hanh'] ?> tháng
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label class="text-muted small">Trạng thái sản phẩm</label>
                        <div class="fw-semibold">
                            <?= $serial['trang_thai_san_pham'] === 'ACTIVE'
                                ? 'Đang kinh doanh'
                                : 'Ngừng kinh doanh' ?>
                        </div>
                    </div>

                </div>
            </div>
        </div>

        <!-- THÔNG TIN PHIẾU NHẬP -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white py-3">
                <h5 class="fw-bold mb-0">
                    <i class="bi bi-receipt me-2"></i>
                    Nguồn gốc nhập kho
                </h5>
            </div>

            <div class="card-body">

                <?php if (!empty($serial['ma_phieu_nhap'])): ?>

                    <div class="row g-3">

                        <div class="col-md-6">
                            <label class="text-muted small">Mã phiếu nhập</label>
                            <div class="fw-semibold">
                                <?= serial_detail_escape($serial['ma_so_phieu']) ?>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="text-muted small">Ngày nhập</label>
                            <div class="fw-semibold">
                                <?= !empty($serial['ngay_nhap'])
                                    ? date('d/m/Y H:i', strtotime($serial['ngay_nhap']))
                                    : '-' ?>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="text-muted small">Nhà cung cấp</label>
                            <div class="fw-semibold">
                                <?= serial_detail_escape(
                                    $serial['ten_nha_cung_cap'] ?: '-'
                                ) ?>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="text-muted small">Người lập phiếu</label>
                            <div class="fw-semibold">
                                <?= serial_detail_escape(
                                    $serial['nguoi_nhap'] ?: '-'
                                ) ?>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="text-muted small">Số lượng dòng phiếu</label>
                            <div class="fw-semibold">
                                <?= number_format((int)$serial['so_luong']) ?>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="text-muted small">Đơn giá nhập</label>
                            <div class="fw-semibold">
                                <?= number_format(
                                    (float)$serial['don_gia_nhap'],
                                    0,
                                    ',',
                                    '.'
                                ) ?>đ
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="text-muted small">Thành tiền dòng phiếu</label>
                            <div class="fw-semibold">
                                <?= number_format(
                                    (float)$serial['thanh_tien'],
                                    0,
                                    ',',
                                    '.'
                                ) ?>đ
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="text-muted small">Trạng thái phiếu nhập</label>
                            <div class="fw-semibold">
                                <?= serial_detail_escape(
                                    $serial['trang_thai_phieu_nhap']
                                ) ?>
                            </div>
                        </div>

                        <div class="col-12">
                            <a href="<?= serial_detail_escape($baseUrl) ?>/inventory_import_detail.php?id=<?= (int)$serial['ma_phieu_nhap'] ?>"
                               class="btn btn-outline-primary">
                                <i class="bi bi-box-arrow-up-right me-1"></i>
                                Xem chi tiết phiếu nhập
                            </a>
                        </div>

                    </div>

                <?php else: ?>

                    <div class="alert alert-warning mb-0">
                        Serial chưa được liên kết với phiếu nhập.
                    </div>

                <?php endif; ?>

            </div>
        </div>

        <!-- THÔNG TIN SERIAL -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white py-3">
                <h5 class="fw-bold mb-0">
                    <i class="bi bi-info-circle me-2"></i>
                    Thông tin quản lý serial
                </h5>
            </div>

            <div class="card-body">
                <div class="row g-3">

                    <div class="col-md-6">
                        <label class="text-muted small">
                            Mã serial trong hệ thống
                        </label>
                        <div class="fw-semibold">
                            <?= (int)$serial['ma_serial'] ?>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label class="text-muted small">Ngày tạo serial</label>
                        <div class="fw-semibold">
                            <?= !empty($serial['ngay_tao'])
                                ? date('d/m/Y H:i:s', strtotime($serial['ngay_tao']))
                                : '-' ?>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label class="text-muted small">
                            Mã chi tiết phiếu nhập
                        </label>
                        <div class="fw-semibold">
                            <?= $serial['ma_chi_tiet_phieu_nhap']
                                ? (int)$serial['ma_chi_tiet_phieu_nhap']
                                : '-' ?>
                        </div>
                    </div>

                </div>
            </div>
        </div>

        <!-- LICH SU THAY DOI TRANG THAI -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white py-3">
                <h5 class="fw-bold mb-0">
                    <i class="bi bi-clock-history me-2"></i>
                    Lịch sử thay đổi trạng thái
                </h5>
            </div>

            <div class="card-body">

                <?php if (!empty($history)): ?>

                    <div class="table-responsive">
                        <table class="table table-bordered table-hover align-middle mb-0">

                            <thead class="table-light">
                                <tr>
                                    <th class="text-center" style="width: 60px;">STT</th>
                                    <th>Trạng thái cũ</th>
                                    <th>Trạng thái mới</th>
                                    <th>Người thực hiện</th>
                                    <th>Thời gian</th>
                                    <th>Lý do thay đổi</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php foreach ($history as $index => $item): ?>
                                    <tr>
                                        <td class="text-center">
                                            <?= $index + 1 ?>
                                        </td>

                                        <td>
                                            <?php if ($item['trang_thai_cu']): ?>
                                                <span class="badge bg-<?= serial_detail_escape(
                                                    serial_detail_status_class($item['trang_thai_cu'])
                                                ) ?>">
                                                    <?= serial_detail_escape(
                                                        serial_detail_status_label($item['trang_thai_cu'])
                                                    ) ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="text-muted">Chưa có</span>
                                            <?php endif; ?>
                                        </td>

                                        <td>
                                            <span class="badge bg-<?= serial_detail_escape(
                                                serial_detail_status_class($item['trang_thai_moi'])
                                            ) ?>">
                                                <?= serial_detail_escape(
                                                    serial_detail_status_label($item['trang_thai_moi'])
                                                ) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <?= serial_detail_escape(
                                                $item['nguoi_thuc_hien']
                                                ?: $item['ten_dang_nhap']
                                                ?: 'Không xác định'
                                            ) ?>
                                        </td>

                                        <td>
                                            <?= !empty($item['ngay_thay_doi'])
                                                ? date(
                                                    'd/m/Y H:i:s',
                                                    strtotime($item['ngay_thay_doi'])
                                                )
                                                : '-' ?>
                                        </td>

                                        <td style="min-width: 200px;">
                                            <?= nl2br(serial_detail_escape(
                                                $item['ly_do_thay_doi'] ?: '-'
                                            )) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>

                        </table>
                    </div>

                <?php else: ?>

                    <div class="text-center text-muted py-4">
                        <i class="bi bi-clock-history fs-2 d-block mb-2"></i>
                        Serial chưa có lịch sử thay đổi trạng thái.
                    </div>

                <?php endif; ?>

            </div>
        </div>

    <?php endif; ?>

</div>
