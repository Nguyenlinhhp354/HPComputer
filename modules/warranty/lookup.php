<?php
// =====================================================
// HP COMPUTER
// FILE: modules/warranty/lookup.php
// CHUC NANG: TRA CUU THONG TIN & THOI HAN BAO HANH
// =====================================================

require_once __DIR__ . '/../../includes/permission_check.php';

yeu_cau_quyen('warranty.view');

// =====================================================
// 1. HAM HO TRO
// =====================================================

if (!function_exists('warranty_lookup_escape')) {
    function warranty_lookup_escape($value): string
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('warranty_lookup_date')) {
    function warranty_lookup_date($value): string
    {
        if (empty($value)) {
            return '—';
        }

        $ts = strtotime((string)$value);
        return $ts === false ? '—' : date('d/m/Y', $ts);
    }
}

$baseUrl = rtrim(BASE_URL, '/');
$canCreateWarranty = co_quyen('warranty.update');

$warrantyStatusLabels = [
    'RECEIVED'      => ['label' => 'Đã tiếp nhận', 'class' => 'secondary'],
    'CHECKING'      => ['label' => 'Đang kiểm tra', 'class' => 'info'],
    'REPAIRING'     => ['label' => 'Đang sửa chữa', 'class' => 'primary'],
    'WAITING_PARTS' => ['label' => 'Chờ linh kiện', 'class' => 'warning'],
    'COMPLETED'     => ['label' => 'Đã xử lý xong', 'class' => 'success'],
    'REJECTED'      => ['label' => 'Từ chối bảo hành', 'class' => 'danger'],
    'RETURNED'      => ['label' => 'Đã trả khách', 'class' => 'dark'],
];

$serialStatusLabels = [
    'IN_STOCK' => ['label' => 'Trong kho', 'class' => 'success'],
    'RESERVED' => ['label' => 'Đã giữ hàng', 'class' => 'info'],
    'SOLD'     => ['label' => 'Đã bán', 'class' => 'primary'],
    'WARRANTY' => ['label' => 'Đang bảo hành', 'class' => 'warning'],
    'RETURNED' => ['label' => 'Đã trả hàng', 'class' => 'secondary'],
    'DAMAGED'  => ['label' => 'Hư hỏng', 'class' => 'danger'],
];

// =====================================================
// 2. NHAN TU KHOA TRA CUU
// =====================================================

$keyword = trim((string)($_GET['q'] ?? ''));
$eligibilityFilter = trim((string)($_GET['filter'] ?? 'all'));
if (!in_array($eligibilityFilter, ['all', 'active', 'expired', 'has_ticket'], true)) {
    $eligibilityFilter = 'all';
}

$purchasedItems = [];
$serialMatches = [];
$lookupError = '';
$today = new DateTimeImmutable('today');

