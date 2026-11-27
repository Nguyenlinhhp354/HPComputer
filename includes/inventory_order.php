<?php
// All write helpers require an existing transaction and a locked don_hang row.
function inv_order_items(PDO $pdo, int $orderId): array {
    $q=$pdo->prepare('SELECT ma_san_pham,so_luong AS qty FROM chi_tiet_don_hang WHERE ma_don_hang=? ORDER BY ma_san_pham,ma_chi_tiet_don_hang FOR UPDATE');
    $q->execute([$orderId]); $items=[];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $qty=(int)$r['qty']; if ($qty<1 || $qty>2147483647) throw new DomainException('Số lượng đơn hàng không hợp lệ.');
        $pid=(int)$r['ma_san_pham']; $items[$pid]=($items[$pid]??0)+$qty;
        if($items[$pid]>2147483647) throw new DomainException('Số lượng đơn hàng vượt giới hạn.');
    }
    if (!$items) throw new DomainException('Đơn hàng không có sản phẩm.');
    return $items;
}
function inv_order_holds(PDO $pdo, int $orderId): array {
    $q=$pdo->prepare('SELECT * FROM giu_hang_don_hang WHERE ma_don_hang=? ORDER BY ma_san_pham FOR UPDATE');
    $q->execute([$orderId]); $out=[];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) $out[(int)$r['ma_san_pham']]=$r;
    return $out;
}
function inv_order_require_held(PDO $pdo, int $orderId): array {
    $items=inv_order_items($pdo,$orderId); $holds=inv_order_holds($pdo,$orderId);
    if (count($items)!==count($holds)) throw new DomainException('Đơn chưa có dữ liệu giữ hàng đầy đủ. Cần kiểm tra đơn cũ.');
    foreach($items as $pid=>$qty) if (!isset($holds[$pid]) || $holds[$pid]['trang_thai']!=='HELD' || (int)$holds[$pid]['so_luong']!==$qty) throw new DomainException('Dữ liệu giữ hàng không khớp đơn hàng.');
    return $holds;
}
function inv_order_serial_log(PDO $pdo,int $sid,int $uid,string $old,string $new,string $note): void {
    $s=$pdo->prepare('INSERT INTO lich_su_serial (ma_serial,ma_nguoi_dung,trang_thai_cu,trang_thai_moi,ly_do_thay_doi) VALUES (?,?,?,?,?)');
    $s->execute([$sid,$uid,$old,$new,$note]);
}
function inv_order_reserve(PDO $pdo,int $oid,int $uid): void {
    if (!$uid || inv_order_holds($pdo,$oid)) throw new DomainException('Đơn đã có dữ liệu giữ hàng.');
    $items=inv_order_items($pdo,$oid);
    $p=$pdo->prepare('SELECT ten_san_pham,quan_ly_serial,trang_thai FROM san_pham WHERE ma_san_pham=? FOR UPDATE');
    $t=$pdo->prepare('SELECT so_luong,so_luong_giu FROM ton_kho WHERE ma_san_pham=? FOR UPDATE');
    $u=$pdo->prepare('UPDATE ton_kho SET so_luong_giu=so_luong_giu+? WHERE ma_san_pham=? AND CAST(so_luong AS SIGNED)-CAST(so_luong_giu AS SIGNED)>=?');
    $i=$pdo->prepare('INSERT INTO giu_hang_don_hang (ma_don_hang,ma_san_pham,so_luong,quan_ly_serial) VALUES (?,?,?,?)');
    $ss=$pdo->prepare("SELECT ma_serial FROM serial_san_pham WHERE ma_san_pham=? AND trang_thai='IN_STOCK' AND ma_don_hang IS NULL ORDER BY ma_serial FOR UPDATE");
    $su=$pdo->prepare("UPDATE serial_san_pham SET trang_thai='RESERVED',ma_don_hang=? WHERE ma_serial=? AND trang_thai='IN_STOCK' AND ma_don_hang IS NULL");
    foreach($items as $pid=>$qty) {
        $p->execute([$pid]); $product=$p->fetch(PDO::FETCH_ASSOC);
        if (!$product || $product['trang_thai']!=='ACTIVE') throw new DomainException('Sản phẩm không còn kinh doanh.');
        $t->execute([$pid]); $stock=$t->fetch(PDO::FETCH_ASSOC);
        if (!$stock || (int)$stock['so_luong']-(int)$stock['so_luong_giu']<$qty) throw new DomainException('Không đủ tồn khả dụng: '.$product['ten_san_pham']);
        $serial=(int)$product['quan_ly_serial']===1;
        if ($serial) {
            $ss->execute([$pid]); $ids=$ss->fetchAll(PDO::FETCH_COLUMN);
            if(count($ids)<$qty) throw new DomainException('Không đủ serial khả dụng: '.$product['ten_san_pham']);
            foreach(array_slice($ids,0,$qty) as $sid) {
                $su->execute([$oid,$sid]); if($su->rowCount()!==1) throw new DomainException('Serial vừa thay đổi.');
                inv_order_serial_log($pdo,(int)$sid,$uid,'IN_STOCK','RESERVED','Giữ hàng cho đơn #'.$oid);
            }
        }
        $u->execute([$qty,$pid,$qty]); if($u->rowCount()!==1) throw new DomainException('Không thể giữ hàng.');
        $i->execute([$oid,$pid,$qty,(int)$serial]);
    }
}
function inv_order_cancel(PDO $pdo,int $oid,int $uid,string $oldStatus): void {
    $q=$pdo->prepare("SELECT ma_phieu_xuat,trang_thai FROM phieu_xuat WHERE ma_don_hang=? AND trang_thai IN ('DRAFT','CONFIRMED') FOR UPDATE");
    $q->execute([$oid]);
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r) if($r['trang_thai']==='CONFIRMED') throw new DomainException('Đơn đã xuất kho. Cần xử lý hoàn hàng, không được hủy trực tiếp.');
    if($oldStatus!=='PENDING') {
        $holds=inv_order_require_held($pdo,$oid);
        $p=$pdo->prepare('SELECT ma_san_pham FROM san_pham WHERE ma_san_pham=? FOR UPDATE');
        $t=$pdo->prepare('SELECT so_luong,so_luong_giu FROM ton_kho WHERE ma_san_pham=? FOR UPDATE');
        $u=$pdo->prepare('UPDATE ton_kho SET so_luong_giu=so_luong_giu-? WHERE ma_san_pham=? AND so_luong_giu>=?');
        $ss=$pdo->prepare("SELECT ma_serial FROM serial_san_pham WHERE ma_san_pham=? AND ma_don_hang=? AND trang_thai='RESERVED' ORDER BY ma_serial FOR UPDATE");
        $su=$pdo->prepare("UPDATE serial_san_pham SET trang_thai='IN_STOCK',ma_don_hang=NULL WHERE ma_serial=? AND ma_don_hang=? AND trang_thai='RESERVED'");
        foreach($holds as $pid=>$h) {
            $qty=(int)$h['so_luong']; $p->execute([$pid]); if(!$p->fetchColumn()) throw new DomainException('Thiếu sản phẩm.');
            $t->execute([$pid]); $stock=$t->fetch(PDO::FETCH_ASSOC);
            if(!$stock || (int)$stock['so_luong_giu']<$qty) throw new DomainException('Số lượng giữ không hợp lệ.');
            if((int)$h['quan_ly_serial']===1) {
                $ss->execute([$pid,$oid]); $ids=$ss->fetchAll(PDO::FETCH_COLUMN);
                if(count($ids)!==$qty) throw new DomainException('Serial giữ hàng không khớp.');
                foreach($ids as $sid) {
                    $su->execute([$sid,$oid]); if($su->rowCount()!==1) throw new DomainException('Không thể giải phóng serial.');
                    inv_order_serial_log($pdo,(int)$sid,$uid,'RESERVED','IN_STOCK','Hủy đơn #'.$oid);
                }
            }
            $u->execute([$qty,$pid,$qty]); if($u->rowCount()!==1) throw new DomainException('Không thể giải phóng hàng giữ.');
        }
        $q=$pdo->prepare("UPDATE giu_hang_don_hang SET trang_thai='RELEASED' WHERE ma_don_hang=? AND trang_thai='HELD'"); $q->execute([$oid]);
        if($q->rowCount()!==count($holds)) throw new DomainException('Dữ liệu giữ hàng thay đổi.');
    } elseif (inv_order_holds($pdo,$oid)) throw new DomainException('Đơn chờ có dữ liệu giữ hàng bất thường.');
    $q=$pdo->prepare("UPDATE phieu_xuat SET trang_thai='CANCELLED',ghi_chu=CONCAT(COALESCE(ghi_chu,''),'\nHủy do đơn hàng bị hủy.') WHERE ma_don_hang=? AND trang_thai='DRAFT'"); $q->execute([$oid]);
}
function inv_order_require_exported(PDO $pdo,int $oid): void {
    $pending=$pdo->prepare("SELECT ma_yeu_cau_huy FROM yeu_cau_huy_don_hang WHERE ma_don_hang=? AND trang_thai='PENDING' FOR UPDATE");
    $pending->execute([$oid]); if($pending->fetchColumn()!==false) throw new DomainException('Đơn đang có yêu cầu hủy chờ xử lý.');
    $q=$pdo->prepare("SELECT ma_phieu_xuat FROM phieu_xuat WHERE ma_don_hang=? AND loai_xuat='BAN_HANG' AND trang_thai='CONFIRMED' FOR UPDATE"); $q->execute([$oid]);
    if(count($q->fetchAll(PDO::FETCH_COLUMN))!==1) throw new DomainException('Phải xác nhận phiếu xuất kho trước khi giao hàng.');
    $items=inv_order_items($pdo,$oid); $holds=inv_order_holds($pdo,$oid);
    if(count($items)!==count($holds)) throw new DomainException('Dữ liệu xuất kho không đầy đủ.');
    foreach($items as $pid=>$qty) if(!isset($holds[$pid]) || $holds[$pid]['trang_thai']!=='EXPORTED' || (int)$holds[$pid]['so_luong']!==$qty) throw new DomainException('Dữ liệu xuất kho không khớp đơn.');
}
