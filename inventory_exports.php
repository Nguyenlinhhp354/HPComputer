<?php
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/permission_check.php';
require_once __DIR__ . '/includes/inventory_order.php';
yeu_cau_quyen('inventory.view');

function export_e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
function export_positive($value): int {
    if (!is_string($value) && !is_int($value)) return 0;
    $n = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1, 'max_range'=>2147483647]]);
    return $n === false ? 0 : $n;
}
function export_redirect(string $type, string $message, string $query = ''): void {
    $_SESSION['inventory_export_flash'] = [$type, $message];
    header('Location: ' . BASE_URL . '/inventory_exports.php' . $query);
    exit;
}
if (empty($_SESSION['inventory_export_csrf'])) {
    $_SESSION['inventory_export_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['inventory_export_csrf'];
$canExport = co_quyen('inventory.export');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    yeu_cau_quyen('inventory.export');
    $action = $_POST['action'] ?? '';
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals($csrf, $token)) {
        export_redirect('danger', 'Phiên làm việc không hợp lệ.');
    }
    $id = export_positive($_POST['id'] ?? null);
    try {
        $pdo->beginTransaction();
        if ($action === 'cancel') {
            $reason = $_POST['reason'] ?? '';
            if (!$id || !is_string($reason) || trim($reason) === '' || mb_strlen($reason) > 1000) {
                throw new DomainException('Nhập lý do hủy hợp lệ (tối đa 1000 ký tự).');
            }
            // Không hủy phiếu đã xác nhận; không thay đổi tồn kho.
            $s = $pdo->prepare("UPDATE phieu_xuat SET trang_thai='CANCELLED', ghi_chu=CONCAT(COALESCE(ghi_chu,''), :note) WHERE ma_phieu_xuat=:id AND trang_thai='DRAFT'");
            $s->execute([':id'=>$id, ':note'=>"\n[Hủy bởi tài khoản #" . (int)$_SESSION['ma_nguoi_dung'] . ' - ' . date('d/m/Y H:i:s') . '] ' . trim($reason)]);
            if ($s->rowCount() !== 1) throw new DomainException('Chỉ có thể hủy phiếu bản nháp.');
            $pdo->commit();
            unset($_SESSION['inventory_export_csrf']);
            export_redirect('success', 'Đã hủy phiếu xuất. Tồn kho không thay đổi.', '?id='.$id);
        }
        if ($action === 'confirm') {
            if (!$id) throw new DomainException('Mã phiếu xuất không hợp lệ.');
            $userId = export_positive($_SESSION['ma_nguoi_dung'] ?? null);
            if (!$userId) throw new DomainException('Không xác định được người thực hiện.');
            // Khóa đơn trước phiếu (cùng thứ tự với hủy đơn).
            $probe=$pdo->prepare('SELECT ma_don_hang FROM phieu_xuat WHERE ma_phieu_xuat=?');
            $probe->execute([$id]); $link=$probe->fetch(PDO::FETCH_ASSOC);
            if (!$link) throw new DomainException('Không tìm thấy phiếu xuất.');
            $oid=$link['ma_don_hang']===null ? null : (int)$link['ma_don_hang'];
            $holds=[];
            if ($oid!==null) {
                $orderLock=$pdo->prepare('SELECT trang_thai_don_hang FROM don_hang WHERE ma_don_hang=? FOR UPDATE');
                $orderLock->execute([$oid]);
                if (!in_array($orderLock->fetchColumn(),['CONFIRMED','PROCESSING'],true)) throw new DomainException('Đơn hàng không còn đủ điều kiện xuất.');
                $pending=$pdo->prepare("SELECT ma_yeu_cau_huy FROM yeu_cau_huy_don_hang WHERE ma_don_hang=? AND trang_thai='PENDING' FOR UPDATE");
                $pending->execute([$oid]); if($pending->fetchColumn()!==false) throw new DomainException('Đơn đang có yêu cầu hủy chờ xử lý.');
            }
            $stmt = $pdo->prepare('SELECT * FROM phieu_xuat WHERE ma_phieu_xuat=? FOR UPDATE');
            $stmt->execute([$id]);
            $receipt = $stmt->fetch();
            if (!$receipt || $receipt['trang_thai'] !== 'DRAFT') throw new DomainException('Chỉ xác nhận phiếu bản nháp.');
            $sale=$receipt['loai_xuat']==='BAN_HANG';
            if ($sale) {
                if(!$oid || (int)$receipt['ma_don_hang']!==$oid) throw new DomainException('Liên kết đơn hàng không hợp lệ.');
                $holds=inv_order_require_held($pdo,$oid);
            } elseif (!in_array($receipt['loai_xuat'], ['NOI_BO','KHAC'], true) || $receipt['ma_don_hang'] !== null) {
                throw new DomainException('Loại phiếu không hợp lệ.');
            }
            // Khoa chung tu, chi tiet, san pham va ton kho trong cung giao dich.
            $stmt = $pdo->prepare('SELECT * FROM chi_tiet_phieu_xuat WHERE ma_phieu_xuat=? ORDER BY ma_san_pham, ma_chi_tiet_phieu_xuat FOR UPDATE');
            $stmt->execute([$id]);
            $lines = $stmt->fetchAll();
            if (!$lines || count($lines)>100) throw new DomainException('Chi tiết phiếu không hợp lệ.');
            if($sale && count($lines)!==count($holds)) throw new DomainException('Phiếu xuất không khớp đơn hàng.');
            $rawSerials = $_POST['serials'] ?? [];
            if (!is_array($rawSerials)) throw new DomainException('Dữ liệu serial không hợp lệ.');
            $productLock = $pdo->prepare('SELECT ten_san_pham, quan_ly_serial, trang_thai FROM san_pham WHERE ma_san_pham=? FOR UPDATE');
            $stockLock = $pdo->prepare('SELECT so_luong, so_luong_giu FROM ton_kho WHERE ma_san_pham=? FOR UPDATE');
            $serialLock = $pdo->prepare('SELECT ma_san_pham, trang_thai, ma_don_hang, so_serial FROM serial_san_pham WHERE ma_serial=? FOR UPDATE');
            $stockUpdate = $pdo->prepare('UPDATE ton_kho SET so_luong=so_luong-?, ngay_cap_nhat=CURRENT_TIMESTAMP WHERE ma_san_pham=? AND CAST(so_luong AS SIGNED)-CAST(so_luong_giu AS SIGNED)>=?');
            $serialUpdate = $pdo->prepare("UPDATE serial_san_pham SET trang_thai='EXPORTED' WHERE ma_serial=? AND ma_san_pham=? AND trang_thai='IN_STOCK' AND ma_don_hang IS NULL");
            $saleStockUpdate=$pdo->prepare('UPDATE ton_kho SET so_luong=so_luong-?,so_luong_giu=so_luong_giu-?,ngay_cap_nhat=CURRENT_TIMESTAMP WHERE ma_san_pham=? AND so_luong>=so_luong_giu AND so_luong_giu>=?');
            $saleSerialUpdate=$pdo->prepare("UPDATE serial_san_pham SET trang_thai='SOLD' WHERE ma_serial=? AND ma_san_pham=? AND trang_thai='RESERVED' AND ma_don_hang=?");
            $saleHeldSerials=$pdo->prepare("SELECT ma_serial FROM serial_san_pham WHERE ma_san_pham=? AND ma_don_hang=? AND trang_thai='RESERVED' ORDER BY ma_serial FOR UPDATE");
            $serialLink = $pdo->prepare('INSERT INTO serial_phieu_xuat (ma_chi_tiet_phieu_xuat,ma_serial) VALUES (?,?)');
            $serialHistory = $pdo->prepare("INSERT INTO lich_su_serial (ma_serial,ma_nguoi_dung,trang_thai_cu,trang_thai_moi,ly_do_thay_doi) VALUES (?,?,'IN_STOCK','EXPORTED',?)");
            $stockHistory = $pdo->prepare("INSERT INTO lich_su_kho (ma_san_pham,ma_nguoi_dung,loai_bien_dong,huong_bien_dong,so_luong,loai_chung_tu,ma_chung_tu,ghi_chu) VALUES (?,?,'EXPORT','GIAM',?,'PHIEU_XUAT',?,?)");
            $seenProducts=[]; $seenSerials=[]; $usedFields=[];
            foreach ($lines as $line) {
                $pid=export_positive($line['ma_san_pham']);
                $qty=export_positive($line['so_luong']);
                $lineId=export_positive($line['ma_chi_tiet_phieu_xuat']);
                if (!$pid || !$qty || !$lineId || isset($seenProducts[$pid])) throw new DomainException('Chi tiết phiếu không hợp lệ hoặc trùng sản phẩm.');
                $seenProducts[$pid]=true; $usedFields[$lineId]=true;
                $productLock->execute([$pid]); $product=$productLock->fetch();
                if (!$product || $product['trang_thai']!=='ACTIVE') throw new DomainException('Sản phẩm không còn hoạt động.');
                $stockLock->execute([$pid]); $stock=$stockLock->fetch();
                if (!$stock) throw new DomainException('Không có tồn kho: '.$product['ten_san_pham']);
                if($sale) {
                    if(!isset($holds[$pid]) || (int)$holds[$pid]['so_luong']!==$qty || (int)$holds[$pid]['quan_ly_serial']!==(int)$product['quan_ly_serial'] || (int)$stock['so_luong_giu']<$qty || (int)$stock['so_luong']<(int)$stock['so_luong_giu']) throw new DomainException('Tồn hoặc dữ liệu giữ hàng không khớp: '.$product['ten_san_pham']);
                } elseif ((int)$stock['so_luong']-(int)$stock['so_luong_giu']<$qty) throw new DomainException('Không đủ tồn khả dụng: '.$product['ten_san_pham']);
                $chosen=$rawSerials[$lineId] ?? [];
                if (!is_array($chosen)) throw new DomainException('Danh sách serial không hợp lệ.');
                $needSerial=(int)$product['quan_ly_serial']===1;
                if (count($chosen)!==($needSerial?$qty:0)) throw new DomainException('Số serial không đúng yêu cầu: '.$product['ten_san_pham']);
                $ids=[];
                foreach ($chosen as $value) {
                    $sid=export_positive($value);
                    if (!$sid || isset($seenSerials[$sid])) throw new DomainException('Serial không hợp lệ hoặc bị chọn trùng.');
                    $seenSerials[$sid]=true; $ids[]=$sid;
                }
                sort($ids,SORT_NUMERIC);
                if($sale && $needSerial) {
                    $saleHeldSerials->execute([$pid,$oid]); $heldIds=array_map('intval',$saleHeldSerials->fetchAll(PDO::FETCH_COLUMN));
                    if($heldIds!==$ids) throw new DomainException('Phải chọn đúng toàn bộ serial đã giữ cho đơn hàng.');
                }
                foreach ($ids as $sid) {
                    $serialLock->execute([$sid]); $serial=$serialLock->fetch();
                    if (!$serial || (int)$serial['ma_san_pham']!==$pid) throw new DomainException('Serial không thuộc sản phẩm.');
                    if($sale) {
                        if($serial['trang_thai']!=='RESERVED' || (int)$serial['ma_don_hang']!==$oid) throw new DomainException('Serial không được giữ cho đơn này.');
                        $saleSerialUpdate->execute([$sid,$pid,$oid]);
                        if($saleSerialUpdate->rowCount()!==1) throw new DomainException('Serial vừa thay đổi trạng thái.');
                        inv_order_serial_log($pdo,$sid,$userId,'RESERVED','SOLD','Xuất bán theo phiếu '.$receipt['ma_so_phieu']);
                    } else {
                        if($serial['trang_thai']!=='IN_STOCK' || $serial['ma_don_hang']!==null) throw new DomainException('Serial không còn khả dụng.');
                        $serialUpdate->execute([$sid,$pid]);
                        if($serialUpdate->rowCount()!==1) throw new DomainException('Serial vừa thay đổi trạng thái.');
                        $serialHistory->execute([$sid,$userId,'Xuất kho theo phiếu '.$receipt['ma_so_phieu']]);
                    }
                    $serialLink->execute([$lineId,$sid]);
                }
                if($sale) {
                    $saleStockUpdate->execute([$qty,$qty,$pid,$qty]);
                    if($saleStockUpdate->rowCount()!==1) throw new DomainException('Không thể trừ tồn và hàng giữ.');
                } else {
                    $stockUpdate->execute([$qty,$pid,$qty]);
                    if ($stockUpdate->rowCount()!==1) throw new DomainException('Không thể trừ tồn kho.');
                }
                $stockHistory->execute([$pid,$userId,$qty,$id,'Xuất kho theo phiếu '.$receipt['ma_so_phieu'].($needSerial?' - '.$qty.' serial.':' - Không quản lý serial.')]);
            }
            foreach ($rawSerials as $key=>$value) {
                if (!isset($usedFields[$key])) throw new DomainException('Serial không thuộc phiếu xuất.');
            }
            if($sale) {
                $h=$pdo->prepare("UPDATE giu_hang_don_hang SET trang_thai='EXPORTED' WHERE ma_don_hang=? AND trang_thai='HELD'");
                $h->execute([$oid]); if($h->rowCount()!==count($holds)) throw new DomainException('Dữ liệu giữ hàng đã thay đổi.');
            }
            $stmt=$pdo->prepare("UPDATE phieu_xuat SET trang_thai='CONFIRMED',ngay_xac_nhan=CURRENT_TIMESTAMP,ma_nguoi_xac_nhan=? WHERE ma_phieu_xuat=? AND trang_thai='DRAFT'");
            $stmt->execute([$userId,$id]);
            if ($stmt->rowCount()!==1) throw new DomainException('Phiếu đã thay đổi trạng thái.');
            $pdo->commit();
            unset($_SESSION['inventory_export_csrf']);
            export_redirect('success','Đã xác nhận xuất kho, cập nhật tồn và serial.','?id='.$id);
        }
        if ($action !== 'create') throw new DomainException('Thao tác không hợp lệ.');
        $type = $_POST['loai_xuat'] ?? '';
        $note = $_POST['ghi_chu'] ?? '';
        if (!in_array($type, ['NOI_BO','BAN_HANG','KHAC'], true) || !is_string($note) || mb_strlen($note)>2000) {
            throw new DomainException('Loại xuất hoặc ghi chú không hợp lệ.');
        }
        $note = trim($note);
        if ($type !== 'BAN_HANG' && $note === '') throw new DomainException('Vui lòng nhập lý do xuất kho.');
        $orderId = null;
        $items = [];
        if ($type === 'BAN_HANG') {
            $orderId = export_positive($_POST['ma_don_hang'] ?? null);
            if (!$orderId) throw new DomainException('Vui lòng chọn đơn hàng.');
            // Khóa đơn hàng để tuần tự hóa việc tạo phiếu cho cùng một đơn.
            $s = $pdo->prepare('SELECT trang_thai_don_hang FROM don_hang WHERE ma_don_hang=? FOR UPDATE');
            $s->execute([$orderId]);
            if (!in_array($s->fetchColumn(), ['CONFIRMED','PROCESSING'], true)) throw new DomainException('Đơn hàng phải đã xác nhận hoặc đang chuẩn bị.');
            $s = $pdo->prepare("SELECT ma_phieu_xuat FROM phieu_xuat WHERE ma_don_hang=? AND trang_thai IN ('DRAFT','CONFIRMED') LIMIT 1 FOR UPDATE");
            $s->execute([$orderId]);
            if ($s->fetchColumn() !== false) throw new DomainException('Đơn hàng đã có phiếu xuất đang hiệu lực.');
            $holds=inv_order_require_held($pdo,$orderId);
            foreach($holds as $pid=>$h) $items[$pid]=(int)$h['so_luong'];
        } else {
            $raw = $_POST['qty'] ?? [];
            if (!is_array($raw)) throw new DomainException('Danh sách sản phẩm không hợp lệ.');
            foreach ($raw as $key=>$value) {
                if ($value === '' || $value === '0') continue;
                $p=export_positive($key); $q=export_positive($value);
                if (!$p || !$q) throw new DomainException('Số lượng phải là số nguyên dương.');
                $items[$p]=$q;
            }
        }
        if (!$items || count($items)>100) throw new DomainException('Chọn từ 1 đến 100 loại sản phẩm.');
        ksort($items);
        $check=$pdo->prepare("SELECT sp.ten_san_pham, sp.trang_thai, COALESCE(tk.so_luong,0) AS ton, COALESCE(tk.so_luong_giu,0) AS giu FROM san_pham sp LEFT JOIN ton_kho tk ON tk.ma_san_pham=sp.ma_san_pham WHERE sp.ma_san_pham=?");
        foreach ($items as $p=>$q) {
            $check->execute([$p]); $r=$check->fetch();
            if (!$r || $r['trang_thai']!=='ACTIVE') throw new DomainException('Sản phẩm không tồn tại hoặc đã ngừng bán.');
            // Đơn bán hàng: chỉ kiểm tra tồn vật lý sơ bộ; giữ hàng theo đơn sẽ xử lý ở GĐ4.
            $available=$type==='BAN_HANG' ? (int)$r['ton'] : max(0,(int)$r['ton']-(int)$r['giu']);
            if ($q>$available) throw new DomainException('Không đủ hàng để lập phiếu: '.$r['ten_san_pham'].' (tối đa '.$available.').');
        }
        $code='PX'.date('YmdHis').strtoupper(bin2hex(random_bytes(4)));
        $s=$pdo->prepare("INSERT INTO phieu_xuat (ma_so_phieu,ma_nguoi_dung,ma_don_hang,loai_xuat,trang_thai,ghi_chu) VALUES (?,?,?,?,'DRAFT',?)");
        $s->execute([$code,(int)$_SESSION['ma_nguoi_dung'],$orderId,$type,$note]);
        $id=(int)$pdo->lastInsertId();
        $s=$pdo->prepare('INSERT INTO chi_tiet_phieu_xuat (ma_phieu_xuat,ma_san_pham,so_luong) VALUES (?,?,?)');
        foreach ($items as $p=>$q) $s->execute([$id,$p,$q]);
        // Giai đoạn 3: chỉ lưu chứng từ, không cập nhật ton_kho, serial, đơn hàng hay lịch sử.
        $pdo->commit();
        unset($_SESSION['inventory_export_csrf']);
        export_redirect('success','Đã lập phiếu xuất nháp. Tồn kho chưa thay đổi.','?id='.$id);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if (!($e instanceof DomainException)) error_log('[inventory_export] '.$e->getMessage());
        export_redirect('danger',$e instanceof DomainException ? $e->getMessage() : 'Không thể lưu phiếu. Vui lòng thử lại.', in_array($action,['cancel','confirm'],true) && $id ? '?id='.$id : '?create=1');
    }
}
$flash=$_SESSION['inventory_export_flash'] ?? null;
unset($_SESSION['inventory_export_flash']);
$id=export_positive($_GET['id'] ?? null);
$create=isset($_GET['create']) && !$id;
if ($create) yeu_cau_quyen('inventory.export');
$detail=null; $items=[]; $products=[]; $orders=[]; $rows=[]; $serialOptions=[]; $exportedSerials=[];
if ($id) {
    $s=$pdo->prepare('SELECT px.*, nd.ho_ten, dh.ma_so_don_hang FROM phieu_xuat px JOIN nguoi_dung nd ON nd.ma_nguoi_dung=px.ma_nguoi_dung LEFT JOIN don_hang dh ON dh.ma_don_hang=px.ma_don_hang WHERE px.ma_phieu_xuat=?');
    $s->execute([$id]); $detail=$s->fetch();
    if (!$detail) http_response_code(404);
    else {
        $s=$pdo->prepare('SELECT ct.*, sp.ma_sku, sp.ten_san_pham, sp.quan_ly_serial FROM chi_tiet_phieu_xuat ct JOIN san_pham sp ON sp.ma_san_pham=ct.ma_san_pham WHERE ct.ma_phieu_xuat=? ORDER BY ct.ma_chi_tiet_phieu_xuat');
        $s->execute([$id]); $items=$s->fetchAll();
        if ($detail['trang_thai']==='DRAFT' && $canExport) {
            $isSale=$detail['loai_xuat']==='BAN_HANG';
            $ss=$pdo->prepare($isSale ? "SELECT ma_serial,so_serial FROM serial_san_pham WHERE ma_san_pham=? AND trang_thai='RESERVED' AND ma_don_hang=? ORDER BY so_serial" : "SELECT ma_serial,so_serial FROM serial_san_pham WHERE ma_san_pham=? AND trang_thai='IN_STOCK' AND ma_don_hang IS NULL ORDER BY so_serial");
            foreach($items as $line) if ((int)$line['quan_ly_serial']===1) {
                $ss->execute($isSale ? [(int)$line['ma_san_pham'],(int)$detail['ma_don_hang']] : [(int)$line['ma_san_pham']]);
                $serialOptions[(int)$line['ma_chi_tiet_phieu_xuat']]=$ss->fetchAll();
            }
        }
        if ($detail['trang_thai']==='CONFIRMED') {
            $ss=$pdo->prepare('SELECT x.ma_chi_tiet_phieu_xuat,s.so_serial FROM serial_phieu_xuat x JOIN serial_san_pham s ON s.ma_serial=x.ma_serial JOIN chi_tiet_phieu_xuat ct ON ct.ma_chi_tiet_phieu_xuat=x.ma_chi_tiet_phieu_xuat WHERE ct.ma_phieu_xuat=? ORDER BY s.so_serial');
            $ss->execute([$id]);
            foreach($ss->fetchAll() as $r) $exportedSerials[(int)$r['ma_chi_tiet_phieu_xuat']][]=$r['so_serial'];
        }

    }
} elseif ($create) {
    $products=$pdo->query("SELECT sp.ma_san_pham,sp.ma_sku,sp.ten_san_pham,sp.quan_ly_serial,GREATEST(CAST(COALESCE(tk.so_luong,0) AS SIGNED)-CAST(COALESCE(tk.so_luong_giu,0) AS SIGNED),0) AS available FROM san_pham sp LEFT JOIN ton_kho tk ON tk.ma_san_pham=sp.ma_san_pham WHERE sp.trang_thai='ACTIVE' ORDER BY sp.ten_san_pham")->fetchAll();
    $orders=$pdo->query("SELECT dh.ma_don_hang, dh.ma_so_don_hang, dh.trang_thai_don_hang FROM don_hang dh WHERE dh.trang_thai_don_hang IN ('CONFIRMED','PROCESSING') AND EXISTS (SELECT 1 FROM giu_hang_don_hang gh WHERE gh.ma_don_hang=dh.ma_don_hang AND gh.trang_thai='HELD') AND NOT EXISTS (SELECT 1 FROM phieu_xuat px WHERE px.ma_don_hang=dh.ma_don_hang AND px.trang_thai IN ('DRAFT','CONFIRMED')) ORDER BY dh.ma_don_hang DESC")->fetchAll();
} else {
    $page=max(1,min(100000,export_positive($_GET['page'] ?? null)));
    $total=(int)$pdo->query('SELECT COUNT(*) FROM phieu_xuat')->fetchColumn();
    $pages=max(1,(int)ceil($total/20)); $page=min($page,$pages); $offset=($page-1)*20;
    $rows=$pdo->query('SELECT px.*, nd.ho_ten, dh.ma_so_don_hang FROM phieu_xuat px JOIN nguoi_dung nd ON nd.ma_nguoi_dung=px.ma_nguoi_dung LEFT JOIN don_hang dh ON dh.ma_don_hang=px.ma_don_hang ORDER BY px.ma_phieu_xuat DESC LIMIT 20 OFFSET '.$offset)->fetchAll();
}
$pageTitle='Phiếu xuất kho';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>
<div class="admin-layout">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>
    <main class="main-content"><?php require __DIR__ . '/modules/inventory/exports/index.php'; ?></main>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