if ($keyword !== '') {
    try {
        $search = '%' . $keyword . '%';

        // 2.1. Tra cuu san pham da mua tu cac don hang hoan thanh (COMPLETED)
        $sqlItems = "
            SELECT
                ctdh.ma_chi_tiet_don_hang,
                ctdh.ma_don_hang,
                ctdh.ma_san_pham,
                ctdh.ten_san_pham,
                ctdh.so_luong,
                ctdh.thoi_han_bao_hanh,

                dh.ma_so_don_hang,
                dh.ngay_dat,
                dh.ten_nguoi_nhan,
                dh.sdt_nguoi_nhan,

                kh.ma_khach_hang,
                kh.ten_khach_hang,
                kh.so_dien_thoai AS sdt_khach_hang,

                sp.ma_sku,

                DATE(dh.ngay_dat) AS ngay_mua,
                DATE_ADD(
                    DATE(dh.ngay_dat),
                    INTERVAL ctdh.thoi_han_bao_hanh MONTH
                ) AS ngay_ket_thuc_bao_hanh,

                pbh.ma_phieu_bao_hanh,
                pbh.ma_so_phieu,
                pbh.trang_thai AS trang_thai_phieu

            FROM chi_tiet_don_hang ctdh
            INNER JOIN don_hang dh
                ON ctdh.ma_don_hang = dh.ma_don_hang
            LEFT JOIN khach_hang kh
                ON dh.ma_khach_hang = kh.ma_khach_hang
            LEFT JOIN san_pham sp
                ON ctdh.ma_san_pham = sp.ma_san_pham
            LEFT JOIN phieu_bao_hanh pbh
                ON pbh.ma_don_hang = ctdh.ma_don_hang
               AND pbh.ma_san_pham = ctdh.ma_san_pham

            WHERE dh.trang_thai_don_hang = 'COMPLETED'
              AND (
                    dh.ma_so_don_hang LIKE :k1
                    OR kh.ten_khach_hang LIKE :k2
                    OR kh.so_dien_thoai LIKE :k3
                    OR dh.ten_nguoi_nhan LIKE :k4
                    OR dh.sdt_nguoi_nhan LIKE :k5
                    OR ctdh.ten_san_pham LIKE :k6
                    OR sp.ma_sku LIKE :k7
                    OR pbh.ma_so_phieu LIKE :k8
                    OR EXISTS (
                        SELECT 1
                        FROM serial_san_pham ss
                        WHERE ss.ma_san_pham = ctdh.ma_san_pham
                          AND ss.so_serial LIKE :k9
                    )
              )
            ORDER BY dh.ngay_dat DESC, ctdh.ma_chi_tiet_don_hang DESC
            LIMIT 50
        ";

        $stmtItems = $pdo->prepare($sqlItems);
        $stmtItems->execute([
            ':k1' => $search,
            ':k2' => $search,
            ':k3' => $search,
            ':k4' => $search,
            ':k5' => $search,
            ':k6' => $search,
            ':k7' => $search,
            ':k8' => $search,
            ':k9' => $search,
        ]);

        $rawItems = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rawItems as $row) {
            $months = (int)($row['thoi_han_bao_hanh'] ?? 0);
            $hasTicket = !empty($row['ma_phieu_bao_hanh']);
            $isActive = false;
            $daysDiff = 0;

            if ($months > 0 && !empty($row['ngay_ket_thuc_bao_hanh'])) {
                $endDate = new DateTimeImmutable($row['ngay_ket_thuc_bao_hanh']);
                $diff = $today->diff($endDate);
                $daysDiff = (int)$diff->format('%r%a');
                $isActive = ($daysDiff >= 0);
            }

            if ($eligibilityFilter === 'active' && !$isActive) {
                continue;
            }
            if ($eligibilityFilter === 'expired' && ($months <= 0 || $isActive)) {
                continue;
            }
            if ($eligibilityFilter === 'has_ticket' && !$hasTicket) {
                continue;
            }

            $row['_is_active'] = $isActive;
            $row['_days_diff'] = $daysDiff;
            $row['_has_ticket'] = $hasTicket;
            $purchasedItems[] = $row;
        }

        // 2.2. Tra cuu them theo bang serial_san_pham (neu tu khoa khop so serial)
        $sqlSerials = "
            SELECT
                ss.ma_serial,
                ss.so_serial,
                ss.trang_thai,
                ss.ngay_tao,
                sp.ma_san_pham,
                sp.ma_sku,
                sp.ten_san_pham,
                sp.thoi_han_bao_hanh
            FROM serial_san_pham ss
            INNER JOIN san_pham sp
                ON ss.ma_san_pham = sp.ma_san_pham
            WHERE ss.so_serial LIKE :sk1
            ORDER BY ss.ma_serial DESC
            LIMIT 20
        ";

        $stmtSerials = $pdo->prepare($sqlSerials);
        $stmtSerials->execute([':sk1' => $search]);
        $serialMatches = $stmtSerials->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e) {
        error_log('Warranty lookup error: ' . $e->getMessage());
        $lookupError = 'Không thể thực hiện tra cứu bảo hành lúc này. Vui lòng thử lại.';
    }
}
?>

