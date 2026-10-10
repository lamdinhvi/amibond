<?php
/**
 * HỆ THỐNG AMIBOND - XUẤT BẢNG GIÁ KINH DOANH (RÚT GỌN)
 * Mục tiêu: Chỉ giữ lại thông tin sản phẩm và giá bán theo nhóm khách
 */
require '../../config.php';

// A. TIẾP NHẬN BỘ LỌC TỪ TRANG CHÍNH
$filter_status = $_GET['filter_status'] ?? '1'; 

// B. XÂY DỰNG ĐIỀU KIỆN WHERE
$where_clause = ($filter_status === '1') ? "WHERE sp.hang_san_ban = 1" : "WHERE 1";

// 1. LẤY DANH SÁCH 4 NHÓM KHÁCH HÀNG
$sqlGroups = "SELECT id, ten_nhom, he_so_loi_nhuan FROM danh_muc_nhom_khach ORDER BY id ASC LIMIT 4";
$groups = $pdo->query($sqlGroups)->fetchAll(PDO::FETCH_ASSOC);
$numGroups = count($groups);

// 2. TRUY VẤN DỮ LIỆU (Đã loại bỏ các cột chi phí nội bộ)
$sql = "SELECT 
            sp.ma_sp, 
            sp.ma_thuong_mai, 
            sp.ten_sp, 
            sp.ghi_chu as ghi_chu_sp,
            sp.hang_san_ban,
            gt.gia_thanh_tong,
            ct.do_nhot_muc_tieu,
            ct.ham_luong_ran_muc_tieu
        FROM danh_muc_san_pham_moi sp
        LEFT JOIN quan_ly_gia_thanh gt ON sp.ma_sp = gt.ma_sp
        LEFT JOIN (
            SELECT c1.ma_sp, c1.do_nhot_muc_tieu, c1.ham_luong_ran_muc_tieu
            FROM cong_thuc_san_pham c1
            WHERE c1.id = (SELECT MAX(id) FROM cong_thuc_san_pham c2 WHERE c2.ma_sp = c1.ma_sp)
        ) ct ON sp.ma_sp = ct.ma_sp
        $where_clause 
        ORDER BY sp.ma_sp ASC";

$products = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

// 3. CẤU HÌNH XUẤT FILE EXCEL
header('Content-Type: application/vnd.ms-excel; charset=utf-8');
$suffix = ($filter_status === '1') ? 'San_Ban' : 'Full';
header('Content-Disposition: attachment; filename=Bang_Gia_Sale_AMIBOND_' . $suffix . '_' . date('d-m-Y') . '.xls');
echo '<meta http-equiv="content-type" content="application/plain; charset=UTF-8" />';
?>

<table border="1">
    <thead>
        <tr style="background-color: #0046ad; color: white; font-weight: bold; text-align: center;">
            <th rowspan="3" style="vertical-align: middle;">Mã SP</th>
            <th rowspan="3" style="vertical-align: middle;">Mã Thương Mại</th>
            <th rowspan="3" style="vertical-align: middle;">Tên Sản Phẩm</th>
            <th colspan="2" style="vertical-align: middle;">Thông Số Kỹ Thuật</th>
            <th rowspan="3" style="vertical-align: middle;">Ghi Chú</th>
            
            <th colspan="<?= $numGroups ?>" style="background-color: #28a745; vertical-align: middle;">
                GIÁ BÁN CHI TIẾT (VNĐ/KG)
            </th>
            <th rowspan="3" style="vertical-align: middle; background-color: #6c757d; color: white;">Trạng thái</th>
        </tr>
        
        <tr style="background-color: #f8f9fa; font-weight: bold; text-align: center;">
            <th rowspan="2" style="background-color: #e9ecef;">H.Lượng Rắn (%)</th>
            <th rowspan="2" style="background-color: #e9ecef;">Độ Nhớt (cps)</th>
            <?php foreach ($groups as $g): ?>
                <th style="background-color: #218838; color: white;"><?= htmlspecialchars($g['ten_nhom']) ?></th>
            <?php endforeach; ?>
        </tr>
        
        <tr style="background-color: #f8f9fa; font-weight: bold; text-align: center;">
            <?php foreach ($groups as $g): ?>
                <th style="font-size: 10px; color: #6c757d;">Hệ số: x<?= number_format($g['he_so_loi_nhuan'], 2) ?></th>
            <?php endforeach; ?>
        </tr>
    </thead>
    
    <tbody>
        <?php foreach ($products as $p): ?>
        <tr>
            <td style="vnd.ms-excel.numberformat:@"><?= htmlspecialchars($p['ma_sp']) ?></td>
            <td style="vnd.ms-excel.numberformat:@; font-weight: bold; color: #0046ad;">
                <?= htmlspecialchars($p['ma_thuong_mai'] ?? '-') ?>
            </td>
            <td><?= htmlspecialchars($p['ten_sp']) ?></td>
            <td align="center"><?= htmlspecialchars($p['ham_luong_ran_muc_tieu'] ?? '-') ?></td>
            <td align="center"><?= htmlspecialchars($p['do_nhot_muc_tieu'] ?? '-') ?></td>
            <td style="font-size: 11px; color: #666;"><?= htmlspecialchars($p['ghi_chu_sp'] ?? '') ?></td>
            
            <?php foreach ($groups as $g): 
                $gia_goc = (float)($p['gia_thanh_tong'] ?? 0);
                $gia_ban_raw = $gia_goc * (float)$g['he_so_loi_nhuan'];
                $gia_ban_final = round($gia_ban_raw / 100) * 100; 
            ?>
                <td align="right" style="font-weight: bold; color: #218838; vnd.ms-excel.numberformat:#,##0">
                    <?= $gia_ban_final > 0 ? $gia_ban_final : '-' ?>
                </td>
            <?php endforeach; ?>

            <td align="center" style="font-size: 11px;">
                <?= ($p['hang_san_ban'] == 1) ? 'Sẵn bán' : 'Thử nghiệm' ?>
            </td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>