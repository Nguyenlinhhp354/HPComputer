<?php
// All mutations require the caller's transaction and locked original order/request.
function inv_return_allowed(string $status): bool {
    return co_quyen('return.update') || (co_quyen('inventory.return.process') && in_array($status,['RECEIVED','PROCESSING','EXCHANGED'],true));
}
function inv_return_serials($raw): array {
    if (!is_string($raw) || strlen($raw)>100000) throw new DomainException('Danh sách serial không hợp lệ.');
    $list=preg_split('/\R/u',trim($raw),-1,PREG_SPLIT_NO_EMPTY);
    if ($list===false) throw new DomainException('Danh sách serial không hợp lệ.');
    $list=array_values(array_filter(array_map('trim',$list),static fn($s)=>$s!==''));
    foreach($list as $s) if(strlen($s)>600) throw new DomainException('Mã serial quá dài.');
    return $list;
}
function inv_return_log(PDO $pdo,int $pid,int $uid,string $type,string $dir,int $qty,int $rid,string $note): void {
    if ($qty===0) return;
    $s=$pdo->prepare("INSERT INTO lich_su_kho (ma_san_pham,ma_nguoi_dung,loai_bien_dong,huong_bien_dong,so_luong,loai_chung_tu,ma_chung_tu,ghi_chu) VALUES (?,?,?,?,?,'TRA_HANG',?,?)");
    $s->execute([$pid,$uid,$type,$dir,$qty,$rid,$note]);
}
function inv_return_finalize(PDO $pdo,array $request,array $items,array $replacements,int $uid): void {
    $rid=(int)$request['ma_yeu_cau_doi_tra']; $oid=(int)$request['ma_don_hang'];
    $order=$pdo->prepare('SELECT ma_khach_hang,trang_thai_don_hang FROM don_hang WHERE ma_don_hang=? FOR UPDATE');
    $order->execute([$oid]); $o=$order->fetch(PDO::FETCH_ASSOC);
    if(!$o || $o['trang_thai_don_hang']!=='COMPLETED' || (int)$o['ma_khach_hang']!==(int)$request['ma_khach_hang']) throw new DomainException('Đơn gốc không hợp lệ hoặc chưa hoàn thành.');
    // Only orders with confirmed export evidence in stage 4B. No guessed legacy stock.
    $export=$pdo->prepare("SELECT ma_phieu_xuat FROM phieu_xuat WHERE ma_don_hang=? AND loai_xuat='BAN_HANG' AND trang_thai='CONFIRMED' FOR UPDATE");
    $export->execute([$oid]); $exports=$export->fetchAll(PDO::FETCH_COLUMN);
    if(count($exports)!==1) throw new DomainException('Đơn cũ chưa có phiếu xuất xác nhận duy nhất. Cần đối soát trước khi xử lý kho.');
    $exportId=(int)$exports[0];
    $orig=$pdo->prepare('SELECT ma_san_pham,so_luong FROM chi_tiet_don_hang WHERE ma_chi_tiet_don_hang=? AND ma_don_hang=? FOR UPDATE');
    $used=$pdo->prepare("SELECT ct.so_luong FROM chi_tiet_yeu_cau_doi_tra ct JOIN yeu_cau_doi_tra yc ON yc.ma_yeu_cau_doi_tra=ct.ma_yeu_cau_doi_tra WHERE ct.ma_chi_tiet_don_hang=? AND yc.trang_thai NOT IN ('REJECTED','CANCELLED') FOR UPDATE");
    $held=$pdo->prepare("SELECT so_luong,quan_ly_serial FROM giu_hang_don_hang WHERE ma_don_hang=? AND ma_san_pham=? AND trang_thai='EXPORTED' FOR UPDATE");
    $product=$pdo->prepare('SELECT quan_ly_serial FROM san_pham WHERE ma_san_pham=? FOR UPDATE');
    $audit=$pdo->prepare('INSERT INTO xu_ly_kho_doi_tra (ma_chi_tiet_yeu_cau,ma_nguoi_dung,so_luong_dat,so_luong_loi) VALUES (?,?,?,?)');
    $link=$pdo->prepare('INSERT INTO serial_doi_tra_kho (ma_chi_tiet_yeu_cau,ma_serial,loai) VALUES (?,?,?)');
    $sold=$pdo->prepare("SELECT s.ma_serial FROM serial_san_pham s JOIN serial_phieu_xuat x ON x.ma_serial=s.ma_serial JOIN chi_tiet_phieu_xuat ct ON ct.ma_chi_tiet_phieu_xuat=x.ma_chi_tiet_phieu_xuat WHERE ct.ma_phieu_xuat=? AND ct.ma_san_pham=? AND s.ma_san_pham=? AND s.ma_don_hang=? AND s.trang_thai='SOLD' AND s.so_serial=? FOR UPDATE");
    $change=$pdo->prepare("UPDATE serial_san_pham SET trang_thai=?,ma_don_hang=? WHERE ma_serial=? AND trang_thai=?");
    $avail=$pdo->prepare("SELECT ma_serial FROM serial_san_pham WHERE ma_san_pham=? AND trang_thai='IN_STOCK' AND ma_don_hang IS NULL ORDER BY ma_serial FOR UPDATE");
    $plus=$pdo->prepare('INSERT INTO ton_kho (ma_san_pham,so_luong,so_luong_giu) VALUES (?,?,0) ON DUPLICATE KEY UPDATE so_luong=so_luong+VALUES(so_luong)');
    $plans=[]; $seen=[];
    // Validate original line and all incoming serials before making any serial available.
    foreach($items as $item){
        $d=(int)$item['ma_chi_tiet_yeu_cau']; $pid=(int)$item['ma_san_pham']; $qty=(int)$item['so_luong']; $line=(int)$item['ma_chi_tiet_don_hang'];
        $orig->execute([$line,$oid]); $row=$orig->fetch(PDO::FETCH_ASSOC);
        $used->execute([$line]); $total=array_sum(array_map('intval',$used->fetchAll(PDO::FETCH_COLUMN)));
        if(!$row || (int)$row['ma_san_pham']!==$pid || $qty<1 || $total>(int)$row['so_luong']) throw new DomainException('Số lượng trả hoặc dòng đơn gốc không hợp lệ.');
        $held->execute([$oid,$pid]); $h=$held->fetch(PDO::FETCH_ASSOC);
        $product->execute([$pid]); $flag=$product->fetchColumn();
        if(!$h || (int)$h['so_luong']<$qty || $flag===false || (int)$flag!==(int)$h['quan_ly_serial']) throw new DomainException('Không có dữ liệu xuất bán phù hợp hoặc cấu hình serial đã đổi.');
        $serials=[];
        if((int)$flag===1){
            $good=inv_return_serials($_POST['serial_dat'][$d]??''); $bad=inv_return_serials($_POST['serial_loi'][$d]??'');
            if(count($good)+count($bad)!==$qty) throw new DomainException('Phải nhập đủ serial hàng trả: '.$item['ten_san_pham']);
            foreach(['GOOD'=>$good,'DAMAGED'=>$bad] as $kind=>$codes) foreach($codes as $code){
                $sold->execute([$exportId,$pid,$pid,$oid,$code]); $sid=$sold->fetchColumn();
                if(!$sid || isset($seen[(int)$sid])) throw new DomainException('Serial trả trùng hoặc không thuộc hàng đã xuất của đơn gốc: '.$code);
                $seen[(int)$sid]=true; $serials[]=[(int)$sid,$kind];
            }
            $goodQty=count($good);
        }else{
            $goodQty=filter_var($_POST['so_luong_dat'][$d]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>$qty]]);
            if($goodQty===false || $goodQty===null) throw new DomainException('Nhập số lượng hàng đạt chuẩn từ 0 đến '.$qty.': '.$item['ten_san_pham']);
        }
        $audit->execute([$d,$uid,$goodQty,$qty-$goodQty]);
        $plans[]=[$d,$pid,$goodQty,$serials];
    }
    // Replacement quantity/stock already validated and deducted by existing handler.
    // Allocate replacement serials before restocking returned units; never re-issue same returned serial.
    foreach($replacements as $d=>$replacement){
        $pid=(int)$replacement['ma_san_pham_doi']; $qty=(int)$replacement['so_luong_doi'];
        $product->execute([$pid]); $flag=$product->fetchColumn();
        if($flag===false) throw new DomainException('Không tìm thấy sản phẩm đổi.');
        if((int)$flag===1){
            $avail->execute([$pid]); $ids=$avail->fetchAll(PDO::FETCH_COLUMN);
            if(count($ids)<$qty) throw new DomainException('Không đủ serial khả dụng của sản phẩm thay thế.');
            foreach(array_slice($ids,0,$qty) as $sid){
                $change->execute(['SOLD',$oid,$sid,'IN_STOCK']);
                if($change->rowCount()!==1) throw new DomainException('Serial thay thế đã thay đổi.');
                $link->execute([$d,$sid,'REPLACEMENT']);
                inv_order_serial_log($pdo,(int)$sid,$uid,'IN_STOCK','SOLD','Xuất đổi theo yêu cầu #'.$rid);
            }
        }
        inv_return_log($pdo,$pid,$uid,'EXPORT','GIAM',$qty,$rid,'Xuất sản phẩm thay thế');
    }
    foreach($plans as [$d,$pid,$goodQty,$serials]){
        foreach($serials as [$sid,$kind]){
            $new=$kind==='GOOD'?'IN_STOCK':'DAMAGED';
            $change->execute([$new,$kind==='GOOD'?null:$oid,$sid,'SOLD']);
            if($change->rowCount()!==1) throw new DomainException('Serial trả đã thay đổi.');
            $link->execute([$d,$sid,$kind]);
            inv_order_serial_log($pdo,$sid,$uid,'SOLD',$new,'Nhận hàng trả theo yêu cầu #'.$rid);
        }
        if($goodQty){$plus->execute([$pid,$goodQty]);inv_return_log($pdo,$pid,$uid,'RETURN','TANG',$goodQty,$rid,'Nhập lại hàng trả đạt chuẩn');}
    }
}
