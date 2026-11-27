<?php
// =====================================================
// HP COMPUTER
// FILE: includes/invoice_template.php
// CHUC NANG: MAU HIEN THI VA IN HOA DON BAN HANG (A4 / K80)
// =====================================================

if (!defined('INVOICE_RENDER_ALLOWED')) {
    http_response_code(403);
    exit('Truy cập không hợp lệ.');
}

// =====================================================
// 1. HAM HO TRO
// =====================================================

if (!function_exists('invoice_escape')) {
    function invoice_escape($value)
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('invoice_money')) {
    function invoice_money($value)
    {
        return number_format((float)$value, 0, ',', '.') . 'đ';
    }
}

if (!function_exists('invoice_read_three_digits')) {
    function invoice_read_three_digits($number, $readZeroHundred = false)
    {
        $digits = ['không', 'một', 'hai', 'ba', 'bốn', 'năm', 'sáu', 'bảy', 'tám', 'chín'];

        $hundred = intdiv($number, 100);
        $ten = intdiv($number % 100, 10);
        $unit = $number % 10;

        $parts = [];

        if ($hundred > 0 || $readZeroHundred) {
            $parts[] = $digits[$hundred] . ' trăm';
        }

        if ($ten > 1) {
            $parts[] = $digits[$ten] . ' mươi';
            if ($unit === 1) {
                $parts[] = 'mốt';
            } elseif ($unit === 4) {
                $parts[] = 'tư';
            } elseif ($unit === 5) {
                $parts[] = 'lăm';
            } elseif ($unit > 0) {
                $parts[] = $digits[$unit];
            }
        } elseif ($ten === 1) {
            $parts[] = 'mười';
            if ($unit === 5) {
                $parts[] = 'lăm';
            } elseif ($unit > 0) {
                $parts[] = $digits[$unit];
            }
        } else {
            if ($unit > 0) {
                if ($hundred > 0 || $readZeroHundred) {
                    $parts[] = 'lẻ';
                }
                $parts[] = $digits[$unit];
            }
        }

        return implode(' ', $parts);
    }
}

if (!function_exists('invoice_money_to_words')) {
    function invoice_money_to_words($amount)
    {
        $number = (int)round((float)$amount);

        if ($number === 0) {
            return 'Không đồng';
        }

        $isNegative = $number < 0;
        if ($isNegative) {
            $number = abs($number);
        }

        $units = ['', 'nghìn', 'triệu', 'tỷ', 'nghìn tỷ', 'triệu tỷ'];
        $groups = [];

        while ($number > 0) {
            $groups[] = $number % 1000;
            $number = intdiv($number, 1000);
        }

        $parts = [];
        $highestIndex = count($groups) - 1;

        for ($i = $highestIndex; $i >= 0; $i--) {
            $groupValue = $groups[$i];
            if ($groupValue === 0) {
                continue;
            }

            $readZeroHundred = ($i < $highestIndex);
            $text = invoice_read_three_digits($groupValue, $readZeroHundred);

            if ($units[$i] !== '') {
                $text .= ' ' . $units[$i];
            }

            $parts[] = $text;
        }

        $result = trim(implode(' ', $parts));
        if ($isNegative) {
            $result = 'âm ' . $result;
        }

        $firstChar = mb_strtoupper(mb_substr($result, 0, 1, 'UTF-8'), 'UTF-8');
        $rest = mb_substr($result, 1, null, 'UTF-8');

        return $firstChar . $rest . ' đồng chẵn';
    }
}

// =====================================================
// 2. CHUAN BI DU LIEU HIEN THI
// =====================================================

$baseUrl = rtrim(defined('BASE_URL') ? BASE_URL : '', '/');
$appName = defined('APP_NAME') ? APP_NAME : 'HP COMPUTER';
$logoUrl = $baseUrl . '/assets/images/logo.png';
$hasLogoFile = is_file(__DIR__ . '/../assets/images/logo.png');

$invoiceSize = strtolower((string)($invoiceSize ?? 'a4'));
if (!in_array($invoiceSize, ['a4', 'k80'], true)) {
    $invoiceSize = 'a4';
}

