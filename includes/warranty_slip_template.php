<?php
// =====================================================
// HP COMPUTER
// FILE: includes/warranty_slip_template.php
// CHUC NANG: MAU IN PHIEU TIEP NHAN & PHIEU XUAT BAO HANH (A4 / K80)
// =====================================================

if (!defined('WARRANTY_SLIP_RENDER_ALLOWED')) {
    http_response_code(403);
    exit('Truy cập không hợp lệ.');
}

if (!function_exists('warranty_slip_escape')) {
    function warranty_slip_escape($value): string
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('warranty_slip_date')) {
    function warranty_slip_date($value, bool $withTime = false): string
    {
        if (empty($value)) {
            return '—';
        }
        $ts = strtotime((string)$value);
        return $ts === false ? '—' : date($withTime ? 'd/m/Y H:i' : 'd/m/Y', $ts);
    }
}

$baseUrl = rtrim(defined('BASE_URL') ? BASE_URL : '', '/');
$appName = defined('APP_NAME') ? APP_NAME : 'HP COMPUTER';
$logoUrl = $baseUrl . '/assets/images/logo.png';
$hasLogoFile = is_file(__DIR__ . '/../assets/images/logo.png');

$slipType = strtolower((string)($warrantySlipType ?? 'receive'));
if (!in_array($slipType, ['receive', 'release'], true)) {
    $slipType = 'receive';
}

$slipSize = strtolower((string)($warrantySlipSize ?? 'a4'));
if (!in_array($slipSize, ['a4', 'k80'], true)) {
    $slipSize = 'a4';
}

$autoPrint = !empty($warrantySlipAutoPrint);
$backUrl = (string)($warrantyBackUrl ?? ($baseUrl . '/warranty.php'));
$printerName = trim((string)($warrantyPrinterName ?? ''));
$histories = is_array($warrantyHistories ?? null) ? $warrantyHistories : [];

$statusLabels = [
    'RECEIVED'      => 'Đã tiếp nhận',
    'CHECKING'      => 'Đang kiểm tra',
    'REPAIRING'     => 'Đang sửa chữa',
    'WAITING_PARTS' => 'Chờ linh kiện',
    'COMPLETED'     => 'Đã xử lý xong',
    'REJECTED'      => 'Từ chối bảo hành',
    'RETURNED'      => 'Đã trả khách',
];

$rawStatus = (string)($warrantyRecord['trang_thai'] ?? '');
$statusText = $statusLabels[$rawStatus] ?? $rawStatus;
$isRejected = ($rawStatus === 'REJECTED');
$isRelease = ($slipType === 'release');
$canReleaseSlip = in_array($rawStatus, ['COMPLETED', 'REJECTED', 'RETURNED'], true);

$ticketId = (int)($warrantyRecord['ma_phieu_bao_hanh'] ?? 0);
$ticketCode = (string)($warrantyRecord['ma_so_phieu'] ?? ('#' . $ticketId));
$receiveDate = warranty_slip_date($warrantyRecord['ngay_tiep_nhan'] ?? '', true);
$printDate = date('d/m/Y H:i');

// Tim ngay tra may va nguoi ban giao tu lich su (neu da chuyen RETURNED/COMPLETED)
$releaseDate = $printDate;
$releaseStaff = $printerName ?: ($warrantyRecord['ten_nguoi_tiep_nhan'] ?? '');
foreach (array_reverse($histories) as $h) {
    if (($h['trang_thai_moi'] ?? '') === 'RETURNED') {
        $releaseDate = warranty_slip_date($h['ngay_thuc_hien'] ?? '', true);
        if (!empty($h['ten_nguoi_thuc_hien'])) {
            $releaseStaff = $h['ten_nguoi_thuc_hien'];
        }
        break;
    }
}

