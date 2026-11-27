<?php
// =====================================================
// HP COMPUTER
// FILE: modules/inventory/imports/detail.php
// CHUC NANG: CHI TIET PHIEU NHAP, NHAP SERIAL,
//            XAC NHAN VA HUY PHIEU
// =====================================================

require_once __DIR__ . '/../../../includes/permission_check.php';

yeu_cau_quyen('inventory.view');

// =====================================================
// 1. HAM HO TRO
// =====================================================

if (!function_exists('import_detail_escape')) {
    function import_detail_escape($value)
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('import_detail_status_label')) {
    function import_detail_status_label($status)
    {
        $labels = [
            'DRAFT' => 'Bản nháp',
            'PENDING' => 'Chờ xử lý',
            'CONFIRMED' => 'Đã xác nhận',
            'CANCELLED' => 'Đã hủy'
        ];

        return $labels[$status] ?? $status;
    }
}

if (!function_exists('import_detail_status_class')) {
    function import_detail_status_class($status)
    {
        $classes = [
            'DRAFT' => 'secondary',
            'PENDING' => 'warning',
            'CONFIRMED' => 'success',
            'CANCELLED' => 'danger'
        ];

        return $classes[$status] ?? 'secondary';
    }
}

// =====================================================
// 2. CSRF TOKEN
// =====================================================

if (empty($_SESSION['inventory_import_confirm_csrf'])) {
    $_SESSION['inventory_import_confirm_csrf'] = bin2hex(random_bytes(32));
}

if (empty($_SESSION['inventory_import_cancel_csrf'])) {
    $_SESSION['inventory_import_cancel_csrf'] = bin2hex(random_bytes(32));
}

$confirmCsrfToken = $_SESSION['inventory_import_confirm_csrf'];
$cancelCsrfToken = $_SESSION['inventory_import_cancel_csrf'];

// =====================================================
// 3. THONG BAO
// =====================================================

$confirmMessage = $_SESSION['inventory_import_confirm_message'] ?? null;
$cancelMessage = $_SESSION['inventory_import_cancel_message'] ?? null;

unset($_SESSION['inventory_import_confirm_message']);
unset($_SESSION['inventory_import_cancel_message']);

// =====================================================
// 4. LAY MA PHIEU
// =====================================================

$importId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

$import = null;
$details = [];
$error = '';