$autoPrint = !empty($invoiceAutoPrint);
$isAdminView = !empty($invoiceIsAdmin);
$printerName = trim((string)($invoicePrinterName ?? ''));
$backUrl = (string)($invoiceBackUrl ?? ($baseUrl . '/orders.php'));

$orderStatusLabels = [
    'PENDING' => 'Chờ xác nhận',
    'CONFIRMED' => 'Đã xác nhận',
    'PROCESSING' => 'Đang chuẩn bị hàng',
    'SHIPPING' => 'Đang giao hàng',
    'COMPLETED' => 'Hoàn thành',
    'CANCELLED' => 'Đã hủy',
];

$paymentStatusLabels = [
    'UNPAID' => 'Chưa thanh toán',
    'PARTIAL' => 'Thanh toán một phần',
    'PAID' => 'Đã thanh toán',
    'REFUNDED' => 'Đã hoàn tiền',
];

$paymentMethodLabels = [
    'CASH' => 'Tiền mặt tại cửa hàng',
    'BANK_TRANSFER' => 'Chuyển khoản ngân hàng',
    'COD' => 'Thanh toán khi nhận hàng (COD)',
];

$paymentTxStatusLabels = [
    'PENDING' => 'Đang chờ xử lý',
    'SUCCESS' => 'Thành công',
    'FAILED' => 'Thất bại',
    'CANCELLED' => 'Đã hủy',
    'REFUNDED' => 'Đã hoàn tiền',
];

$rawOrderStatus = (string)($invoiceOrder['trang_thai_don_hang'] ?? '');
$rawPaymentStatus = (string)($invoiceOrder['trang_thai_thanh_toan'] ?? '');
$isCancelled = ($rawOrderStatus === 'CANCELLED');

$orderStatusText = $orderStatusLabels[$rawOrderStatus] ?? $rawOrderStatus;
$paymentStatusText = $paymentStatusLabels[$rawPaymentStatus] ?? $rawPaymentStatus;

$orderCode = (string)($invoiceOrder['ma_so_don_hang'] ?? ('#' . (int)($invoiceOrder['ma_don_hang'] ?? 0)));
$orderDate = !empty($invoiceOrder['ngay_dat'])
    ? date('d/m/Y H:i', strtotime($invoiceOrder['ngay_dat']))
    : date('d/m/Y H:i');
$printDate = date('d/m/Y H:i');

$customerName = $invoiceOrder['ten_khach_hang'] ?: ($invoiceOrder['ten_nguoi_nhan'] ?? 'Khách lẻ');
$customerPhone = $invoiceOrder['sdt_khach_hang'] ?: ($invoiceOrder['sdt_nguoi_nhan'] ?? '');
$customerEmail = $invoiceOrder['email_khach_hang'] ?? '';

$receiverName = $invoiceOrder['ten_nguoi_nhan'] ?? $customerName;
$receiverPhone = $invoiceOrder['sdt_nguoi_nhan'] ?? $customerPhone;
$shippingAddress = $invoiceOrder['dia_chi_giao_hang'] ?? '';
$orderNote = trim((string)($invoiceOrder['ghi_chu'] ?? ''));

$latestPayment = !empty($invoicePayments) ? $invoicePayments[0] : null;
$paymentMethodText = $latestPayment
    ? ($paymentMethodLabels[$latestPayment['phuong_thuc']] ?? $latestPayment['phuong_thuc'])
    : 'Chưa xác định';
$paymentTransactionCode = $latestPayment['ma_giao_dich'] ?? '';
$paymentTxStatusText = $latestPayment
    ? ($paymentTxStatusLabels[$latestPayment['trang_thai']] ?? $latestPayment['trang_thai'])
    : '';

$totalQuantity = 0;
foreach ($invoiceItems as $item) {
    $totalQuantity += (int)($item['so_luong'] ?? 0);
}

$subtotal = (float)($invoiceOrder['tam_tinh'] ?? 0);
$discount = (float)($invoiceOrder['tien_giam_gia'] ?? 0);
$shippingFee = (float)($invoiceOrder['phi_van_chuyen'] ?? 0);
$grandTotal = (float)($invoiceOrder['tong_tien'] ?? 0);
$amountInWords = invoice_money_to_words($grandTotal);