$receiverStaff = $warrantyRecord['ten_nguoi_tiep_nhan'] ?: ($printerName ?: 'Nhân viên kỹ thuật');
$customerName = $warrantyRecord['ten_khach_hang'] ?: 'Khách hàng';
$customerPhone = $warrantyRecord['sdt_khach_hang'] ?: 'Chưa cập nhật';
$customerEmail = $warrantyRecord['email_khach_hang'] ?: '';
$customerAddress = $warrantyRecord['dia_chi_khach_hang'] ?: 'Chưa cập nhật';

$productName = $warrantyRecord['ten_san_pham'] ?: 'Không xác định';
$productSku = $warrantyRecord['ma_sku'] ?: ('#' . (int)($warrantyRecord['ma_san_pham'] ?? 0));
$orderCode = $warrantyRecord['ma_so_don_hang'] ?: '—';
$buyDate = warranty_slip_date($warrantyRecord['ngay_mua'] ?? '');
$startDate = warranty_slip_date($warrantyRecord['ngay_bat_dau_bao_hanh'] ?? '');
$endDate = warranty_slip_date($warrantyRecord['ngay_ket_thuc_bao_hanh'] ?? '');

$defectDescription = trim((string)($warrantyRecord['mo_ta_loi'] ?? ''));
$resultDescription = trim((string)($warrantyRecord['ket_qua_xu_ly'] ?? ''));
$noteDescription = trim((string)($warrantyRecord['ghi_chu'] ?? ''));

