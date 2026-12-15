<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use InvalidArgumentException;
use RuntimeException;

final class MaterialPurchaseService
{
    public const STATUSES = ['Pesan', 'Dalam perjalanan', 'Sampai'];

    public static function purchaseVendors(bool $activeOnly = true): array
    {
        $where = $activeOnly ? 'WHERE is_active = 1' : '';
        return Database::getInstance()->fetchAll("SELECT * FROM material_purchase_vendors {$where} ORDER BY is_active DESC, name");
    }

    public static function saveVendor(array $input, ?int $id = null): int
    {
        $db = Database::getInstance();
        $name = trim((string)($input['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 190) throw new InvalidArgumentException('Nama vendor wajib diisi (maksimal 190 karakter).');
        $duplicate = $db->fetch('SELECT id FROM material_purchase_vendors WHERE name=:name AND id<>:id LIMIT 1', ['name'=>$name,'id'=>$id ?? 0]);
        if ($duplicate) throw new InvalidArgumentException('Nama vendor tersebut sudah terdaftar.');
        $data = [
            'name'=>$name,
            'contact'=>trim((string)($input['contact_person']??'')) ?: null,
            'phone'=>trim((string)($input['phone']??'')) ?: null,
            'address'=>trim((string)($input['address']??'')) ?: null,
            'notes'=>trim((string)($input['notes']??'')) ?: null,
            'active'=>isset($input['is_active']) ? 1 : 0,
            'actor'=>Auth::id(),
        ];
        if ($id && $db->fetch('SELECT id FROM material_purchase_vendors WHERE id=:id',['id'=>$id])) {
            $db->execute('UPDATE material_purchase_vendors SET name=:name,contact_person=:contact,phone=:phone,address=:address,notes=:notes,is_active=:active WHERE id=:id', $data+['id'=>$id]);
            return $id;
        }
        $db->execute('INSERT INTO material_purchase_vendors(name,contact_person,phone,address,notes,is_active,created_by) VALUES(:name,:contact,:phone,:address,:notes,:active,:actor)', $data);
        return $db->lastInsertId();
    }

    public static function setVendorActive(int $id, bool $active): void
    {
        $changed = Database::getInstance()->execute('UPDATE material_purchase_vendors SET is_active=:active WHERE id=:id', ['active'=>$active?1:0,'id'=>$id]);
        if (!$changed) throw new RuntimeException('Vendor tidak ditemukan atau tidak ada perubahan.');
    }

    public static function users(): array
    {
        return Database::getInstance()->fetchAll(
            "SELECT u.id, u.name, r.slug FROM users u JOIN roles r ON r.id=u.role_id
             WHERE u.deleted_at IS NULL AND u.is_active=1 AND r.slug IN ('logistics_leader','finance','manager','developer')
             ORDER BY u.name"
        );
    }

    public static function accuratePicUsers(): array
    {
        return Database::getInstance()->fetchAll(
            "SELECT u.id, u.name, r.name AS role_name FROM users u JOIN roles r ON r.id=u.role_id
             WHERE u.deleted_at IS NULL AND u.is_active=1 AND r.slug IN ('finance','manager','developer') ORDER BY u.name"
        );
    }

    public static function list(array $filters = []): array
    {
        $where = ['1=1']; $params = [];
        if (!empty($filters['status']) && in_array($filters['status'], self::STATUSES, true)) {
            $where[] = 'p.status = :status'; $params['status'] = $filters['status'];
        }
        if (!empty($filters['from'])) { $where[] = 'p.purchase_date >= :from_date'; $params['from_date'] = $filters['from']; }
        if (!empty($filters['to'])) { $where[] = 'p.purchase_date <= :to_date'; $params['to_date'] = $filters['to']; }
        if (!empty($filters['search'])) {
            $where[] = '(p.purchase_number LIKE :q OR p.vendor_name LIKE :q OR EXISTS (SELECT 1 FROM material_purchase_items i WHERE i.purchase_id=p.id AND i.item_name LIKE :q))';
            $params['q'] = '%' . $filters['search'] . '%';
        }
        return Database::getInstance()->fetchAll(
            'SELECT p.*, COALESCE(p.logistics_pic_name, u.name) AS logistics_pic_name,
              creator.name AS created_by_name, checker.name AS checked_by_name, p.goods_checked_at,
              CASE WHEN p.accurate_entered=1 THEN (
                SELECT actor.name FROM material_purchase_logs l LEFT JOIN users actor ON actor.id=l.actor_id
                WHERE l.purchase_id=p.id AND l.action=\'accurate_updated\' AND l.details=\'Pencatatan Accurate diperbarui.\'
                ORDER BY l.id DESC LIMIT 1
              ) ELSE NULL END AS accurate_checked_by_name,
              CASE WHEN p.accurate_entered=1 THEN (
                SELECT l.created_at FROM material_purchase_logs l
                WHERE l.purchase_id=p.id AND l.action=\'accurate_updated\' AND l.details=\'Pencatatan Accurate diperbarui.\'
                ORDER BY l.id DESC LIMIT 1
              ) ELSE NULL END AS accurate_checked_at,
              (SELECT COUNT(*) FROM material_purchase_items i WHERE i.purchase_id=p.id) AS item_count
             FROM material_purchases p LEFT JOIN users u ON u.id=p.logistics_pic_id
             LEFT JOIN users creator ON creator.id=p.created_by
             LEFT JOIN users checker ON checker.id=p.goods_checked_by
             WHERE ' . implode(' AND ', $where) . ' ORDER BY p.purchase_date DESC, p.id DESC', $params
        );
    }

    public static function find(int $id): ?array
    {
        $db = Database::getInstance();
        $purchase = $db->fetch('SELECT p.*, COALESCE(p.logistics_pic_name, lp.name) AS logistics_pic_name, ap.name AS accurate_pic_name, cp.name AS checked_by_name, creator.name AS created_by_name,
          CASE WHEN p.accurate_entered=1 THEN (SELECT actor.name FROM material_purchase_logs l LEFT JOIN users actor ON actor.id=l.actor_id WHERE l.purchase_id=p.id AND l.action=\'accurate_updated\' AND l.details=\'Pencatatan Accurate diperbarui.\' ORDER BY l.id DESC LIMIT 1) ELSE NULL END AS accurate_checked_by_name,
          CASE WHEN p.accurate_entered=1 THEN (SELECT l.created_at FROM material_purchase_logs l WHERE l.purchase_id=p.id AND l.action=\'accurate_updated\' AND l.details=\'Pencatatan Accurate diperbarui.\' ORDER BY l.id DESC LIMIT 1) ELSE NULL END AS accurate_checked_at
          FROM material_purchases p LEFT JOIN users lp ON lp.id=p.logistics_pic_id
          LEFT JOIN users ap ON ap.id=p.accurate_pic_id LEFT JOIN users cp ON cp.id=p.goods_checked_by
          LEFT JOIN users creator ON creator.id=p.created_by WHERE p.id=:id', ['id'=>$id]);
        if ($purchase === null) return null;
        $purchase['items'] = $db->fetchAll('SELECT * FROM material_purchase_items WHERE purchase_id=:id ORDER BY id', ['id'=>$id]);
        $purchase['history'] = $db->fetchAll('SELECT h.*, u.name AS actor_name FROM material_purchase_price_history h LEFT JOIN users u ON u.id=h.actor_id WHERE h.purchase_id=:id ORDER BY h.id DESC', ['id'=>$id]);
        $purchase['logs'] = $db->fetchAll('SELECT l.*, u.name AS actor_name FROM material_purchase_logs l LEFT JOIN users u ON u.id=l.actor_id WHERE l.purchase_id=:id ORDER BY l.id DESC', ['id'=>$id]);
        return $purchase;
    }

    public static function findByNumber(string $purchaseNumber): ?array
    {
        $purchaseNumber = trim($purchaseNumber);
        if ($purchaseNumber === '' || strlen($purchaseNumber) > 40) return null;
        $id = Database::getInstance()->fetchColumn(
            'SELECT id FROM material_purchases WHERE purchase_number=:number LIMIT 1',
            ['number'=>$purchaseNumber]
        );
        return $id === null ? null : self::find((int)$id);
    }

    public static function create(array $input): int
    {
        $db = Database::getInstance();
        $date = self::date((string)($input['purchase_date'] ?? ''));
        $items = self::items($input, $db);
        $vendorSelection = (string)($input['vendor_id'] ?? '');
        $vendorId = ctype_digit($vendorSelection) ? (int)$vendorSelection : 0;
        $vendor = $vendorId ? $db->fetch('SELECT id,name FROM material_purchase_vendors WHERE id=:id AND is_active=1', ['id'=>$vendorId]) : null;
        $vendorName = $vendorSelection === 'shopee' ? 'Shopee' : ($vendor['name'] ?? trim((string)($input['vendor_other'] ?? '')));
        if ($vendorId && $vendor === null) throw new InvalidArgumentException('Vendor sudah tidak aktif. Pilih vendor lain.');
        if ($vendorName === '') throw new InvalidArgumentException('Pilih vendor atau isi nama vendor lainnya.');
        $fund = trim((string)($input['fund_source'] ?? ''));
        if ($fund === 'Lainnya') $fund = trim((string)($input['fund_other'] ?? ''));
        if ($fund === '') throw new InvalidArgumentException('Pilih sumber dana.');
        $picName = trim((string)($input['logistics_pic_name'] ?? ''));
        if (!in_array($picName, ['Ari', 'Nasir'], true)) throw new InvalidArgumentException('Pilih PIC pembelian: Ari atau Nasir.');
        $channel = (string)($input['purchase_channel'] ?? 'offline');
        if (!in_array($channel, ['offline', 'shopee'], true)) throw new InvalidArgumentException('Pilih cara pembelian: Offline atau Shopee.');
        $shopee = $channel === 'shopee';
        if ($shopee && mb_strtolower($vendorName) !== 'shopee') throw new InvalidArgumentException('Untuk pembelian Shopee, pilih vendor Shopee.');
        if (!$shopee && mb_strtolower($vendorName) === 'shopee') throw new InvalidArgumentException('Pilih cara pembelian Shopee untuk vendor Shopee.');
        $amounts = self::amounts($input);
        if ($shopee && $amounts['shopee_final_total'] <= 0) throw new InvalidArgumentException('Isi harga final Shopee sesuai jumlah pembayaran.');
        if ($shopee && trim((string)($input['tracking_number'] ?? '')) === '') throw new InvalidArgumentException('Nomor resi wajib untuk pembelian Shopee.');
        $itemSubtotal = array_sum(array_column($items, 'line_total'));
        $total = $shopee ? $amounts['shopee_final_total'] : $itemSubtotal + $amounts['courier_cost'] + $amounts['admin_cost'] + $amounts['fee_cost'] + $amounts['parking_cost'];
        $paymentStatus = $shopee ? 'Lunas' : (string)($input['payment_status'] ?? 'Lunas');
        if (!in_array($paymentStatus, ['DP', 'Lunas'], true)) throw new InvalidArgumentException('Pilih status pembayaran DP atau Lunas.');
        $paidAmount = $paymentStatus === 'Lunas' ? $total : self::money($input['paid_amount'] ?? 0);
        if ($paymentStatus === 'DP' && ($paidAmount <= 0 || $paidAmount >= $total)) throw new InvalidArgumentException('Nominal DP harus lebih dari Rp 0 dan lebih kecil dari total transaksi.');
        $number = 'PB-' . date('Ym', strtotime($date)) . '-' . strtoupper(bin2hex(random_bytes(3)));
        return $db->transaction(function (Database $db) use ($input,$items,$date,$vendorId,$vendorName,$fund,$picName,$amounts,$shopee,$total,$paymentStatus,$paidAmount,$number): int {
            $db->execute('INSERT INTO material_purchases (purchase_number,purchase_date,logistics_pic_id,logistics_pic_name,vendor_id,vendor_name,purchase_channel,payment_status,paid_amount,fund_source,status,courier_name,tracking_number,courier_cost,admin_cost,fee_cost,parking_cost,shopee_final_total,total_amount,accurate_entered,accurate_pic_id,accurate_date,arrived_at,notes,created_by,updated_by)
              VALUES (:no,:dt,NULL,:pic_name,:vendor,:vendor_name,:channel,:payment_status,:paid_amount,:fund,:status,:courier,:tracking,:courier_cost,:admin_cost,:fee_cost,:parking_cost,:shopee_total,:total,0,NULL,NULL,NULL,:notes,:created_by,:updated_by)', [
                'no'=>$number,'dt'=>$date,'pic_name'=>$picName,'vendor'=>$vendorId ?: null,'vendor_name'=>$vendorName,'fund'=>$fund,
                'channel'=>$shopee?'shopee':'offline','payment_status'=>$paymentStatus,'paid_amount'=>$paidAmount,
                'status'=>'Pesan',
                'courier'=>$shopee ? (trim((string)($input['courier_name']??'')) ?: null) : null,
                'tracking'=>$shopee ? (trim((string)($input['tracking_number']??'')) ?: null) : null,
                'courier_cost'=>$amounts['courier_cost'],'admin_cost'=>$amounts['admin_cost'],'fee_cost'=>$amounts['fee_cost'],'parking_cost'=>$amounts['parking_cost'],
                'shopee_total'=>$shopee?$amounts['shopee_final_total']:null,'total'=>$total,
                'notes'=>trim((string)($input['notes']??''))?:null,'created_by'=>Auth::id(),'updated_by'=>Auth::id(),
            ]);
            $id=(int)$db->pdo()->lastInsertId();
            foreach($items as $item){
                $db->execute('INSERT INTO material_purchase_items(purchase_id,catalog_item_id,item_name,quantity,unit_name,unit_price,line_total) VALUES(:pid,:catalog_id,:name,:qty,:unit,:price,:line)', [
                    'pid'=>$id,'catalog_id'=>$item['catalog_item_id'],'name'=>$item['item_name'],'qty'=>$item['quantity'],
                    'unit'=>$item['unit_name'],'price'=>$item['unit_price'],'line'=>$item['line_total'],
                ]);
                $previous=$db->fetchColumn('SELECT unit_price FROM material_purchase_price_history WHERE item_name=:name ORDER BY id DESC LIMIT 1',['name'=>$item['item_name']]);
                if ($previous === false) $previous = null;
                $db->execute('INSERT INTO material_purchase_price_history(purchase_id,item_name,vendor_name,unit_price,previous_price,actor_id) VALUES(:pid,:name,:vendor,:price,:previous,:actor)', ['pid'=>$id,'name'=>$item['item_name'],'vendor'=>$vendorName,'price'=>$item['unit_price'],'previous'=>$previous,'actor'=>Auth::id()]);
            }
            self::log($db,$id,'purchase_created','Transaksi pembelian dibuat.');
            return $id;
        });
    }

    public static function update(int $id, array $input): void
    {
        $db=Database::getInstance(); $current=$db->fetch('SELECT * FROM material_purchases WHERE id=:id',['id'=>$id]);
        if(!$current) throw new RuntimeException('Transaksi pembelian tidak ditemukan.');
        $db->transaction(function(Database $db) use($id,$input,$current):void{
            if(array_key_exists('status',$input)){
                $status=(string)$input['status']; if(!in_array($status,self::STATUSES,true)) throw new InvalidArgumentException('Status barang tidak valid.');
                $arrival=$status==='Sampai'&&!$current['arrived_at']?date('Y-m-d H:i:s'):$current['arrived_at'];
                $db->execute('UPDATE material_purchases SET status=:status,arrived_at=:arrived,updated_by=:actor WHERE id=:id',['status'=>$status,'arrived'=>$arrival,'actor'=>Auth::id(),'id'=>$id]);
                if($status!==$current['status']) self::log($db,$id,'status_changed',$current['status'].' → '.$status);
            }
            if(array_key_exists('goods_checked',$input)){
                $checked=!empty($input['goods_checked'])?1:0;
                if($checked && $current['status'] !== 'Sampai') throw new InvalidArgumentException('Pemeriksaan kondisi hanya dapat dicatat setelah barang berstatus Sampai.');
                $db->execute('UPDATE material_purchases SET goods_checked=:checked,goods_condition=IF(:checked_condition=0,NULL,goods_condition),goods_checked_by=:audit_actor,goods_checked_at=:at,updated_by=:update_actor WHERE id=:id',['checked'=>$checked,'checked_condition'=>$checked,'audit_actor'=>$checked?Auth::id():null,'at'=>$checked?date('Y-m-d H:i:s'):null,'update_actor'=>Auth::id(),'id'=>$id]);
                self::log($db,$id,'goods_check',$checked?'Kondisi barang sudah diperiksa.':'Pemeriksaan barang dibatalkan.');
            }
            if(array_key_exists('goods_condition',$input)){
                $condition=trim((string)$input['goods_condition']);
                if(!in_array($condition,['','Layak','Perlu Perbaikan'],true)) throw new InvalidArgumentException('Pilih kondisi Layak atau Perlu Perbaikan.');
                if($condition!=='' && $current['status']!=='Sampai') throw new InvalidArgumentException('Kondisi barang hanya dapat disimpan setelah status barang Sampai.');
                $checked=$condition!==''?1:0;
                $db->execute('UPDATE material_purchases SET goods_condition=:condition,goods_checked=:checked,goods_checked_by=:audit_actor,goods_checked_at=:at,updated_by=:update_actor WHERE id=:id',['condition'=>$condition?:null,'checked'=>$checked,'audit_actor'=>$checked?Auth::id():null,'at'=>$checked?date('Y-m-d H:i:s'):null,'update_actor'=>Auth::id(),'id'=>$id]);
                self::log($db,$id,'goods_condition',$condition!==''?'Kondisi barang dicatat: '.$condition.'.':'Catatan kondisi barang dikosongkan.');
            }
            if(array_key_exists('accurate_entered',$input)){
                if((int)$current['accurate_entered']===1 && Auth::roleSlug()!=='developer') {
                    throw new InvalidArgumentException('Checklist Accurate sudah terkunci. Hubungi Developer untuk mengubahnya.');
                }
                $entered=!empty($input['accurate_entered'])?1:0;
                $dateInput=trim((string)($input['accurate_date']??''));
                $date=$entered?($dateInput!==''?self::date($dateInput):date('Y-m-d')):null;
                $pic=$entered?(int)($input['accurate_pic_id']??0) ?: (int)($current['accurate_pic_id']??0) ?: Auth::id():null;
                if($entered&&(!$date||!$pic)) throw new InvalidArgumentException('PIC dan tanggal input Accurate wajib diisi.');
                if($entered && !(int)$db->fetchColumn("SELECT COUNT(*) FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=:id AND u.is_active=1 AND u.deleted_at IS NULL AND r.slug IN ('finance','manager','developer')", ['id'=>$pic])) {
                    throw new InvalidArgumentException('Pilih PIC dengan role Finance, Manager, atau Developer yang aktif.');
                }
                $db->execute('UPDATE material_purchases SET accurate_entered=:entered,accurate_pic_id=:pic,accurate_date=:date,updated_by=:actor WHERE id=:id',['entered'=>$entered,'pic'=>$pic,'date'=>$date,'actor'=>Auth::id(),'id'=>$id]);
                self::log($db,$id,'accurate_updated',$entered?'Pencatatan Accurate diperbarui.':'Pencatatan Accurate ditandai belum selesai.');
            }
            if(array_key_exists('payment_status',$input)){
                if(!(int)$db->fetchColumn("SELECT COUNT(*) FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=:id AND u.is_active=1 AND u.deleted_at IS NULL AND r.slug IN ('finance','manager','developer')", ['id'=>Auth::id()])) throw new InvalidArgumentException('Pembaruan pembayaran hanya dapat dilakukan Finance, Manager, atau Developer.');
                $status=(string)$input['payment_status'];
                if(!in_array($status,['DP','Lunas'],true)) throw new InvalidArgumentException('Status pembayaran tidak valid.');
                if(($current['purchase_channel']??'offline')==='shopee' && $status!=='Lunas') throw new InvalidArgumentException('Pembelian Shopee harus dibayar penuh.');
                $paid=$status==='Lunas'?(float)$current['total_amount']:self::money($input['paid_amount']??0);
                if($status==='DP'&&($paid<=0||$paid>=(float)$current['total_amount'])) throw new InvalidArgumentException('Nominal DP harus lebih dari Rp 0 dan lebih kecil dari total transaksi.');
                $db->execute('UPDATE material_purchases SET payment_status=:status,paid_amount=:paid,updated_by=:actor WHERE id=:id',['status'=>$status,'paid'=>$paid,'actor'=>Auth::id(),'id'=>$id]);
                if($status!==($current['payment_status']??'Lunas') || $paid!=(float)($current['paid_amount']??$current['total_amount'])) self::log($db,$id,'payment_updated','Pembayaran diperbarui: '.$status.' · Rp '.number_format($paid,0,',','.'));
            }
        });
    }

    public static function dashboard(array $filters): array
    {
        $rows=self::list($filters); $total=0; foreach($rows as $r)$total+=(float)$r['total_amount'];
        $days=[]; foreach($rows as $r)$days[$r['purchase_date']]=($days[$r['purchase_date']]??0)+1;
        $db=Database::getInstance();
        $prices=$db->fetchAll('SELECT item_name,MIN(unit_price) min_price,MAX(unit_price) max_price,COUNT(*) entries FROM material_purchase_price_history WHERE created_at >= :from_dt AND created_at < DATE_ADD(:to_dt,INTERVAL 1 DAY) GROUP BY item_name HAVING COUNT(*)>1 AND MAX(unit_price)>MIN(unit_price) ORDER BY (MAX(unit_price)-MIN(unit_price)) DESC LIMIT 30',['from_dt'=>($filters['from']?:date('Y-m-01')).' 00:00:00','to_dt'=>($filters['to']?:date('Y-m-d')).' 00:00:00']);
        $alerts=self::pendingChecklistAlerts();
        $accuratePending = count(array_filter($rows, static fn(array $row): bool => !(int)$row['accurate_entered']));
        return ['rows'=>$rows,'total'=>$total,'count'=>count($rows),'daily_average'=>count($days)?count($rows)/max(1,(new \DateTimeImmutable($filters['from']?:min(array_keys($days))))->diff(new \DateTimeImmutable($filters['to']?:max(array_keys($days))))->days+1):0,'accurate_pending'=>$accuratePending,'price_increases'=>$prices,'alerts'=>$alerts];
    }

    public static function pendingChecklistAlerts(): array
    {
        return Database::getInstance()->fetchAll(
            "SELECT * FROM (
                SELECT p.id,p.purchase_number,p.purchase_date,p.vendor_name,p.status,p.created_at AS pending_since,
                       'accurate' AS checklist_type,TIMESTAMPDIFF(DAY,p.created_at,NOW()) AS days_pending
                FROM material_purchases p
                WHERE p.accurate_entered=0 AND p.created_at<=DATE_SUB(NOW(),INTERVAL 3 DAY)
                UNION ALL
                SELECT p.id,p.purchase_number,p.purchase_date,p.vendor_name,p.status,p.arrived_at AS pending_since,
                       'condition' AS checklist_type,TIMESTAMPDIFF(DAY,p.arrived_at,NOW()) AS days_pending
                FROM material_purchases p
                WHERE p.status='Sampai' AND p.goods_checked=0 AND p.arrived_at IS NOT NULL
                  AND p.arrived_at<=DATE_SUB(NOW(),INTERVAL 3 DAY)
            ) pending ORDER BY days_pending DESC,pending_since ASC LIMIT 50"
        );
    }

    public static function createShareLink(string $date): string
    {
        self::date($date);
        if (!(int)Database::getInstance()->fetchColumn('SELECT COUNT(*) FROM material_purchases WHERE purchase_date=:date', ['date'=>$date])) {
            throw new RuntimeException('Belum ada transaksi pembelian pada tanggal yang dipilih.');
        }
        $token=bin2hex(random_bytes(24));
        Database::getInstance()->execute('INSERT INTO material_purchase_share_links(token_hash,purchase_date,expires_at,created_by) VALUES(:hash,:date,DATE_ADD(NOW(),INTERVAL 7 DAY),:actor)',['hash'=>hash('sha256',$token),'date'=>$date,'actor'=>Auth::id()]);
        return $token;
    }

    public static function sharedDay(string $token): ?array
    {
        if(!preg_match('/^[a-f0-9]{48}$/',$token))return null;
        $link=Database::getInstance()->fetch('SELECT purchase_date FROM material_purchase_share_links WHERE token_hash=:hash AND expires_at>NOW()',['hash'=>hash('sha256',$token)]);
        if(!$link)return null;
        $db=Database::getInstance();
        $rows=self::list(['from'=>$link['purchase_date'],'to'=>$link['purchase_date']]);
        if($rows){
            $ids=array_map(static fn(array $row):int=>(int)$row['id'],$rows); $params=[]; $marks=[];
            foreach($ids as $i=>$id){$key='purchase_'.$i;$marks[]=':'.$key;$params[$key]=$id;}
            $items=$db->fetchAll('SELECT purchase_id,item_name,quantity,unit_name,unit_price,line_total FROM material_purchase_items WHERE purchase_id IN ('.implode(',',$marks).') ORDER BY purchase_id,id',$params);
            $byPurchase=[]; foreach($items as $item)$byPurchase[(int)$item['purchase_id']][]=$item;
            foreach($rows as &$row)$row['items']=$byPurchase[(int)$row['id']]??[]; unset($row);
        }
        return ['date'=>$link['purchase_date'],'rows'=>$rows];
    }

    private static function items(array $input, Database $db): array
    {
        $names=$input['item_name']??[];$qtys=$input['quantity']??[];$units=$input['unit_name']??[];$prices=$input['unit_price']??[];
        if(!is_array($names)||count($names)===0)throw new InvalidArgumentException('Tambahkan minimal satu barang.');
        $items=[];foreach($names as $i=>$name){$name=trim((string)$name);$qty=(float)($qtys[$i]??0);$price=self::money($prices[$i]??0);if($name===''||$qty<=0)throw new InvalidArgumentException('Nama barang dan jumlah harus diisi dengan benar.');$catalog=$db->fetch('SELECT id,name,unit_name FROM material_purchase_item_catalog WHERE name=:name AND is_active=1 LIMIT 1',['name'=>$name]);if(!$catalog)throw new InvalidArgumentException('Pilih nama barang dari katalog Accurate.');$items[]=['catalog_item_id'=>(int)$catalog['id'],'item_name'=>(string)$catalog['name'],'quantity'=>$qty,'unit_name'=>trim((string)($catalog['unit_name']??''))?:null,'unit_price'=>$price,'line_total'=>$qty*$price];}
        return $items;
    }
    private static function amounts(array $input): array
    { $out=[];foreach(['courier_cost','admin_cost','fee_cost','parking_cost','shopee_final_total'] as $key)$out[$key]=self::money($input[$key]??0);return $out; }
    private static function money(mixed $value): float
    {
        $v = preg_replace('/[^0-9,.-]/', '', (string)$value) ?? '0';
        if (str_contains($v, ',') && str_contains($v, '.')) {
            $v = strrpos($v, ',') > strrpos($v, '.')
                ? str_replace(',', '.', str_replace('.', '', $v))
                : str_replace(',', '', $v);
        } elseif (str_contains($v, ',')) {
            $v = str_replace(',', '.', $v);
        } elseif (preg_match('/^-?\d{1,3}(\.\d{3})+$/', $v)) {
            $v = str_replace('.', '', $v);
        }
        return max(0, (float)$v);
    }
    private static function date(string $value): string
    { $d=\DateTimeImmutable::createFromFormat('!Y-m-d',$value);if(!$d||$d->format('Y-m-d')!==$value)throw new InvalidArgumentException('Tanggal tidak valid.');return $value; }
    private static function log(Database $db,int $id,string $action,string $details):void
    { $db->execute('INSERT INTO material_purchase_logs(purchase_id,action,details,actor_id) VALUES(:id,:action,:details,:actor)',['id'=>$id,'action'=>$action,'details'=>$details,'actor'=>Auth::id()]); }
}