?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hóa đơn <?= invoice_escape($orderCode) ?> - <?= invoice_escape($appName) ?></title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <style id="printPageSizeStyle">
        <?php if ($invoiceSize === 'k80'): ?>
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
            --inv-primary: #10243e;
            --inv-accent: #0878d1;
            --inv-border: #d9e1ea;
            --inv-muted: #5f6f81;
            --inv-bg: #eef2f6;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: var(--inv-bg);
            color: #1f2937;
            font-family: "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            font-size: 14px;
            line-height: 1.5;
        }

        /* ==========================================
           THANH CONG CU (AN KHI IN)
        ========================================== */

        .invoice-toolbar {
            position: sticky;
            top: 0;
            z-index: 100;
            background: #ffffff;
            border-bottom: 1px solid var(--inv-border);
            box-shadow: 0 2px 10px rgba(16, 36, 62, 0.06);
            padding: 12px 20px;
        }

        .invoice-toolbar-inner {
            max-width: 960px;
            margin: 0 auto;
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
        }

        .invoice-stage {
            padding: 28px 16px 48px;
            display: flex;
            justify-content: center;
        }

        /* ==========================================
           KHUNG GIAY HOA DON (A4 MAC DINH)
        ========================================== */

        .invoice-paper {
            position: relative;
            background: #ffffff;
            width: 210mm;
            max-width: 100%;
            min-height: 260mm;
            padding: 16mm 16mm 18mm;
            border-radius: 8px;
            box-shadow: 0 10px 30px rgba(16, 36, 62, 0.12);
            overflow: hidden;
        }

        .invoice-watermark {
            position: absolute;
            top: 42%;
            left: 50%;
            transform: translate(-50%, -50%) rotate(-28deg);
            font-size: 46px;
            font-weight: 800;
            color: rgba(220, 53, 69, 0.14);
            border: 5px solid rgba(220, 53, 69, 0.22);
            padding: 10px 26px;
            border-radius: 10px;
            letter-spacing: 3px;
            white-space: nowrap;
            pointer-events: none;
            z-index: 2;
        }

        .invoice-content {
            position: relative;
            z-index: 3;
        }

        /* Header */
        .invoice-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 20px;
            padding-bottom: 16px;
            border-bottom: 2px solid var(--inv-primary);
            margin-bottom: 18px;
        }

        .store-brand {
            display: flex;
            align-items: flex-start;
            gap: 14px;
        }

        .store-logo {
            width: 62px;
            height: 62px;
            object-fit: contain;
            border-radius: 8px;
            border: 1px solid var(--inv-border);
            padding: 4px;
            background: #fff;
            flex-shrink: 0;
        }

        .store-name {
            font-size: 22px;
            font-weight: 800;
            color: var(--inv-primary);
            letter-spacing: 0.4px;
            line-height: 1.2;
            margin: 0 0 4px;
        }

        .store-meta {
            font-size: 12.5px;
            color: var(--inv-muted);
            line-height: 1.45;
        }

        .invoice-heading {
            text-align: right;
            flex-shrink: 0;
        }

        .invoice-title {
            font-size: 21px;
            font-weight: 800;
            color: var(--inv-accent);
            margin: 0 0 6px;
            letter-spacing: 0.5px;
        }

        .invoice-meta-line {
            font-size: 13px;
            color: #374151;
            margin-bottom: 2px;
        }

        .invoice-status-pill {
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

        .invoice-status-pill.is-cancelled {
            border-color: #f5c2c7;
            background: #f8d7da;
            color: #842029;
        }

        .invoice-status-pill.is-paid {
            border-color: #badbcc;
            background: #d1e7dd;
            color: #0f5132;
        }

        /* Info Boxes */
        .info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
            margin-bottom: 18px;
        }

        .info-box {
            border: 1px solid var(--inv-border);
            border-radius: 8px;
            padding: 12px 14px;
            background: #fbfcfd;
        }

        .info-box-title {
            font-size: 12.5px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: var(--inv-primary);
            border-bottom: 1px solid var(--inv-border);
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
            color: var(--inv-muted);
            min-width: 108px;
            flex-shrink: 0;
        }

        .info-value {
            color: #111827;
            font-weight: 500;
            overflow-wrap: anywhere;
        }

        /* Items Table */
        .invoice-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
            font-size: 13px;
        }

        .invoice-table th {
            background: var(--inv-primary);
            color: #ffffff;
            font-weight: 600;
            padding: 9px 8px;
            border: 1px solid var(--inv-primary);
            text-align: left;
            white-space: nowrap;
        }

        .invoice-table td {
            padding: 8px;
            border: 1px solid var(--inv-border);
            vertical-align: top;
        }

        .invoice-table tbody tr:nth-child(even) {
            background: #fafbfd;
        }

        .invoice-table tr {
            break-inside: avoid;
        }

        .item-name {
            font-weight: 600;
            color: #111827;
        }

        .item-sub {
            font-size: 11.5px;
            color: var(--inv-muted);
            margin-top: 2px;
        }

        .col-center {
            text-align: center !important;
        }

        .col-right {
            text-align: right !important;
            white-space: nowrap;
        }

        /* Bottom Summary */
        .summary-section {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 20px;
            margin-bottom: 18px;
            break-inside: avoid;
        }

        .summary-left {
            flex: 1;
            font-size: 13px;
        }

        .amount-words-box {
            background: #f8fafc;
            border: 1px dashed #b9c6d6;
            border-radius: 6px;
            padding: 10px 12px;
            margin-bottom: 10px;
        }

        .amount-words-label {
            font-size: 12px;
            color: var(--inv-muted);
            margin-bottom: 2px;
        }

        .amount-words-text {
            font-weight: 700;
            font-style: italic;
            color: var(--inv-primary);
        }

        .order-note-box {
            font-size: 12.5px;
            color: #374151;
            background: #fffbeb;
            border: 1px solid #fde68a;
            border-radius: 6px;
            padding: 8px 10px;
        }

        .summary-totals {
            width: 280px;
            flex-shrink: 0;
            border: 1px solid var(--inv-border);
            border-radius: 8px;
            padding: 12px 14px;
            background: #fbfcfd;
        }

        .total-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-bottom: 6px;
            font-size: 13px;
        }

        .total-row.grand-total {
            border-top: 2px solid var(--inv-primary);
            padding-top: 8px;
            margin-top: 8px;
            margin-bottom: 0;
            font-size: 15.5px;
            font-weight: 800;
            color: #b91c1c;
        }

        /* Signatures */
        .signature-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
            margin-top: 28px;
            text-align: center;
            break-inside: avoid;
        }

        .signature-title {
            font-weight: 700;
            color: var(--inv-primary);
            margin-bottom: 2px;
        }

        .signature-sub {
            font-size: 12px;
            font-style: italic;
            color: var(--inv-muted);
            margin-bottom: 58px;
        }

        .signature-name {
            font-weight: 600;
            color: #111827;
        }

        /* Footer */
        .invoice-footer {
            margin-top: 24px;
            padding-top: 12px;
            border-top: 1px dashed var(--inv-border);
            text-align: center;
            font-size: 12px;
            color: var(--inv-muted);
            break-inside: avoid;
        }

        /* ==========================================
           CHE DO KHO K80 (PHIEU THU NHIET 80MM)
        ========================================== */

        .invoice-paper.size-k80 {
            width: 80mm;
            min-height: auto;
            padding: 6mm 4.5mm 8mm;
            font-size: 11.5px;
            line-height: 1.4;
        }

        .invoice-paper.size-k80 .invoice-watermark {
            font-size: 22px;
            padding: 6px 12px;
            border-width: 3px;
        }

        .invoice-paper.size-k80 .invoice-header {
            flex-direction: column;
            align-items: center;
            text-align: center;
            gap: 8px;
            padding-bottom: 10px;
            margin-bottom: 10px;
            border-bottom: 1px dashed #111827;
        }

        .invoice-paper.size-k80 .store-brand {
            flex-direction: column;
            align-items: center;
            gap: 6px;
        }

        .invoice-paper.size-k80 .store-logo {
            width: 44px;
            height: 44px;
        }

        .invoice-paper.size-k80 .store-name {
            font-size: 15px;
        }

        .invoice-paper.size-k80 .store-meta {
            font-size: 10.5px;
        }

        .invoice-paper.size-k80 .invoice-heading {
            text-align: center;
            width: 100%;
        }

        .invoice-paper.size-k80 .invoice-title {
            font-size: 15px;
            color: #111827;
        }

        .invoice-paper.size-k80 .invoice-meta-line {
            font-size: 11px;
        }

        .invoice-paper.size-k80 .info-grid {
            grid-template-columns: 1fr;
            gap: 8px;
            margin-bottom: 10px;
        }

        .invoice-paper.size-k80 .info-box {
            border: none;
            border-bottom: 1px dashed #9ca3af;
            border-radius: 0;
            padding: 0 0 8px;
            background: transparent;
        }

        .invoice-paper.size-k80 .info-box-title {
            font-size: 11px;
            border-bottom: none;
            padding-bottom: 2px;
            margin-bottom: 4px;
        }

        .invoice-paper.size-k80 .info-row {
            font-size: 11px;
            gap: 4px;
        }

        .invoice-paper.size-k80 .info-label {
            min-width: 72px;
        }

        .invoice-paper.size-k80 .invoice-table {
            font-size: 11px;
            margin-bottom: 10px;
        }

        .invoice-paper.size-k80 .invoice-table th {
            background: transparent;
            color: #111827;
            border: none;
            border-top: 1px dashed #111827;
            border-bottom: 1px dashed #111827;
            padding: 5px 3px;
            font-size: 10.5px;
        }

        .invoice-paper.size-k80 .invoice-table td {
            border: none;
            border-bottom: 1px dotted #d1d5db;
            padding: 5px 3px;
        }

        .invoice-paper.size-k80 .invoice-table tbody tr:nth-child(even) {
            background: transparent;
        }

        .invoice-paper.size-k80 .col-k80-hide {
            display: none;
        }

        .k80-only-inline {
            display: none;
        }

        .invoice-paper.size-k80 .k80-only-inline {
            display: inline;
        }

        .invoice-paper.size-k80 .summary-section {
            flex-direction: column-reverse;
            gap: 10px;
            margin-bottom: 10px;
        }

        .invoice-paper.size-k80 .summary-totals {
            width: 100%;
            border: none;
            border-top: 1px dashed #111827;
            border-radius: 0;
            padding: 8px 0 0;
            background: transparent;
        }

        .invoice-paper.size-k80 .total-row {
            font-size: 11.5px;
        }

        .invoice-paper.size-k80 .total-row.grand-total {
            font-size: 13.5px;
            border-top: 1px dashed #111827;
            color: #111827;
        }

        .invoice-paper.size-k80 .amount-words-box {
            padding: 6px 8px;
            font-size: 10.5px;
            margin-bottom: 6px;
        }

        .invoice-paper.size-k80 .signature-grid {
            display: none;
        }

        .invoice-paper.size-k80 .invoice-footer {
            margin-top: 10px;
            padding-top: 8px;
            font-size: 10.5px;
        }

        /* Responsive tren man hinh nho (A4 preview) */
        @media screen and (max-width: 768px) {
            .invoice-paper.size-a4 {
                padding: 18px;
                min-height: auto;
            }

            .invoice-paper.size-a4 .invoice-header {
                flex-direction: column;
            }

            .invoice-paper.size-a4 .invoice-heading {
                text-align: left;
            }

            .invoice-paper.size-a4 .info-grid,
            .invoice-paper.size-a4 .signature-grid {
                grid-template-columns: 1fr;
            }

            .invoice-paper.size-a4 .summary-section {
                flex-direction: column;
            }

            .invoice-paper.size-a4 .summary-totals {
                width: 100%;
            }
        }

        /* ==========================================
           DINH DANG KHI IN (@media print)
        ========================================== */

        @media print {
            body {
                background: #ffffff !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            .no-print {
                display: none !important;
            }

            .invoice-stage {
                padding: 0 !important;
                display: block !important;
            }

            .invoice-paper {
                width: 100% !important;
                max-width: 100% !important;
                min-height: auto !important;
                margin: 0 !important;
                padding: 0 !important;
                border-radius: 0 !important;
                box-shadow: none !important;
            }

            .invoice-paper.size-k80 {
                width: 72mm !important;
                margin: 0 auto !important;
            }
        }
    </style>