$docTitle = $isRelease ? 'PHIẾU XUẤT BẢO HÀNH' : 'PHIẾU TIẾP NHẬN BẢO HÀNH';
$docSubtitle = $isRelease
    ? 'Biên bản bàn giao & trả thiết bị sau bảo hành'
    : 'Biên nhận tiếp nhận thiết bị bảo hành';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= warranty_slip_escape($docTitle) ?> <?= warranty_slip_escape($ticketCode) ?> - <?= warranty_slip_escape($appName) ?></title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <style id="warrantyPageSizeStyle">
        <?php if ($slipSize === 'k80'): ?>
        @page {
            size: 80mm auto;
            margin: 4mm;
        }
        <?php else: ?>
        @page {
            size: A4 portrait;
            margin: 12mm;
        }
        <?php endif; ?>
    </style>

    <style>
        :root {
            --ws-primary: #10243e;
            --ws-accent: <?= $isRelease ? '#0f766e' : '#0878d1' ?>;
            --ws-border: #d9e1ea;
            --ws-muted: #5f6f81;
            --ws-bg: #eef2f6;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: var(--ws-bg);
            color: #1f2937;
            font-family: "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            font-size: 14px;
            line-height: 1.5;
        }

        .slip-toolbar {
            position: sticky;
            top: 0;
            z-index: 100;
            background: #ffffff;
            border-bottom: 1px solid var(--ws-border);
            box-shadow: 0 2px 10px rgba(16, 36, 62, 0.06);
            padding: 12px 20px;
        }

        .slip-toolbar-inner {
            max-width: 960px;
            margin: 0 auto;
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
        }

        .slip-stage {
            padding: 28px 16px 48px;
            display: flex;
            justify-content: center;
        }

        .slip-paper {
            position: relative;
            background: #ffffff;
            width: 210mm;
            max-width: 100%;
            min-height: 250mm;
            padding: 16mm 16mm 18mm;
            border-radius: 8px;
            box-shadow: 0 10px 30px rgba(16, 36, 62, 0.12);
            overflow: hidden;
        }

        .slip-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 20px;
            padding-bottom: 14px;
            border-bottom: 2px solid var(--ws-primary);
            margin-bottom: 18px;
        }

        .store-brand {
            display: flex;
            align-items: flex-start;
            gap: 14px;
        }

        .store-logo {
            width: 58px;
            height: 58px;
            object-fit: contain;
            border-radius: 8px;
            border: 1px solid var(--ws-border);
            padding: 4px;
            background: #fff;
            flex-shrink: 0;
        }

        .store-name {
            font-size: 21px;
            font-weight: 800;
            color: var(--ws-primary);
            margin: 0 0 4px;
            line-height: 1.2;
        }

        .store-meta {
            font-size: 12.5px;
            color: var(--ws-muted);
            line-height: 1.45;
        }

        .slip-heading {
            text-align: right;
            flex-shrink: 0;
        }

        .slip-title {
            font-size: 20px;
            font-weight: 800;
            color: var(--ws-accent);
            margin: 0 0 2px;
            letter-spacing: 0.4px;
        }

        .slip-subtitle {
            font-size: 12px;
            color: var(--ws-muted);
            margin-bottom: 8px;
        }

        .slip-meta-line {
            font-size: 13px;
            color: #374151;
            margin-bottom: 2px;
        }

        .slip-status-pill {
            display: inline-block;
            margin-top: 6px;
            padding: 3px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
            border: 1px solid #cbd5e1;
            background: #f8fafc;
            color: #1e293b;
        }

        .slip-status-pill.is-rejected {
            border-color: #f5c2c7;
            background: #f8d7da;
            color: #842029;
        }

        .slip-status-pill.is-done {
            border-color: #badbcc;
            background: #d1e7dd;
            color: #0f5132;
        }

        .info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
            margin-bottom: 16px;
        }

        .info-box {
            border: 1px solid var(--ws-border);
            border-radius: 8px;
            padding: 12px 14px;
            background: #fbfcfd;
        }

        .info-box-title {
            font-size: 12.5px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: var(--ws-primary);
            border-bottom: 1px solid var(--ws-border);
            padding-bottom: 6px;
            margin-bottom: 8px;
        }

        .info-row {
            display: flex;
            gap: 8px;
            margin-bottom: 4px;
            font-size: 13px;
        }

        .info-row:last-child {
            margin-bottom: 0;
        }

        .info-label {
            color: var(--ws-muted);
            min-width: 112px;
            flex-shrink: 0;
        }

        .info-value {
            color: #111827;
            font-weight: 500;
            overflow-wrap: anywhere;
        }

        .section-box {
            border: 1px solid var(--ws-border);
            border-radius: 8px;
            padding: 12px 14px;
            margin-bottom: 14px;
            background: #ffffff;
            break-inside: avoid;
        }

        .section-box.highlight-result {
            border-color: #99f6e4;
            background: #f0fdfa;
        }

        .section-box.highlight-rejected {
            border-color: #f5c2c7;
            background: #fff5f5;
        }

        .section-title {
            font-size: 13px;
            font-weight: 700;
            color: var(--ws-primary);
            margin-bottom: 6px;
        }

        .section-body {
            font-size: 13.5px;
            color: #1f2937;
            white-space: pre-line;
            overflow-wrap: anywhere;
        }

        .history-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12.5px;
            margin-top: 6px;
        }

        .history-table th,
        .history-table td {
            border: 1px solid var(--ws-border);
            padding: 6px 8px;
            text-align: left;
            vertical-align: top;
        }

        .history-table th {
            background: #f1f5f9;
            color: var(--ws-primary);
            font-weight: 700;
        }

        .terms-box {
            font-size: 12px;
            color: var(--ws-muted);
            background: #f8fafc;
            border: 1px dashed #cbd5e1;
            border-radius: 6px;
            padding: 10px 12px;
            margin-top: 10px;
            break-inside: avoid;
        }

        .terms-box ul {
            margin: 4px 0 0;
            padding-left: 18px;
        }

        .signature-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
            margin-top: 26px;
            text-align: center;
            break-inside: avoid;
        }

        .signature-title {
            font-weight: 700;
            color: var(--ws-primary);
            margin-bottom: 2px;
        }

        .signature-sub {
            font-size: 12px;
            font-style: italic;
            color: var(--ws-muted);
            margin-bottom: 56px;
        }

        .signature-name {
            font-weight: 600;
            color: #111827;
        }

        .slip-footer {
            margin-top: 22px;
            padding-top: 10px;
            border-top: 1px dashed var(--ws-border);
            text-align: center;
            font-size: 12px;
            color: var(--ws-muted);
            break-inside: avoid;
        }

        /* ==========================================
           CHE DO KHO K80 (80MM)
        ========================================== */

        .slip-paper.size-k80 {
            width: 80mm;
            min-height: auto;
            padding: 6mm 4.5mm 8mm;
            font-size: 11.5px;
            line-height: 1.4;
        }

        .slip-paper.size-k80 .slip-header {
            flex-direction: column;
            align-items: center;
            text-align: center;
            gap: 8px;
            padding-bottom: 10px;
            margin-bottom: 10px;
            border-bottom: 1px dashed #111827;
        }

        .slip-paper.size-k80 .store-brand {
            flex-direction: column;
            align-items: center;
            gap: 5px;
        }

        .slip-paper.size-k80 .store-logo {
            width: 42px;
            height: 42px;
        }

        .slip-paper.size-k80 .store-name {
            font-size: 15px;
        }

        .slip-paper.size-k80 .slip-heading {
            text-align: center;
            width: 100%;
        }

        .slip-paper.size-k80 .slip-title {
            font-size: 14.5px;
            color: #111827;
        }

        .slip-paper.size-k80 .info-grid {
            grid-template-columns: 1fr;
            gap: 8px;
            margin-bottom: 10px;
        }

        .slip-paper.size-k80 .info-box,
        .slip-paper.size-k80 .section-box {
            border: none;
            border-bottom: 1px dashed #9ca3af;
            border-radius: 0;
            padding: 0 0 8px;
            margin-bottom: 8px;
            background: transparent;
        }

        .slip-paper.size-k80 .info-box-title {
            border-bottom: none;
            padding-bottom: 2px;
            margin-bottom: 4px;
            font-size: 11px;
        }

        .slip-paper.size-k80 .info-row {
            font-size: 11px;
            gap: 4px;
        }

        .slip-paper.size-k80 .info-label {
            min-width: 78px;
        }

        .slip-paper.size-k80 .k80-hide {
            display: none;
        }

        .slip-paper.size-k80 .signature-grid {
            gap: 10px;
            margin-top: 14px;
            font-size: 11px;
        }

        .slip-paper.size-k80 .signature-sub {
            margin-bottom: 34px;
            font-size: 10px;
        }

        @media screen and (max-width: 768px) {
            .slip-paper.size-a4 {
                padding: 18px;
                min-height: auto;
            }

            .slip-paper.size-a4 .slip-header {
                flex-direction: column;
            }

            .slip-paper.size-a4 .slip-heading {
                text-align: left;
            }

            .slip-paper.size-a4 .info-grid,
            .slip-paper.size-a4 .signature-grid {
                grid-template-columns: 1fr;
            }
        }

        @media print {
            body {
                background: #ffffff !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            .no-print {
                display: none !important;
            }

            .slip-stage {
                padding: 0 !important;
                display: block !important;
            }

            .slip-paper {
                width: 100% !important;
                max-width: 100% !important;
                min-height: auto !important;
                margin: 0 !important;
                padding: 0 !important;
                border-radius: 0 !important;
                box-shadow: none !important;
            }

            .slip-paper.size-k80 {
                width: 72mm !important;
                margin: 0 auto !important;
            }
        }
    </style>
