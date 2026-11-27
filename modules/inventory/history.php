<?php
require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/permission_check.php';
yeu_cau_quyen('inventory.view');
function kho_history_e($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
$kind = $_GET['kind'] ?? '';
if (!is_string($kind) || !in_array($kind, ['', 'IMPORT','EXPORT','ADJUSTMENT','RETURN'], true)) $kind = '';
$where = $kind === '' ? '' : ' WHERE h.loai_bien_dong = :kind';
$params = $kind === '' ? [] : [':kind' => $kind];
$count = $pdo->prepare('SELECT COUNT(*) FROM lich_su_kho h' . $where);
$count->execute($params);
$pages = max(1, (int)ceil((int)$count->fetchColumn() / 20));
$page = min($pages, max(1, (int)($_GET['page'] ?? 1)));
$sql = "SELECT h.*, sp.ma_sku, sp.ten_san_pham, nd.ho_ten
        FROM lich_su_kho h
        JOIN san_pham sp ON sp.ma_san_pham = h.ma_san_pham
        JOIN nguoi_dung nd ON nd.ma_nguoi_dung = h.ma_nguoi_dung"
        . $where . " ORDER BY h.ngay_tao DESC, h.ma_lich_su_kho DESC LIMIT :lim OFFSET :off";
$stmt = $pdo->prepare($sql);
foreach ($params as $k => $v) $stmt->bindValue($k, $v, PDO::PARAM_STR);
$stmt->bindValue(':lim', 20, PDO::PARAM_INT);
$stmt->bindValue(':off', ($page - 1) * 20, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
$labels = ['IMPORT'=>'Nhập kho','EXPORT'=>'Xuất kho','ADJUSTMENT'=>'Điều chỉnh','RETURN'=>'Đổi trả'];
?>
<div class="container-fluid py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <h3 class="fw-bold mb-0">Lịch sử biến động kho</h3>
        <a class="btn btn-outline-secondary" href="<?= kho_history_e(BASE_URL . '/inventory.php') ?>">Quay lại quản lý kho</a>
    </div>
    <form class="d-flex gap-2 mb-3" method="get" action="<?= kho_history_e(BASE_URL . '/inventory_history.php') ?>">
        <select class="form-select w-auto" name="kind">
            <option value="">Tất cả biến động</option>
            <?php foreach ($labels as $k => $label): ?>
                <option value="<?= kho_history_e($k) ?>" <?= $kind === $k ? 'selected' : '' ?>><?= kho_history_e($label) ?></option>
            <?php endforeach; ?>
        </select>
        <button class="btn btn-primary" type="submit">Lọc</button>
    </form>
    <div class="card border-0 shadow-sm"><div class="card-body table-responsive">
        <table class="table table-hover align-middle">
            <thead><tr><th>Thời gian</th><th>Sản phẩm</th><th>Loại</th><th>Biến động</th><th>Chứng từ</th><th>Người thực hiện</th><th>Ghi chú</th></tr></thead>
            <tbody>
            <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-muted">Chưa có dữ liệu</td></tr><?php endif; ?>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><?= kho_history_e($r['ngay_tao']) ?></td>
                    <td><?= kho_history_e($r['ma_sku']) ?><br><?= kho_history_e($r['ten_san_pham']) ?></td>
                    <td><?= kho_history_e($labels[$r['loai_bien_dong']] ?? $r['loai_bien_dong']) ?></td>
                    <td class="fw-bold <?= $r['huong_bien_dong'] === 'TANG' ? 'text-success' : 'text-danger' ?>"><?= $r['huong_bien_dong'] === 'TANG' ? '+' : '-' ?><?= number_format((int)$r['so_luong']) ?></td>
                    <td><?= kho_history_e($r['loai_chung_tu']) ?> #<?= kho_history_e($r['ma_chung_tu'] ?? '') ?></td>
                    <td><?= kho_history_e($r['ho_ten']) ?></td>
                    <td><?= kho_history_e($r['ghi_chu'] ?? '') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <div class="d-flex align-items-center gap-3">
            <?php if ($page > 1): ?><a class="btn btn-outline-secondary" href="?<?= kho_history_e(http_build_query(['kind'=>$kind,'page'=>$page-1])) ?>">Trước</a><?php endif; ?>
            <span>Trang <?= $page ?> / <?= $pages ?></span>
            <?php if ($page < $pages): ?><a class="btn btn-outline-secondary" href="?<?= kho_history_e(http_build_query(['kind'=>$kind,'page'=>$page+1])) ?>">Sau</a><?php endif; ?>
        </div>
    </div></div>
</div>
