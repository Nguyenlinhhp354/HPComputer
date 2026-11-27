<?php
// Bao cao kho: chi doc du lieu, kiem tra quyen truoc khi tra HTML/CSV.
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/permission_check.php';
yeu_cau_quyen('inventory.view');
yeu_cau_quyen('inventory.report.view');

function ir9_e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function ir9_get(string $key, string $default = ''): string {
    $v = $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}
function ir9_date(string $value): bool {
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $d !== false && $d->format('Y-m-d') === $value;
}
function ir9_csv_text(string $v): string {
    // Ngan Excel dien giai du lieu van ban thanh cong thuc.
    return preg_match('/^[\s\x00-\x1F]*[=+\-@]|^[\t\r\n]/u', $v) ? "'" . $v : $v;
}
$today = date('Y-m-d');
$from = ir9_get('from', date('Y-m-01'));
$to = ir9_get('to', $today);
$keyword = ir9_get('keyword');
$category = ir9_get('category');
$status = ir9_get('stock', 'ALL');
$csv = ir9_get('format') === 'csv';
if ($csv) yeu_cau_quyen('inventory.report.export');
$canCsv = co_quyen('inventory.report.export');
$errors = [];
if (!ir9_date($from) || !ir9_date($to) || $from > $to || $to > $today || $from < '1000-01-01') {
    $errors[] = 'Khoảng ngày không hợp lệ. Chọn từ ngày đến ngày, không vượt quá hôm nay.';
}
if (strlen($keyword) > 255) $errors[] = 'Từ khóa quá dài.';
if ($category !== '' && (!ctype_digit($category) || (int)$category < 1 || (int)$category > 2147483647)) $errors[] = 'Danh mục không hợp lệ.';
if (!in_array($status, ['ALL','LOW','OUT','AVAILABLE','ANOMALY'], true)) $errors[] = 'Bộ lọc tồn kho không hợp lệ.';
$threshold = 3;
$rows = [];
$categories = [];
$totals = array_fill_keys(['opening','increase','decrease','closing','current','held','available','liquidated','adjust_net','return_net'], 0);
$low = $out = $anomalies = 0;
try {
    $categories = $pdo->query('SELECT ma_danh_muc, ten_danh_muc FROM danh_muc ORDER BY ten_danh_muc')->fetchAll(PDO::FETCH_ASSOC);
    if ($category !== '' && !in_array((int)$category, array_map('intval', array_column($categories,'ma_danh_muc')), true)) $errors[] = 'Không tìm thấy danh mục.';
    if (!$errors) {
        $end = (new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d');
        // Mot SELECT nhat quan: ton hien tai va lich su cung snapshot InnoDB.
        // Dau ky = ton hien tai - bien dong tu dau ky den hien tai.
        // Cuoi ky = ton hien tai - bien dong sau ky bao cao.
        $sql = "SELECT p.ma_san_pham, p.ma_sku, p.ten_san_pham, p.trang_thai,
            d.ten_danh_muc,
            CAST(COALESCE(t.so_luong,0) AS SIGNED) AS current_stock,
            CAST(COALESCE(t.so_luong_giu,0) AS SIGNED) AS held,
            COALESCE(h.inc_qty,0) AS inc_qty, COALESCE(h.dec_qty,0) AS dec_qty,
            COALESCE(h.after_net,0) AS after_net,
            COALESCE(h.liquidated,0) AS liquidated, COALESCE(h.adjust_net,0) AS adjust_net,
            COALESCE(h.return_net,0) AS return_net,
            COALESCE(g.held_qty,0) AS order_held
          FROM san_pham p
          LEFT JOIN danh_muc d ON d.ma_danh_muc=p.ma_danh_muc
          LEFT JOIN ton_kho t ON t.ma_san_pham=p.ma_san_pham
          LEFT JOIN (
            SELECT x.ma_san_pham,
              SUM(CASE WHEN x.ngay_tao < z.end_date AND x.huong_bien_dong='TANG' THEN CAST(x.so_luong AS SIGNED) ELSE 0 END) AS inc_qty,
              SUM(CASE WHEN x.ngay_tao < z.end_date AND x.huong_bien_dong='GIAM' THEN CAST(x.so_luong AS SIGNED) ELSE 0 END) AS dec_qty,
              SUM(CASE WHEN x.ngay_tao >= z.end_date THEN CASE WHEN x.huong_bien_dong='TANG' THEN CAST(x.so_luong AS SIGNED) ELSE -CAST(x.so_luong AS SIGNED) END ELSE 0 END) AS after_net,
              SUM(CASE WHEN x.ngay_tao < z.end_date AND x.loai_chung_tu='PHIEU_THANH_LY' AND x.huong_bien_dong='GIAM' THEN CAST(x.so_luong AS SIGNED) ELSE 0 END) AS liquidated,
              SUM(CASE WHEN x.ngay_tao < z.end_date AND x.loai_bien_dong='ADJUSTMENT' THEN CASE WHEN x.huong_bien_dong='TANG' THEN CAST(x.so_luong AS SIGNED) ELSE -CAST(x.so_luong AS SIGNED) END ELSE 0 END) AS adjust_net,
              SUM(CASE WHEN x.ngay_tao < z.end_date AND x.loai_chung_tu='TRA_HANG' THEN CASE WHEN x.huong_bien_dong='TANG' THEN CAST(x.so_luong AS SIGNED) ELSE -CAST(x.so_luong AS SIGNED) END ELSE 0 END) AS return_net
            FROM lich_su_kho x CROSS JOIN (SELECT CAST(? AS DATETIME) AS start_date, CAST(? AS DATETIME) AS end_date) z
            WHERE x.ngay_tao >= z.start_date GROUP BY x.ma_san_pham
          ) h ON h.ma_san_pham=p.ma_san_pham
          LEFT JOIN (SELECT ma_san_pham,SUM(so_luong) AS held_qty FROM giu_hang_don_hang WHERE trang_thai='HELD' GROUP BY ma_san_pham) g ON g.ma_san_pham=p.ma_san_pham
          WHERE 1=1";
        $params = [$from.' 00:00:00', $end.' 00:00:00'];
        if ($keyword !== '') { $sql .= ' AND (p.ma_sku LIKE ? OR p.ten_san_pham LIKE ?)'; $params[] = '%'.$keyword.'%'; $params[] = '%'.$keyword.'%'; }
        if ($category !== '') { $sql .= ' AND p.ma_danh_muc=?'; $params[] = (int)$category; }
        $sql .= ' ORDER BY p.ten_san_pham,p.ma_san_pham';
        $stmt = $pdo->prepare($sql); $stmt->execute($params);
        while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $r['current'] = (int)$r['current_stock']; $r['held'] = (int)$r['held'];
            $r['increase'] = (int)$r['inc_qty']; $r['decrease'] = (int)$r['dec_qty'];
            $r['closing'] = $r['current'] - (int)$r['after_net'];
            $r['opening'] = $r['closing'] - $r['increase'] + $r['decrease'];
            $r['available'] = $r['current'] - $r['held'];
            $r['anomaly'] = $r['opening'] < 0 || $r['closing'] < 0 || $r['available'] < 0 || $r['held'] !== (int)$r['order_held'];
            $r['label'] = $r['anomaly'] ? 'Cần đối soát' : ($r['available'] <= 0 ? 'Hết khả dụng' : ($r['available'] <= $threshold ? 'Sắp hết' : 'Còn hàng'));
            if ($status === 'LOW' && !($r['available'] > 0 && $r['available'] <= $threshold)) continue;
            if ($status === 'OUT' && $r['available'] > 0) continue;
            if ($status === 'AVAILABLE' && $r['available'] <= 0) continue;
            if ($status === 'ANOMALY' && !$r['anomaly']) continue;
            if ($r['available'] > 0 && $r['available'] <= $threshold) $low++;
            if ($r['available'] <= 0) $out++;
            if ($r['anomaly']) $anomalies++;
            foreach ($totals as $k => $v) $totals[$k] += (int)$r[$k];
            $rows[] = $r;
        }
    }
} catch (Throwable $e) {
    error_log('[Inventory report] '.$e->getMessage());
    $errors[] = 'Không thể lấy báo cáo. Kiểm tra cấu trúc CSDL và nhật ký lỗi PHP.';
    $rows = [];
}
$headers = ['SKU','Sản phẩm','Danh mục','Trạng thái SP','Tồn đầu kỳ (suy tính)','Tăng trong kỳ','Giảm trong kỳ','Tồn cuối kỳ (suy tính)','Thanh lý (nằm trong giảm)','Điều chỉnh ròng (đã tính)','Đổi trả ròng (đã tính)','Tồn hiện tại','Giữ hiện tại','Khả dụng hiện tại','Tình trạng hiện tại'];
function ir9_values(array $r): array {
    return [$r['ma_sku'],$r['ten_san_pham'],$r['ten_danh_muc'] ?? '',$r['trang_thai'],$r['opening'],$r['increase'],$r['decrease'],$r['closing'],(int)$r['liquidated'],(int)$r['adjust_net'],(int)$r['return_net'],$r['current'],$r['held'],$r['available'],$r['label']];
}
if ($csv) {
    if ($errors) { http_response_code(400); header('Content-Type: text/plain; charset=UTF-8'); exit(implode("\n",$errors)); }
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="bao-cao-kho_'.$from.'_'.$to.'.csv"');
    header('Cache-Control: no-store');
    $outFile = fopen('php://output','w');
    fwrite($outFile,"\xEF\xBB\xBF");
    fputcsv($outFile,['Báo cáo từ '.$from.' đến '.$to],',','"','');
    fputcsv($outFile,['Tồn đầu/cuối kỳ suy tính từ lịch sử; cần đối soát nếu dữ liệu cũ thiếu biến động.'],',','"','');
    fputcsv($outFile,$headers,',','"','');
    foreach ($rows as $r) {
        $values = ir9_values($r);
        foreach ($values as $i=>$v) if (is_string($v)) $values[$i] = ir9_csv_text($v);
        fputcsv($outFile,$values,',','"','');
    }
    fclose($outFile); exit;
}
$pageTitle = 'Báo cáo kho';
require __DIR__.'/includes/header.php';
require __DIR__.'/includes/navbar.php';
?>
<div class="admin-layout">
<?php require __DIR__.'/includes/sidebar.php'; ?>
<main class="main-content"><?php require __DIR__.'/modules/inventory/reports/index.php'; ?></main>
</div>
<?php require __DIR__.'/includes/footer.php'; ?>