</head>
<body>

<!-- THANH CONG CU -->
<div class="slip-toolbar no-print">
    <div class="slip-toolbar-inner">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a href="<?= warranty_slip_escape($backUrl) ?>" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left me-1"></i>
                Quay lại phiếu BH
            </a>

            <div class="btn-group btn-group-sm" role="group" aria-label="Loại phiếu bảo hành">
                <a href="<?= warranty_slip_escape($baseUrl . '/warranty_print.php?id=' . $ticketId . '&type=receive&size=' . $slipSize) ?>"
                   class="btn <?= !$isRelease ? 'btn-primary' : 'btn-outline-primary' ?>">
                    <i class="bi bi-box-arrow-in-down me-1"></i>
                    Phiếu tiếp nhận
                </a>
                <?php if ($canReleaseSlip): ?>
                    <a href="<?= warranty_slip_escape($baseUrl . '/warranty_print.php?id=' . $ticketId . '&type=release&size=' . $slipSize) ?>"
                       class="btn <?= $isRelease ? 'btn-success' : 'btn-outline-success' ?>">
                        <i class="bi bi-box-arrow-up me-1"></i>
                        Phiếu xuất BH
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <div class="d-flex align-items-center gap-2 flex-wrap">
            <div class="btn-group btn-group-sm" role="group" aria-label="Chọn khổ giấy">
                <button
                    type="button"
                    id="btnSlipA4"
                    class="btn <?= $slipSize === 'a4' ? 'btn-dark' : 'btn-outline-dark' ?>"
                    onclick="setWarrantySlipSize('a4')"
                >
                    Khổ A4
                </button>
                <button
                    type="button"
                    id="btnSlipK80"
                    class="btn <?= $slipSize === 'k80' ? 'btn-dark' : 'btn-outline-dark' ?>"
                    onclick="setWarrantySlipSize('k80')"
                >
                    Khổ K80
                </button>
            </div>

            <button type="button" class="btn btn-primary btn-sm px-3" onclick="window.print()">
                <i class="bi bi-printer me-1"></i>
                In phiếu
            </button>
        </div>
    </div>