</head>
<body>

<!-- THANH DIEU KHIEN IN -->
<div class="invoice-toolbar no-print">
    <div class="invoice-toolbar-inner">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a href="<?= invoice_escape($backUrl) ?>" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left me-1"></i>
                Quay lại đơn hàng
            </a>
            <span class="text-muted small ms-1">
                Đơn hàng: <strong class="text-dark"><?= invoice_escape($orderCode) ?></strong>
            </span>
        </div>

        <div class="d-flex align-items-center gap-2 flex-wrap">
            <div class="btn-group btn-group-sm" role="group" aria-label="Chọn khổ giấy in">
                <button
                    type="button"
                    id="btnSizeA4"
                    class="btn <?= $invoiceSize === 'a4' ? 'btn-primary' : 'btn-outline-primary' ?>"
                    onclick="setInvoiceSize('a4')"
                >
                    <i class="bi bi-file-earmark-text me-1"></i>
                    Khổ A4
                </button>
                <button
                    type="button"
                    id="btnSizeK80"
                    class="btn <?= $invoiceSize === 'k80' ? 'btn-primary' : 'btn-outline-primary' ?>"
                    onclick="setInvoiceSize('k80')"
                >
                    <i class="bi bi-receipt me-1"></i>
                    Khổ K80
                </button>
            </div>

            <button type="button" class="btn btn-success btn-sm px-3" onclick="window.print()">
                <i class="bi bi-printer me-1"></i>
                In hóa đơn
            </button>
        </div>
    </div>