<div class="container-fluid py-4">

    <!-- TIEU DE -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h3 class="fw-bold mb-1">
                <i class="bi bi-search me-2 text-primary"></i>
                Tra cứu bảo hành
            </h3>
            <p class="text-muted mb-0">
                Kiểm tra thời hạn bảo hành sản phẩm theo mã đơn hàng, SĐT khách hàng, SKU, mã phiếu hoặc số serial.
            </p>
        </div>

        <div class="d-flex flex-wrap gap-2">
            <?php if ($canCreateWarranty): ?>
                <a href="<?= warranty_lookup_escape($baseUrl . '/warranty_create.php') ?>"
                   class="btn btn-primary">
                    <i class="bi bi-plus-circle me-1"></i>
                    Lập phiếu tiếp nhận BH
                </a>
            <?php endif; ?>

            <a href="<?= warranty_lookup_escape($baseUrl . '/warranty.php') ?>"
               class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i>
                Danh sách phiếu BH
            </a>
        </div>
    </div>

    <!-- FORM TRA CUU -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <form method="GET" action="<?= warranty_lookup_escape($baseUrl . '/warranty_lookup.php') ?>">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-6">
                        <label for="lookupKeyword" class="form-label fw-semibold">
                            Thông tin tra cứu <span class="text-danger">*</span>
                        </label>
                        <input
                            type="text"
                            id="lookupKeyword"
                            name="q"
                            class="form-control"
                            placeholder="Nhập mã đơn hàng, SĐT/tên khách hàng, tên sản phẩm, SKU, mã phiếu BH hoặc số serial..."
                            value="<?= warranty_lookup_escape($keyword) ?>"
                            required
                            autofocus
                        >
                    </div>

                    <div class="col-lg-3">
                        <label for="lookupFilter" class="form-label fw-semibold">
                            Lọc tình trạng
                        </label>
                        <select id="lookupFilter" name="filter" class="form-select">
                            <option value="all" <?= $eligibilityFilter === 'all' ? 'selected' : '' ?>>
                                Tất cả sản phẩm đã mua
                            </option>
                            <option value="active" <?= $eligibilityFilter === 'active' ? 'selected' : '' ?>>
                                Còn hạn bảo hành
                            </option>
                            <option value="expired" <?= $eligibilityFilter === 'expired' ? 'selected' : '' ?>>
                                Hết hạn bảo hành
                            </option>
                            <option value="has_ticket" <?= $eligibilityFilter === 'has_ticket' ? 'selected' : '' ?>>
                                Đã có phiếu bảo hành
                            </option>
                        </select>
                    </div>

                    <div class="col-lg-3 d-flex gap-2">
                        <button type="submit" class="btn btn-primary flex-fill">
                            <i class="bi bi-search me-1"></i>
                            Tra cứu
                        </button>
                        <?php if ($keyword !== ''): ?>
                            <a href="<?= warranty_lookup_escape($baseUrl . '/warranty_lookup.php') ?>"
                               class="btn btn-outline-secondary"
                               title="Xóa bộ lọc">
                                <i class="bi bi-arrow-counterclockwise"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <?php if ($lookupError !== ''): ?>
        <div class="alert alert-danger">
            <i class="bi bi-exclamation-triangle me-2"></i>
            <?= warranty_lookup_escape($lookupError) ?>
        </div>
    <?php endif; ?>

    <?php if ($keyword === ''): ?>
        <div class="card border-0 shadow-sm">
            <div class="card-body text-center py-5 text-muted">
                <i class="bi bi-shield-check display-4 text-primary d-block mb-3"></i>
                <h5 class="fw-bold text-dark">Nhập thông tin để tra cứu thời hạn bảo hành</h5>
                <p class="mb-0">
                    Hệ thống kiểm tra tất cả sản phẩm thuộc các đơn hàng đã hoàn thành (<strong>COMPLETED</strong>),
                    tự động tính ngày hết hạn bảo hành và cho phép lập phiếu tiếp nhận ngay nếu còn hạn.
                </p>
            </div>
        </div>
    <?php else: ?>

        <!-- KET QUA TRA CUU SAN PHAM DA MUA -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h5 class="mb-0 fw-bold">
                    <i class="bi bi-bag-check me-2 text-primary"></i>
                    Kết quả tra cứu bảo hành theo đơn hàng
                </h5>
                <span class="badge bg-light text-dark border">
                    <?= count($purchasedItems) ?> kết quả
                </span>
            </div>

            <div class="card-body p-0">
                <?php if (empty($purchasedItems)): ?>
                    <div class="text-center py-5 text-muted">
                        <i class="bi bi-inbox fs-1 d-block mb-2"></i>
                        Không tìm thấy sản phẩm đã hoàn tất đơn hàng nào khớp với từ khóa
                        <strong>"<?= warranty_lookup_escape($keyword) ?>"</strong>.
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3">Đơn hàng / Ngày mua</th>
                                    <th>Khách hàng</th>
                                    <th>Sản phẩm</th>
                                    <th>Thời hạn BH</th>
                                    <th>Tình trạng BH</th>
                                    <th>Phiếu bảo hành</th>
                                    <th class="text-center pe-3">Thao tác</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($purchasedItems as $item): ?>
                                    <?php
                                    $months = (int)($item['thoi_han_bao_hanh'] ?? 0);
                                    $isActive = (bool)$item['_is_active'];
                                    $daysDiff = (int)$item['_days_diff'];
                                    $hasTicket = (bool)$item['_has_ticket'];
                                    $ticketMeta = $hasTicket
                                        ? ($warrantyStatusLabels[$item['trang_thai_phieu']] ?? ['label' => $item['trang_thai_phieu'], 'class' => 'secondary'])
                                        : null;
                                    ?>
                                    <tr>
                                        <td class="ps-3">
                                            <div class="fw-bold text-primary">
                                                <?= warranty_lookup_escape($item['ma_so_don_hang']) ?>
                                            </div>
                                            <small class="text-muted">
                                                Mua: <?= warranty_lookup_date($item['ngay_mua']) ?>
                                            </small>
                                        </td>

                                        <td>
                                            <div class="fw-semibold">
                                                <?= warranty_lookup_escape($item['ten_khach_hang'] ?: $item['ten_nguoi_nhan']) ?>
                                            </div>
                                            <small class="text-muted">
                                                <i class="bi bi-telephone me-1"></i>
                                                <?= warranty_lookup_escape($item['sdt_khach_hang'] ?: $item['sdt_nguoi_nhan'] ?: '—') ?>
                                            </small>
                                        </td>

                                        <td>
                                            <div class="fw-semibold">
                                                <?= warranty_lookup_escape($item['ten_san_pham']) ?>
                                            </div>
                                            <small class="text-muted">
                                                SKU: <?= warranty_lookup_escape($item['ma_sku'] ?: ('#' . (int)$item['ma_san_pham'])) ?>
                                                · SL: <?= (int)$item['so_luong'] ?>
                                            </small>
                                        </td>

                                        <td>
                                            <?php if ($months > 0): ?>
                                                <div class="fw-semibold"><?= $months ?> tháng</div>
                                                <small class="text-muted">
                                                    Đến <?= warranty_lookup_date($item['ngay_ket_thuc_bao_hanh']) ?>
                                                </small>
                                            <?php else: ?>
                                                <span class="text-muted">Không BH</span>
                                            <?php endif; ?>
                                        </td>

                                        <td>
                                            <?php if ($months <= 0): ?>
                                                <span class="badge bg-secondary">Không áp dụng</span>
                                            <?php elseif ($isActive): ?>
                                                <span class="badge bg-success">
                                                    Còn hạn (<?= number_format($daysDiff) ?> ngày)
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-danger">
                                                    Hết hạn (quá <?= number_format(abs($daysDiff)) ?> ngày)
                                                </span>
                                            <?php endif; ?>
                                        </td>

                                        <td>
                                            <?php if ($hasTicket): ?>
                                                <div class="fw-semibold small text-primary">
                                                    <?= warranty_lookup_escape($item['ma_so_phieu']) ?>
                                                </div>
                                                <span class="badge bg-<?= warranty_lookup_escape($ticketMeta['class']) ?>">
                                                    <?= warranty_lookup_escape($ticketMeta['label']) ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="text-muted small">Chưa lập phiếu</span>
                                            <?php endif; ?>
                                        </td>

                                        <td class="text-center pe-3">
                                            <?php if ($hasTicket): ?>
                                                <a href="<?= warranty_lookup_escape($baseUrl . '/warranty_detail.php?id=' . (int)$item['ma_phieu_bao_hanh']) ?>"
                                                   class="btn btn-sm btn-outline-primary">
                                                    <i class="bi bi-eye me-1"></i>
                                                    Xem phiếu
                                                </a>
                                            <?php elseif ($isActive && $canCreateWarranty): ?>
                                                <a href="<?= warranty_lookup_escape($baseUrl . '/warranty_create.php?detail_id=' . (int)$item['ma_chi_tiet_don_hang']) ?>"
                                                   class="btn btn-sm btn-success">
                                                    <i class="bi bi-clipboard-plus me-1"></i>
                                                    Lập phiếu BH
                                                </a>
                                            <?php else: ?>
                                                <span class="text-muted small">—</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- KET QUA TRA CUU SERIAL (NEU CO) -->
        <?php if (!empty($serialMatches)): ?>
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h5 class="mb-0 fw-bold">
                        <i class="bi bi-upc-scan me-2 text-primary"></i>
                        Kết quả khớp theo Số Serial
                    </h5>
                    <span class="badge bg-light text-dark border">
                        <?= count($serialMatches) ?> serial
                    </span>
                </div>

                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3">Số Serial</th>
                                    <th>Sản phẩm</th>
                                    <th>SKU</th>
                                    <th>Thời hạn BH chuẩn</th>
                                    <th>Trạng thái kho</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($serialMatches as $serial): ?>
                                    <?php
                                    $sMeta = $serialStatusLabels[$serial['trang_thai']]
                                        ?? ['label' => $serial['trang_thai'], 'class' => 'secondary'];
                                    ?>
                                    <tr>
                                        <td class="ps-3 fw-bold text-primary">
                                            <?= warranty_lookup_escape($serial['so_serial']) ?>
                                        </td>
                                        <td><?= warranty_lookup_escape($serial['ten_san_pham']) ?></td>
                                        <td><?= warranty_lookup_escape($serial['ma_sku'] ?: '—') ?></td>
                                        <td><?= (int)$serial['thoi_han_bao_hanh'] ?> tháng</td>
                                        <td>
                                            <span class="badge bg-<?= warranty_lookup_escape($sMeta['class']) ?>">
                                                <?= warranty_lookup_escape($sMeta['label']) ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>

    <?php endif; ?>

</div>