</div>

<!-- NOI DUNG PHIEU -->
<div class="slip-stage">
    <div id="warrantySlipPaper" class="slip-paper size-<?= warranty_slip_escape($slipSize) ?>">

        <!-- PHAN DAU -->
        <div class="slip-header">
            <div class="store-brand">
                <?php if ($hasLogoFile): ?>
                    <img src="<?= warranty_slip_escape($logoUrl) ?>"
                         alt="<?= warranty_slip_escape($appName) ?>"
                         class="store-logo">
                <?php endif; ?>
                <div>
                    <h1 class="store-name"><?= warranty_slip_escape($appName) ?></h1>
                    <div class="store-meta">
                        <div>Trung tâm Bảo hành &amp; Kỹ thuật máy tính</div>
                        <div>Địa chỉ: Hải Phòng, Việt Nam</div>
                    </div>
                </div>
            </div>

            <div class="slip-heading">
                <div class="slip-title"><?= warranty_slip_escape($docTitle) ?></div>
                <div class="slip-subtitle"><?= warranty_slip_escape($docSubtitle) ?></div>
                <div class="slip-meta-line">
                    Mã phiếu: <strong><?= warranty_slip_escape($ticketCode) ?></strong>
                </div>
                <div class="slip-meta-line">
                    Ngày tiếp nhận: <strong><?= warranty_slip_escape($receiveDate) ?></strong>
                </div>
                <?php if ($isRelease): ?>
                    <div class="slip-meta-line">
                        Ngày xuất trả: <strong><?= warranty_slip_escape($releaseDate) ?></strong>
                    </div>
                <?php else: ?>
                    <div class="slip-meta-line">
                        Ngày in phiếu: <?= warranty_slip_escape($printDate) ?>
                    </div>
                <?php endif; ?>
                <div>
                    <span class="slip-status-pill <?= $isRejected ? 'is-rejected' : ($canReleaseSlip ? 'is-done' : '') ?>">
                        <?= warranty_slip_escape($statusText) ?>
                    </span>
                </div>
            </div>
        </div>

        <!-- THONG TIN KHACH HANG VA SAN PHAM -->
        <div class="info-grid">
            <div class="info-box">
                <div class="info-box-title">Thông tin khách hàng</div>
                <div class="info-row">
                    <span class="info-label">Khách hàng:</span>
                    <span class="info-value"><?= warranty_slip_escape($customerName) ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Điện thoại:</span>
                    <span class="info-value"><?= warranty_slip_escape($customerPhone) ?></span>
                </div>
                <?php if ($customerEmail !== ''): ?>
                    <div class="info-row">
                        <span class="info-label">Email:</span>
                        <span class="info-value"><?= warranty_slip_escape($customerEmail) ?></span>
                    </div>
                <?php endif; ?>
                <div class="info-row">
                    <span class="info-label">Địa chỉ:</span>
                    <span class="info-value"><?= warranty_slip_escape($customerAddress) ?></span>
                </div>
            </div>

            <div class="info-box">
                <div class="info-box-title">Thông tin sản phẩm &amp; bảo hành</div>
                <div class="info-row">
                    <span class="info-label">Sản phẩm:</span>
                    <span class="info-value"><?= warranty_slip_escape($productName) ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Mã SKU:</span>
                    <span class="info-value"><?= warranty_slip_escape($productSku) ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Mã đơn hàng:</span>
                    <span class="info-value"><?= warranty_slip_escape($orderCode) ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Ngày mua:</span>
                    <span class="info-value"><?= warranty_slip_escape($buyDate) ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Thời hạn BH:</span>
                    <span class="info-value">
                        <?= warranty_slip_escape($startDate) ?> — <?= warranty_slip_escape($endDate) ?>
                    </span>
                </div>
            </div>
        </div>

        <!-- TINH TRANG LOI KHI TIEP NHAN -->
        <div class="section-box">
            <div class="section-title">
                1. Mô tả lỗi &amp; tình trạng thiết bị khi tiếp nhận
            </div>
            <div class="section-body"><?= warranty_slip_escape($defectDescription ?: 'Không có mô tả chi tiết.') ?></div>
        </div>

        <?php if ($isRelease): ?>
            <!-- KET QUA XU LY (PHIEU XUAT BH) -->
            <div class="section-box <?= $isRejected ? 'highlight-rejected' : 'highlight-result' ?>">
                <div class="section-title">
                    2. Kết quả kiểm tra &amp; xử lý bảo hành
                </div>
                <div class="section-body">
                    <?= warranty_slip_escape($resultDescription ?: ($isRejected ? 'Thiết bị không đủ điều kiện bảo hành.' : 'Thiết bị đã được kiểm tra và xử lý hoàn tất.')) ?>
                </div>
            </div>

            <?php if (!empty($histories)): ?>
                <div class="section-box k80-hide">
                    <div class="section-title">3. Nhật ký quá trình xử lý kỹ thuật</div>
                    <table class="history-table">
                        <thead>
                            <tr>
                                <th style="width: 125px;">Thời gian</th>
                                <th style="width: 135px;">Trạng thái</th>
                                <th>Nội dung xử lý</th>
                                <th style="width: 130px;">Người thực hiện</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($histories as $h): ?>
                                <?php
                                $hStatus = $statusLabels[$h['trang_thai_moi'] ?? ''] ?? ($h['trang_thai_moi'] ?? '—');
                                ?>
                                <tr>
                                    <td><?= warranty_slip_escape(warranty_slip_date($h['ngay_thuc_hien'] ?? '', true)) ?></td>
                                    <td><strong><?= warranty_slip_escape($hStatus) ?></strong></td>
                                    <td><?= warranty_slip_escape($h['noi_dung_xu_ly'] ?: ($h['ghi_chu'] ?: '—')) ?></td>
                                    <td><?= warranty_slip_escape($h['ten_nguoi_thuc_hien'] ?: 'Hệ thống') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <!-- GHI CHU / PHU KIEN -->
        <div class="section-box">
            <div class="section-title">
                <?= $isRelease ? 'Ghi chú bàn giao &amp; phụ kiện trả kèm' : '2. Ghi chú tiếp nhận &amp; phụ kiện kèm theo' ?>
            </div>
            <div class="section-body"><?= warranty_slip_escape($noteDescription ?: 'Không có ghi chú bổ sung.') ?></div>
        </div>

        <!-- DIEU KHOAN / CAM KET -->
        <div class="terms-box">
            <?php if ($isRelease): ?>
                <strong>Xác nhận bàn giao thiết bị:</strong>
                <ul>
                    <li>Khách hàng đã kiểm tra ngoại quan, tình trạng hoạt động và nhận đầy đủ thiết bị cùng phụ kiện kèm theo.</li>
                    <li>Mọi thắc mắc sau bàn giao vui lòng mang kèm phiếu này đến trung tâm kỹ thuật <?= warranty_slip_escape($appName) ?> để được hỗ trợ.</li>
                </ul>
            <?php else: ?>
                <strong>Lưu ý dành cho khách hàng khi gửi bảo hành:</strong>
                <ul>
                    <li>Quý khách vui lòng giữ lại Phiếu tiếp nhận bảo hành này và xuất trình khi đến nhận lại thiết bị.</li>
                    <li>Quý khách vui lòng sao lưu dữ liệu cá nhân trước khi bảo hành; cửa hàng không chịu trách nhiệm về dữ liệu trong quá trình sửa chữa/thay thế linh kiện.</li>
                    <li>Thời gian xử lý dự kiến sẽ được nhân viên kỹ thuật thông báo qua số điện thoại đăng ký.</li>
                </ul>
            <?php endif; ?>
        </div>

        <!-- CHU KY -->
        <div class="signature-grid">
            <div>
                <div class="signature-title">
                    <?= $isRelease ? 'Khách hàng nhận máy' : 'Khách hàng gửi máy' ?>
                </div>
                <div class="signature-sub">(Ký, ghi rõ họ tên)</div>
                <div class="signature-name"><?= warranty_slip_escape($customerName) ?></div>
            </div>

            <div>
                <div class="signature-title">
                    <?= $isRelease ? 'NV kỹ thuật bàn giao' : 'NV kỹ thuật tiếp nhận' ?>
                </div>
                <div class="signature-sub">(Ký, ghi rõ họ tên)</div>
                <div class="signature-name">
                    <?= warranty_slip_escape($isRelease ? ($releaseStaff ?: $receiverStaff) : $receiverStaff) ?>
                </div>
            </div>
        </div>

        <!-- CHAN TRANG -->
        <div class="slip-footer">
            <strong><?= warranty_slip_escape($appName) ?></strong> — Cảm ơn Quý khách đã tin tưởng sử dụng dịch vụ bảo hành!
        </div>

    </div>