if (!$importId || $importId <= 0) {
    $error = 'Mã phiếu nhập không hợp lệ.';
} else {

    // -------------------------------------------------
    // 4.1. THONG TIN PHIEU NHAP
    // -------------------------------------------------

    $stmtImport = $pdo->prepare("
        SELECT
            pn.ma_phieu_nhap,
            pn.ma_so_phieu,
            pn.ngay_nhap,
            pn.tong_tien,
            pn.trang_thai,
            pn.ghi_chu,
            pn.ngay_tao,
            pn.ngay_cap_nhat,

            ncc.ten_nha_cung_cap,
            ncc.so_dien_thoai AS sdt_nha_cung_cap,
            ncc.email AS email_nha_cung_cap,
            ncc.dia_chi AS dia_chi_nha_cung_cap,

            nd.ho_ten AS ten_nguoi_tao,
            nd.ten_dang_nhap

        FROM phieu_nhap pn

        LEFT JOIN nha_cung_cap ncc
            ON pn.ma_nha_cung_cap = ncc.ma_nha_cung_cap

        LEFT JOIN nguoi_dung nd
            ON pn.ma_nguoi_dung = nd.ma_nguoi_dung

        WHERE pn.ma_phieu_nhap = :import_id
        LIMIT 1
    ");

    $stmtImport->execute([
        ':import_id' => $importId
    ]);

    $import = $stmtImport->fetch(PDO::FETCH_ASSOC);

    if (!$import) {
        $error = 'Không tìm thấy phiếu nhập kho.';
    } else {

        // -------------------------------------------------
        // 4.2. CHI TIET SAN PHAM
        // -------------------------------------------------

        $stmtDetails = $pdo->prepare("
            SELECT
                ct.ma_chi_tiet_phieu_nhap,
                ct.ma_san_pham,
                ct.so_luong,
                ct.don_gia_nhap,
                ct.thanh_tien,

                sp.ma_sku,
                sp.ten_san_pham,
                sp.thoi_han_bao_hanh,
                sp.quan_ly_serial

            FROM chi_tiet_phieu_nhap ct

            LEFT JOIN san_pham sp
                ON ct.ma_san_pham = sp.ma_san_pham

            WHERE ct.ma_phieu_nhap = :import_id
            ORDER BY ct.ma_chi_tiet_phieu_nhap ASC
        ");

        $stmtDetails->execute([
            ':import_id' => $importId
        ]);

        $details = $stmtDetails->fetchAll(PDO::FETCH_ASSOC);
    }
}

// =====================================================
// 5. KIEM TRA QUYEN
// =====================================================

$canConfirmImport = (
    function_exists('co_quyen') &&
    co_quyen('inventory.import')
);

$canCancelImport = $canConfirmImport &&
    $import &&
    in_array($import['trang_thai'], ['DRAFT', 'PENDING'], true);

$canEditImport = $canConfirmImport &&
    $import &&
    $import['trang_thai'] === 'DRAFT';

$canEnterSerial = $canConfirmImport &&
    $import &&
    in_array($import['trang_thai'], ['DRAFT', 'PENDING'], true) &&
    !empty($details);

?>

<div class="container-fluid py-4">

    <!-- TIEU DE -->

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

        <div>
            <h3 class="fw-bold mb-1">
                <i class="bi bi-file-earmark-text text-success me-2"></i>
                Chi tiết phiếu nhập kho
            </h3>

            <p class="text-muted mb-0">
                Xem thông tin, sản phẩm và quản lý serial của phiếu nhập
            </p>
        </div>

        <div class="d-flex gap-2 flex-wrap">

            <?php if ($canEditImport): ?>
                <a href="<?= import_detail_escape(
                    BASE_URL . '/inventory_import_edit.php?id=' . (int)$import['ma_phieu_nhap']
                ) ?>" class="btn btn-primary">
                    <i class="bi bi-pencil-square me-1"></i>
                    Chỉnh sửa phiếu
                </a>
            <?php endif; ?>

            <a href="<?= import_detail_escape(BASE_URL . '/inventory_imports.php') ?>"
               class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i>
                Quay lại danh sách
            </a>

        </div>

    </div>

    <!-- THONG BAO -->

    <?php foreach ([$confirmMessage, $cancelMessage] as $message): ?>

        <?php if ($message): ?>

            <div class="alert alert-<?= import_detail_escape($message['type'] ?? 'info') ?> alert-dismissible fade show">

                <?= import_detail_escape($message['text'] ?? '') ?>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="alert"></button>

            </div>

        <?php endif; ?>

    <?php endforeach; ?>

    <?php if ($error !== ''): ?>

        <div class="alert alert-warning">
            <i class="bi bi-exclamation-triangle me-2"></i>
            <?= import_detail_escape($error) ?>
        </div>

    <?php else: ?>

        <!-- =================================================
             1. THONG TIN PHIEU NHAP
        ================================================== -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-header bg-white py-3">

                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">

                    <h5 class="fw-bold mb-0">
                        1. Thông tin phiếu nhập
                    </h5>

                    <span class="badge bg-<?= import_detail_status_class($import['trang_thai']) ?> fs-6">
                        <?= import_detail_status_label($import['trang_thai']) ?>
                    </span>

                </div>

            </div>

            <div class="card-body">

                <div class="row g-4">

                    <div class="col-md-6">
                        <div class="text-muted small mb-1">Mã phiếu nhập</div>
                        <div class="fw-bold fs-5 text-primary">
                            <?= import_detail_escape($import['ma_so_phieu']) ?>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="text-muted small mb-1">Ngày nhập</div>
                        <div class="fw-semibold">
                            <?= !empty($import['ngay_nhap'])
                                ? date('d/m/Y H:i', strtotime($import['ngay_nhap']))
                                : '--' ?>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="text-muted small mb-1">Nhà cung cấp</div>
                        <div class="fw-semibold">
                            <?= import_detail_escape($import['ten_nha_cung_cap'] ?? 'Không xác định') ?>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="text-muted small mb-1">Người tạo phiếu</div>
                        <div class="fw-semibold">
                            <?= import_detail_escape($import['ten_nguoi_tao'] ?? 'Không xác định') ?>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="text-muted small mb-1">Số điện thoại nhà cung cấp</div>
                        <div>
                            <?= import_detail_escape($import['sdt_nha_cung_cap'] ?: '--') ?>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="text-muted small mb-1">Email nhà cung cấp</div>
                        <div>
                            <?= import_detail_escape($import['email_nha_cung_cap'] ?: '--') ?>
                        </div>
                    </div>

                    <div class="col-12">
                        <div class="text-muted small mb-1">Địa chỉ nhà cung cấp</div>
                        <div>
                            <?= import_detail_escape($import['dia_chi_nha_cung_cap'] ?: '--') ?>
                        </div>
                    </div>

                    <div class="col-12">
                        <div class="text-muted small mb-1">Ghi chú</div>
                        <div>
                            <?= $import['ghi_chu']
                                ? nl2br(import_detail_escape($import['ghi_chu']))
                                : '<span class="text-muted">Không có ghi chú</span>' ?>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="text-muted small mb-1">Ngày tạo phiếu</div>
                        <div>
                            <?= !empty($import['ngay_tao'])
                                ? date('d/m/Y H:i:s', strtotime($import['ngay_tao']))
                                : '--' ?>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="text-muted small mb-1">Cập nhật lần cuối</div>
                        <div>
                            <?= !empty($import['ngay_cap_nhat'])
                                ? date('d/m/Y H:i:s', strtotime($import['ngay_cap_nhat']))
                                : '--' ?>
                        </div>
                    </div>

                </div>

            </div>
        </div>

        <!-- =================================================
             2. DANH SACH SAN PHAM
        ================================================== -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-header bg-white py-3">
                <h5 class="fw-bold mb-0">
                    2. Danh sách sản phẩm nhập
                </h5>
            </div>

            <div class="card-body">

                <div class="table-responsive">

                    <table class="table table-bordered table-hover align-middle">

                        <thead class="table-light">
                            <tr>
                                <th>STT</th>
                                <th>Mã SKU</th>
                                <th>Tên sản phẩm</th>
                                <th class="text-center">Bảo hành</th>
                                <th class="text-center">Số lượng</th>
                                <th class="text-end">Đơn giá nhập</th>
                                <th class="text-end">Thành tiền</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (empty($details)): ?>

                                <tr>
                                    <td colspan="7" class="text-center py-4 text-muted">
                                        <i class="bi bi-inbox fs-2 d-block mb-2"></i>
                                        Phiếu nhập chưa có sản phẩm
                                    </td>
                                </tr>

                            <?php else: ?>

                                <?php foreach ($details as $index => $detail): ?>

                                    <tr>
                                        <td><?= $index + 1 ?></td>

                                        <td>
                                            <?= import_detail_escape($detail['ma_sku'] ?? 'Không xác định') ?>
                                        </td>

                                        <td class="fw-semibold">
                                            <?= import_detail_escape($detail['ten_san_pham'] ?? 'Sản phẩm không còn tồn tại') ?>
                                        </td>

                                        <td class="text-center">
                                            <?= number_format((int)$detail['thoi_han_bao_hanh']) ?> tháng
                                        </td>

                                        <td class="text-center fw-semibold">
                                            <?= number_format((int)$detail['so_luong']) ?>
                                        </td>

                                        <td class="text-end">
                                            <?= number_format((float)$detail['don_gia_nhap'], 0, ',', '.') ?>đ
                                        </td>

                                        <td class="text-end fw-semibold">
                                            <?= number_format((float)$detail['thanh_tien'], 0, ',', '.') ?>đ
                                        </td>
                                    </tr>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        </tbody>

                        <tfoot>
                            <tr>
                                <th colspan="6" class="text-end">
                                    Tổng tiền phiếu nhập:
                                </th>

                                <th class="text-end text-success fs-5">
                                    <?= number_format((float)$import['tong_tien'], 0, ',', '.') ?>đ
                                </th>
                            </tr>
                        </tfoot>

                    </table>

                </div>

            </div>
        </div>

        <!-- =================================================
             3. NHAP SERIAL VA XAC NHAN PHIEU
        ================================================== -->

        <?php if ($canEnterSerial): ?>

            <div class="card border-0 shadow-sm mb-4">

                <div class="card-header bg-white py-3">

                    <h5 class="fw-bold mb-1">
                        3. Xác nhận nhập kho và serial
                    </h5>

                    <p class="text-muted small mb-0">
                        Chỉ nhập serial cho sản phẩm có quản lý serial. Mỗi serial một dòng, số serial phải bằng số lượng nhập.
                    </p>

                </div>

                <div class="card-body">

                    <div class="alert alert-info">

                        <i class="bi bi-info-circle me-2"></i>

                        Ví dụ: nhập 2 laptop có quản lý serial thì cần 2 serial riêng biệt. Sản phẩm không quản lý serial chỉ cần xác nhận số lượng. Serial trùng sẽ không được chấp nhận.

                    </div>

                    <form method="POST"
                          action="<?= import_detail_escape(BASE_URL . '/inventory_import_confirm.php') ?>"
                          id="confirmImportForm">

                        <input type="hidden"
                               name="id"
                               value="<?= (int)$import['ma_phieu_nhap'] ?>">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= import_detail_escape($confirmCsrfToken) ?>">

                        <?php foreach ($details as $index => $detail): ?>

                            <?php
                                $detailId = (int)$detail['ma_chi_tiet_phieu_nhap'];
                                $quantity = (int)$detail['so_luong'];
                                $requiresSerial = (int)$detail['quan_ly_serial'] === 1;
                            ?>

                            <div class="border rounded p-3 mb-3">

                                <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">

                                    <div>
                                        <div class="fw-bold">
                                            <?= import_detail_escape($detail['ten_san_pham'] ?? 'Sản phẩm') ?>
                                        </div>

                                        <div class="text-muted small">
                                            SKU: <?= import_detail_escape($detail['ma_sku'] ?? '') ?>
                                        </div>
                                    </div>

                                    <?php if ($requiresSerial): ?>
                                        <span class="badge bg-primary">Cần <?= number_format($quantity) ?> serial</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Không quản lý serial</span>
                                    <?php endif; ?>

                                </div>

                                <?php if ($requiresSerial): ?>
                                <label for="serial_<?= $detailId ?>"
                                       class="form-label fw-semibold">

                                    Danh sách serial

                                </label>

                                <textarea
                                    class="form-control serial-input"
                                    id="serial_<?= $detailId ?>"
                                    name="serials[<?= $detailId ?>]"
                                    rows="<?= min(max($quantity, 3), 10) ?>"
                                    required
                                    placeholder="Nhập mỗi serial trên một dòng..."
                                    data-required="<?= $quantity ?>"
                                ></textarea>

                                <div class="d-flex justify-content-between flex-wrap gap-2 mt-2">

                                    <small class="text-muted">
                                        Số lượng yêu cầu: <?= $quantity ?>
                                    </small>

                                    <small class="serial-count text-primary"
                                           data-detail="<?= $detailId ?>">
                                        Đã nhập: 0 / <?= $quantity ?>
                                    </small>

                                </div>
                                <?php else: ?>
                                    <div class="text-muted small">Số lượng nhập: <?= number_format($quantity) ?>. Không cần nhập serial.</div>
                                <?php endif; ?>

                            </div>

                        <?php endforeach; ?>

                        <hr>

                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">

                            <div>
                                <div class="fw-bold">
                                    Xác nhận nhập kho
                                </div>

                                <div class="text-muted small">
                                    Hệ thống sẽ cập nhật tồn kho, lưu serial nếu cần và ghi lịch sử kho.
                                </div>
                            </div>

                            <button type="submit"
                                    class="btn btn-success btn-lg"
                                    id="confirmImportButton">

                                <i class="bi bi-check-circle me-1"></i>
                                Xác nhận phiếu nhập

                            </button>

                        </div>

                    </form>

                </div>
            </div>

        <?php endif; ?>

        <!-- =================================================
             4. TONG KET
        ================================================== -->

        <div class="card border-0 shadow-sm">

            <div class="card-body">

                <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">

                    <div>
                        <div class="text-muted small">Tổng số mặt hàng</div>
                        <div class="fw-bold fs-5">
                            <?= number_format(count($details)) ?> mặt hàng
                        </div>
                    </div>

                    <div class="text-end">
                        <div class="text-muted small">Tổng giá trị phiếu nhập</div>
                        <div class="fw-bold fs-3 text-success">
                            <?= number_format((float)$import['tong_tien'], 0, ',', '.') ?>đ
                        </div>
                    </div>

                </div>

                <?php if ($canCancelImport): ?>

                    <hr class="my-4">

                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">

                        <div>
                            <div class="fw-bold text-danger">Hủy phiếu nhập</div>

                            <div class="text-muted small">
                                Chỉ hủy được phiếu chưa xác nhận nhập kho.
                            </div>
                        </div>

                        <button type="button"
                                class="btn btn-outline-danger"
                                data-bs-toggle="collapse"
                                data-bs-target="#cancelImportForm">

                            <i class="bi bi-x-circle me-1"></i>
                            Hủy phiếu nhập

                        </button>

                    </div>

                    <div class="collapse mt-3" id="cancelImportForm">

                        <div class="border rounded p-3">

                            <form method="POST"
                                  action="<?= import_detail_escape(BASE_URL . '/inventory_import_cancel.php') ?>"
                                  onsubmit="return confirm('Bạn có chắc chắn muốn hủy phiếu nhập này? Thao tác này không thể hoàn tác.');">

                                <input type="hidden"
                                       name="id"
                                       value="<?= (int)$import['ma_phieu_nhap'] ?>">

                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?= import_detail_escape($cancelCsrfToken) ?>">

                                <div class="mb-3">

                                    <label for="ly_do_huy" class="form-label fw-semibold">
                                        Lý do hủy <span class="text-danger">*</span>
                                    </label>

                                    <textarea
                                        name="ly_do_huy"
                                        id="ly_do_huy"
                                        class="form-control"
                                        rows="3"
                                        maxlength="2000"
                                        required
                                        placeholder="Nhập lý do hủy phiếu nhập..."
                                    ></textarea>

                                </div>

                                <button type="submit" class="btn btn-danger">
                                    <i class="bi bi-trash me-1"></i>
                                    Xác nhận hủy phiếu
                                </button>

                            </form>

                        </div>

                    </div>

                <?php endif; ?>

                <?php if ($import['trang_thai'] === 'CONFIRMED'): ?>

                    <hr class="my-4">

                    <div class="alert alert-success mb-0">
                        <i class="bi bi-check-circle-fill me-2"></i>
                        Phiếu nhập đã được xác nhận. Tồn kho đã được cập nhật.
                    </div>

                <?php elseif ($import['trang_thai'] === 'CANCELLED'): ?>

                    <hr class="my-4">

                    <div class="alert alert-danger mb-0">
                        <i class="bi bi-x-circle-fill me-2"></i>
                        Phiếu nhập đã bị hủy. Không thể xác nhận hoặc hủy lại.
                    </div>

                <?php endif; ?>

            </div>
        </div>

    <?php endif; ?>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const serialInputs = document.querySelectorAll('.serial-input');

    serialInputs.forEach(function (input) {

        const updateCount = function () {

            const serials = input.value
                .split(/\r\n|\r|\n/)
                .map(function (value) {
                    return value.trim();
                })
                .filter(function (value) {
                    return value !== '';
                });

            const required = parseInt(input.dataset.required, 10) || 0;

            const countElement = document.querySelector(
                '.serial-count[data-detail="' +
                input.id.replace('serial_', '') +
                '"]'
            );

            if (countElement) {
                countElement.textContent =
                    'Đã nhập: ' + serials.length + ' / ' + required;

                countElement.classList.toggle(
                    'text-success',
                    serials.length === required
                );

                countElement.classList.toggle(
                    'text-danger',
                    serials.length !== required
                );
            }
        };

        input.addEventListener('input', updateCount);
        updateCount();
    });

    const form = document.getElementById('confirmImportForm');

    if (form) {

        form.addEventListener('submit', function (event) {

            const seen = new Set();

            for (const input of serialInputs) {

                const raw = input.value.trim();
                const serials = raw === '' ? [] : raw.split(/\r\n|\r|\n/)
                    .map(function (value) { return value.trim(); });
                if (serials.some(function (value) { return value === ''; })) {
                    event.preventDefault();
                    alert('Không được bỏ trống dòng serial ở giữa danh sách.');
                    input.focus();
                    return;
                }

                const required = parseInt(input.dataset.required, 10) || 0;

                if (serials.length !== required) {
                    event.preventDefault();

                    alert(
                        'Bạn cần nhập đúng ' + required +
                        ' serial cho mỗi sản phẩm. Hiện tại có ' +
                        serials.length + ' serial.'
                    );

                    input.focus();
                    return;
                }

                for (const serial of serials) {

                    const key = serial.toLowerCase();

                    if (seen.has(key)) {
                        event.preventDefault();

                        alert('Phát hiện serial bị trùng: ' + serial);

                        input.focus();
                        return;
                    }

                    seen.add(key);
                }
            }

            if (!confirm(
                'Bạn có chắc chắn muốn xác nhận phiếu nhập? ' +
                'Tồn kho và serial sẽ được cập nhật.'
            )) {
                event.preventDefault();
            }

        });
    }

});
</script>
