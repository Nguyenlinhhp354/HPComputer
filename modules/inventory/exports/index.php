<?php
// Chỉ hiển thị qua inventory_exports.php, không truy cập trực tiếp.
if (!function_exists('export_e') || !isset($canExport)) { http_response_code(403); exit; }
$url=export_e(BASE_URL.'/inventory_exports.php');
$statuses=['DRAFT'=>'Bản nháp','CONFIRMED'=>'Đã xác nhận','CANCELLED'=>'Đã hủy'];
$types=['NOI_BO'=>'Nội bộ','BAN_HANG'=>'Bán hàng','KHAC'=>'Khác'];
?>
<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <h2 class="mb-0"><i class="bi bi-box-arrow-up text-primary"></i> <?= $id ? 'Chi tiết phiếu xuất' : ($create?'Lập phiếu xuất kho':'Danh sách phiếu xuất kho') ?></h2>
        <div class="d-flex gap-2 flex-wrap">
            <?php if (!$create && !$id && $canExport): ?><a class="btn btn-primary" href="<?= $url ?>?create=1">+ Lập phiếu xuất</a><?php endif; ?>
            <?php if ($create || $id): ?><a class="btn btn-outline-primary" href="<?= $url ?>">Danh sách phiếu</a><?php endif; ?>
            <a class="btn btn-outline-secondary" href="<?= export_e(BASE_URL.'/inventory.php') ?>">Quản lý kho</a>
        </div>
    </div>
    <?php if ($flash): ?><div class="alert alert-<?= export_e($flash[0]) ?>"><?= export_e($flash[1]) ?></div><?php endif; ?>
    <div class="alert alert-info">Phiếu nháp không trừ tồn. Đơn bán hàng đã duyệt giữ hàng trước; xác nhận xuất bán sẽ giảm cả tồn và số lượng giữ.</div>
    <?php if ($id): ?>
        <?php if (!$detail): ?><div class="alert alert-warning">Không tìm thấy phiếu xuất.</div><?php else: ?>
        <div class="card mb-3"><div class="card-body">
            <h4><?= export_e($detail['ma_so_phieu']) ?></h4>
            <p>Trạng thái: <strong><?= export_e($statuses[$detail['trang_thai']] ?? $detail['trang_thai']) ?></strong></p>
            <p>Loại xuất: <?= export_e($types[$detail['loai_xuat']] ?? $detail['loai_xuat']) ?> | Đơn hàng: <?= export_e($detail['ma_so_don_hang'] ?? 'Không') ?></p>
            <p>Người lập: <?= export_e($detail['ho_ten']) ?> | Ngày xuất dự kiến: <?= export_e($detail['ngay_xuat']) ?></p>
            <p class="mb-0">Ghi chú: <?= nl2br(export_e($detail['ghi_chu'] ?? '')) ?></p>
        </div></div>
        <div class="card mb-3"><div class="card-body table-responsive"><table class="table align-middle">
            <thead><tr><th>SKU</th><th>Sản phẩm</th><th>Số lượng</th><th>Quản lý serial</th></tr></thead><tbody>
            <?php foreach($items as $r): ?><tr><td><?= export_e($r['ma_sku']) ?></td><td><?= export_e($r['ten_san_pham']) ?></td><td><?= (int)$r['so_luong'] ?></td><td><?= $r['quan_ly_serial'] ? 'Có' : 'Không' ?></td></tr><?php endforeach; ?>
            </tbody></table></div></div>
        <?php if ($detail['trang_thai']==='CONFIRMED'): ?>
            <div class="alert alert-success">Phiếu đã xác nhận. Không thể xuất lại. Ngày xác nhận: <?= export_e($detail['ngay_xac_nhan']) ?></div>
            <?php if ($exportedSerials): ?><div class="card card-body mb-3"><h5>Serial đã xuất</h5><?php foreach($items as $r): $lid=(int)$r['ma_chi_tiet_phieu_xuat']; if(!empty($exportedSerials[$lid])): ?><p><?= export_e($r['ten_san_pham']) ?>: <?= export_e(implode(', ',$exportedSerials[$lid])) ?></p><?php endif; endforeach; ?></div><?php endif; ?>
        <?php endif; ?>
        <?php if ($detail['trang_thai']==='DRAFT' && $canExport): ?>
            <form method="post" action="<?= $url ?>" class="card card-body mb-3">
                <h5>Xác nhận xuất kho</h5>
                <p>Chọn đúng số serial cho từng sản phẩm. Phiếu đã xác nhận không thể hủy hoặc xác nhận lại.</p>
                <input type="hidden" name="csrf_token" value="<?= export_e($csrf) ?>"><input type="hidden" name="action" value="confirm"><input type="hidden" name="id" value="<?= $id ?>">
                <?php $ready=true; foreach($items as $r): $lid=(int)$r['ma_chi_tiet_phieu_xuat']; $qty=(int)$r['so_luong']; ?>
                    <div class="border rounded p-3 mb-3"><strong><?= export_e($r['ten_san_pham']) ?> – <?= $qty ?> chiếc</strong>
                    <?php if ((int)$r['quan_ly_serial']===1): $options=$serialOptions[$lid] ?? []; if(count($options)<$qty) $ready=false; ?>
                        <p class="mb-2">Chọn đúng <?= $qty ?> serial <?= $detail['loai_xuat']==='BAN_HANG'?'đã giữ cho đơn':'đang trong kho' ?>.</p>
                        <?php if(count($options)<$qty): ?><p class="text-danger">Không đủ serial khả dụng.</p><?php endif; ?>
                        <?php foreach($options as $option): $sid=(int)$option['ma_serial']; ?><div class="form-check"><input class="form-check-input" type="checkbox" id="serial-<?= $lid ?>-<?= $sid ?>" name="serials[<?= $lid ?>][]" value="<?= $sid ?>"><label class="form-check-label" for="serial-<?= $lid ?>-<?= $sid ?>"><?= export_e($option['so_serial']) ?></label></div><?php endforeach; ?>
                    <?php else: ?><p class="mb-0">Không quản lý serial.</p><?php endif; ?></div>
                <?php endforeach; ?>
                <div><button type="submit" class="btn btn-success" <?= $ready && $items ? '' : 'disabled' ?>>Xác nhận xuất kho</button></div>
            </form>
        <?php endif; ?>
        <?php if ($detail['trang_thai']==='DRAFT' && $canExport): ?>
            <form method="post" action="<?= $url ?>" class="card card-body">
                <input type="hidden" name="csrf_token" value="<?= export_e($csrf) ?>"><input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?= $id ?>">
                <label class="form-label" for="cancel-reason">Lý do hủy phiếu nháp</label><textarea id="cancel-reason" class="form-control mb-2" name="reason" required maxlength="1000"></textarea>
                <div><button class="btn btn-outline-danger" type="submit">Hủy phiếu nháp</button></div>
            </form>
        <?php endif; ?>
        <?php endif; ?>
    <?php elseif ($create): ?>
        <div class="card mb-3"><div class="card-body">
            <h5>Xuất theo đơn hàng đã duyệt</h5>
            <p class="text-muted">Hệ thống lấy toàn bộ sản phẩm và số lượng từ đơn hàng; không cho sửa số lượng trong phiếu này.</p>
            <?php if (!$orders): ?><p>Chưa có đơn hàng đủ điều kiện lập phiếu xuất.</p><?php else: ?>
            <form method="post" action="<?= $url ?>">
                <input type="hidden" name="csrf_token" value="<?= export_e($csrf) ?>"><input type="hidden" name="action" value="create"><input type="hidden" name="loai_xuat" value="BAN_HANG">
                <label class="form-label" for="order-id">Đơn hàng</label><select id="order-id" name="ma_don_hang" class="form-select mb-3" required><option value="">-- Chọn đơn hàng --</option>
                <?php foreach($orders as $o): ?><option value="<?= (int)$o['ma_don_hang'] ?>"><?= export_e($o['ma_so_don_hang']) ?> – <?= $o['trang_thai_don_hang']==='CONFIRMED' ? 'Đã xác nhận' : 'Đang chuẩn bị' ?></option><?php endforeach; ?></select>
                <label class="form-label" for="order-note">Ghi chú</label><textarea class="form-control mb-3" id="order-note" name="ghi_chu" maxlength="2000"></textarea>
                <button class="btn btn-primary">Lưu phiếu nháp theo đơn hàng</button>
            </form><?php endif; ?>
        </div></div>
        <form method="post" action="<?= $url ?>" class="card"><div class="card-body">
            <h5>Xuất nội bộ hoặc lý do khác</h5>
            <input type="hidden" name="csrf_token" value="<?= export_e($csrf) ?>"><input type="hidden" name="action" value="create">
            <label for="export-type" class="form-label">Loại xuất</label><select id="export-type" class="form-select mb-3" name="loai_xuat"><option value="NOI_BO">Nội bộ</option><option value="KHAC">Khác</option></select>
            <label for="export-note" class="form-label">Lý do xuất kho</label><textarea id="export-note" class="form-control mb-3" name="ghi_chu" required maxlength="2000"></textarea>
            <p>Nhập số lượng cho sản phẩm cần xuất; để trống sản phẩm không xuất.</p>
            <div class="table-responsive"><table class="table align-middle"><thead><tr><th>SKU</th><th>Sản phẩm</th><th>Khả dụng</th><th>Số lượng xuất</th></tr></thead><tbody>
            <?php foreach($products as $p): $pid=(int)$p['ma_san_pham']; $avail=(int)$p['available']; ?>
                <tr><td><?= export_e($p['ma_sku']) ?></td><td><?= export_e($p['ten_san_pham']) ?> <?= $p['quan_ly_serial']?'(Có serial)':'' ?></td><td><?= $avail ?></td><td><input aria-label="Số lượng <?= export_e($p['ma_sku']) ?>" class="form-control" style="min-width:90px" type="number" min="0" max="<?= $avail ?>" step="1" name="qty[<?= $pid ?>]" <?= $avail===0?'disabled':'' ?>></td></tr>
            <?php endforeach; ?></tbody></table></div>
            <button type="submit" class="btn btn-primary">Lưu phiếu nháp nội bộ</button>
        </div></form>
    <?php else: ?>
        <div class="card"><div class="card-body table-responsive"><table class="table align-middle"><thead><tr><th>Mã phiếu</th><th>Loại xuất</th><th>Đơn hàng</th><th>Người lập</th><th>Ngày xuất</th><th>Trạng thái</th><th>Thao tác</th></tr></thead><tbody>
        <?php if (!$rows): ?><tr><td colspan="7" class="text-center">Chưa có phiếu xuất kho.</td></tr><?php endif; ?>
        <?php foreach($rows as $r): ?><tr><td><?= export_e($r['ma_so_phieu']) ?></td><td><?= export_e($types[$r['loai_xuat']] ?? $r['loai_xuat']) ?></td><td><?= export_e($r['ma_so_don_hang'] ?? '—') ?></td><td><?= export_e($r['ho_ten']) ?></td><td><?= export_e($r['ngay_xuat']) ?></td><td><?= export_e($statuses[$r['trang_thai']] ?? $r['trang_thai']) ?></td><td><a class="btn btn-sm btn-outline-primary" href="<?= $url ?>?id=<?= (int)$r['ma_phieu_xuat'] ?>">Chi tiết</a></td></tr><?php endforeach; ?>
        </tbody></table>
        <div class="d-flex align-items-center gap-2"><?php if ($page>1): ?><a class="btn btn-sm btn-outline-secondary" href="<?= $url ?>?page=<?= $page-1 ?>">Trước</a><?php endif; ?><span>Trang <?= $page ?>/<?= $pages ?></span><?php if ($page<$pages): ?><a class="btn btn-sm btn-outline-secondary" href="<?= $url ?>?page=<?= $page+1 ?>">Sau</a><?php endif; ?></div>
        </div></div>
    <?php endif; ?>
</div>