</div>

<!-- NOI DUNG HOA DON -->
<div class="invoice-stage">
    <div id="invoicePaper" class="invoice-paper size-<?= invoice_escape($invoiceSize) ?>">

        <?php if ($isCancelled): ?>
            <div class="invoice-watermark">ĐƠN HÀNG ĐÃ HỦY</div>
        <?php endif; ?>

        <div class="invoice-content">

            <!-- PHAN DAU HOA DON -->
            <div class="invoice-header">
                <div class="store-brand">
                    <?php if ($hasLogoFile): ?>
                        <img
                            src="<?= invoice_escape($logoUrl) ?>"
                            alt="<?= invoice_escape($appName) ?>"
                            class="store-logo"
                        >
                    <?php endif; ?>
                    <div>
                        <h1 class="store-name"><?= invoice_escape($appName) ?></h1>
                        <div class="store-meta">
                            <div>Hệ thống kinh doanh máy tính, linh kiện và thiết bị công nghệ</div>
                            <div>Địa chỉ: Hải Phòng, Việt Nam</div>
                        </div>
                    </div>
                </div>

                <div class="invoice-heading">
                    <div class="invoice-title">HÓA ĐƠN BÁN HÀNG</div>
                    <div class="invoice-meta-line">
                        Số hóa đơn: <strong><?= invoice_escape($orderCode) ?></strong>
                    </div>
                    <div class="invoice-meta-line">
                        Ngày đặt: <strong><?= invoice_escape($orderDate) ?></strong>
                    </div>
                    <div class="invoice-meta-line">
                        Ngày in: <?= invoice_escape($printDate) ?>
                    </div>
                    <div>
                        <span class="invoice-status-pill <?= $isCancelled ? 'is-cancelled' : ($rawPaymentStatus === 'PAID' ? 'is-paid' : '') ?>">
                            <?= invoice_escape($orderStatusText) ?> · <?= invoice_escape($paymentStatusText) ?>
                        </span>
                    </div>
                </div>
            </div>

            <!-- THONG TIN KHACH HANG VA THANH TOAN -->
            <div class="info-grid">
                <div class="info-box">
                    <div class="info-box-title">Thông tin khách hàng &amp; giao hàng</div>

                    <div class="info-row">
                        <span class="info-label">Khách hàng:</span>
                        <span class="info-value"><?= invoice_escape($customerName) ?></span>
                    </div>

                    <?php if ($receiverName !== '' && $receiverName !== $customerName): ?>
                        <div class="info-row">
                            <span class="info-label">Người nhận:</span>
                            <span class="info-value"><?= invoice_escape($receiverName) ?></span>
                        </div>
                    <?php endif; ?>

                    <div class="info-row">
                        <span class="info-label">Điện thoại:</span>
                        <span class="info-value"><?= invoice_escape($receiverPhone ?: $customerPhone ?: 'Chưa cập nhật') ?></span>
                    </div>

                    <?php if ($customerEmail !== ''): ?>
                        <div class="info-row">
                            <span class="info-label">Email:</span>
                            <span class="info-value"><?= invoice_escape($customerEmail) ?></span>
                        </div>
                    <?php endif; ?>

                    <div class="info-row">
                        <span class="info-label">Địa chỉ giao:</span>
                        <span class="info-value"><?= invoice_escape($shippingAddress ?: 'Nhận tại cửa hàng') ?></span>
                    </div>
                </div>

                <div class="info-box">
                    <div class="info-box-title">Thông tin thanh toán</div>

                    <div class="info-row">
                        <span class="info-label">Phương thức:</span>
                        <span class="info-value"><?= invoice_escape($paymentMethodText) ?></span>
                    </div>

                    <div class="info-row">
                        <span class="info-label">Thanh toán:</span>
                        <span class="info-value"><?= invoice_escape($paymentStatusText) ?></span>
                    </div>

                    <?php if ($paymentTransactionCode !== ''): ?>
                        <div class="info-row">
                            <span class="info-label">Mã giao dịch:</span>
                            <span class="info-value"><?= invoice_escape($paymentTransactionCode) ?></span>
                        </div>
                    <?php endif; ?>

                    <?php if ($paymentTxStatusText !== ''): ?>
                        <div class="info-row">
                            <span class="info-label">Giao dịch:</span>
                            <span class="info-value"><?= invoice_escape($paymentTxStatusText) ?></span>
                        </div>
                    <?php endif; ?>

                    <?php if ($isAdminView && $printerName !== ''): ?>
                        <div class="info-row">
                            <span class="info-label">Nhân viên in:</span>
                            <span class="info-value"><?= invoice_escape($printerName) ?></span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- BANG SAN PHAM -->
            <table class="invoice-table">
                <thead>
                    <tr>
                        <th class="col-center col-k80-hide" style="width: 42px;">STT</th>
                        <th>Sản phẩm</th>
                        <th class="col-center col-k80-hide" style="width: 78px;">Bảo hành</th>
                        <th class="col-center" style="width: 48px;">SL</th>
                        <th class="col-right" style="width: 105px;">Đơn giá</th>
                        <th class="col-right col-k80-hide" style="width: 95px;">Giảm giá</th>
                        <th class="col-right" style="width: 115px;">Thành tiền</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($invoiceItems)): ?>
                        <tr>
                            <td colspan="7" class="col-center text-muted py-3">
                                Đơn hàng chưa có sản phẩm.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($invoiceItems as $index => $item): ?>
                            <?php
                            $sku = trim((string)($item['ma_sku'] ?? ''));
                            $warrantyMonths = (int)($item['thoi_han_bao_hanh'] ?? 0);
                            $itemDiscount = (float)($item['tien_giam_gia'] ?? 0);
                            ?>
                            <tr>
                                <td class="col-center col-k80-hide"><?= $index + 1 ?></td>
                                <td>
                                    <div class="item-name"><?= invoice_escape($item['ten_san_pham']) ?></div>
                                    <div class="item-sub">
                                        <?php if ($sku !== ''): ?>
                                            SKU: <?= invoice_escape($sku) ?>
                                        <?php else: ?>
                                            Mã SP: #<?= (int)$item['ma_san_pham'] ?>
                                        <?php endif; ?>
                                        <?php if ($warrantyMonths > 0): ?>
                                            <span class="k80-only-inline">· BH: <?= $warrantyMonths ?> tháng</span>
                                        <?php endif; ?>
                                        <?php if ($itemDiscount > 0): ?>
                                            <span class="k80-only-inline">· Giảm: -<?= invoice_money($itemDiscount) ?></span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="col-center col-k80-hide">
                                    <?= $warrantyMonths > 0 ? ($warrantyMonths . ' tháng') : '—' ?>
                                </td>
                                <td class="col-center"><?= number_format((int)$item['so_luong']) ?></td>
                                <td class="col-right"><?= invoice_money($item['don_gia']) ?></td>
                                <td class="col-right col-k80-hide">
                                    <?= $itemDiscount > 0 ? ('-' . invoice_money($itemDiscount)) : '0đ' ?>
                                </td>
                                <td class="col-right"><strong><?= invoice_money($item['thanh_tien']) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>

            <!-- TONG KET THANH TOAN -->
            <div class="summary-section">
                <div class="summary-left">
                    <div class="amount-words-box">
                        <div class="amount-words-label">Số tiền viết bằng chữ:</div>
                        <div class="amount-words-text"><?= invoice_escape($amountInWords) ?></div>
                    </div>

                    <?php if ($orderNote !== ''): ?>
                        <div class="order-note-box">
                            <strong>Ghi chú đơn hàng:</strong>
                            <?= nl2br(invoice_escape($orderNote)) ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="summary-totals">
                    <div class="total-row">
                        <span>Tổng số lượng:</span>
                        <strong><?= number_format($totalQuantity) ?> sản phẩm</strong>
                    </div>

                    <div class="total-row">
                        <span>Tạm tính:</span>
                        <strong><?= invoice_money($subtotal) ?></strong>
                    </div>

                    <div class="total-row">
                        <span>Giảm giá:</span>
                        <strong><?= $discount > 0 ? ('-' . invoice_money($discount)) : '0đ' ?></strong>
                    </div>

                    <div class="total-row">
                        <span>Phí vận chuyển:</span>
                        <strong><?= invoice_money($shippingFee) ?></strong>
                    </div>

                    <div class="total-row grand-total">
                        <span>TỔNG THANH TOÁN:</span>
                        <span><?= invoice_money($grandTotal) ?></span>
                    </div>
                </div>
            </div>

            <!-- CHU KY (HIEN THI O KHO A4) -->
            <div class="signature-grid">
                <div>
                    <div class="signature-title">Người mua hàng</div>
                    <div class="signature-sub">(Ký, ghi rõ họ tên)</div>
                    <div class="signature-name"><?= invoice_escape($receiverName) ?></div>
                </div>

                <div>
                    <div class="signature-title">Người bán hàng</div>
                    <div class="signature-sub">(Ký, ghi rõ họ tên)</div>
                    <div class="signature-name">
                        <?= $isAdminView && $printerName !== '' ? invoice_escape($printerName) : invoice_escape($appName) ?>
                    </div>
                </div>
            </div>

            <!-- CHAN TRANG -->
            <div class="invoice-footer">
                <div><strong>Cảm ơn Quý khách đã tin tưởng và mua sắm tại <?= invoice_escape($appName) ?>!</strong></div>
                <div>Vui lòng giữ lại hóa đơn để đối chiếu khi bảo hành hoặc đổi trả sản phẩm.</div>
            </div>

        </div>
    </div>
</div>

<script>
    function setInvoiceSize(size) {
        var paper = document.getElementById('invoicePaper');
        var btnA4 = document.getElementById('btnSizeA4');
        var btnK80 = document.getElementById('btnSizeK80');
        var pageStyle = document.getElementById('printPageSizeStyle');

        if (!paper) {
            return;
        }

        if (size === 'k80') {
            paper.classList.remove('size-a4');
            paper.classList.add('size-k80');

            btnK80.classList.remove('btn-outline-primary');
            btnK80.classList.add('btn-primary');
            btnA4.classList.remove('btn-primary');
            btnA4.classList.add('btn-outline-primary');

            if (pageStyle) {
                pageStyle.textContent = '@page { size: 80mm auto; margin: 4mm; }';
            }
        } else {
            paper.classList.remove('size-k80');
            paper.classList.add('size-a4');

            btnA4.classList.remove('btn-outline-primary');
            btnA4.classList.add('btn-primary');
            btnK80.classList.remove('btn-primary');
            btnK80.classList.add('btn-outline-primary');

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