</div>

<script>
    function setWarrantySlipSize(size) {
        var paper = document.getElementById('warrantySlipPaper');
        var btnA4 = document.getElementById('btnSlipA4');
        var btnK80 = document.getElementById('btnSlipK80');
        var pageStyle = document.getElementById('warrantyPageSizeStyle');
        if (!paper) return;

        if (size === 'k80') {
            paper.classList.remove('size-a4');
            paper.classList.add('size-k80');
            btnK80.classList.replace('btn-outline-dark', 'btn-dark');
            btnA4.classList.replace('btn-dark', 'btn-outline-dark');
            if (pageStyle) {
                pageStyle.textContent = '@page { size: 80mm auto; margin: 4mm; }';
            }
        } else {
            paper.classList.remove('size-k80');
            paper.classList.add('size-a4');
            btnA4.classList.replace('btn-outline-dark', 'btn-dark');
            btnK80.classList.replace('btn-dark', 'btn-outline-dark');
            if (pageStyle) {
                pageStyle.textContent = '@page { size: A4 portrait; margin: 12mm; }';
            }
        }

        if (window.history && window.history.replaceState) {
            var url = new URL(window.location.href);
            url.searchParams.set('size', size);
            window.history.replaceState({}, '', url.toString());
        }
    }

    <?php if ($autoPrint): ?>
    window.addEventListener('load', function () {
        setTimeout(function () {
            window.print();
        }, 250);
    });
    <?php endif; ?>
</script>

</body>
</html>
