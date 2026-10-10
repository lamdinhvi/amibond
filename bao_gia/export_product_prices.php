<?php
/**
 * HỆ THỐNG AMIBOND - XUẤT BẢNG GIÁ TỪ QUẢN LÝ GIÁ THÀNH
 * Cập nhật: Thêm cột Hàng sẵn bán vào cuối cùng
 */
require 'vendor/autoload.php';
require '../config.php';

// 1. LẤY DANH SÁCH 4 NHÓM KHÁCH HÀNG ĐẦU TIÊN
$sqlGroups = "SELECT id, ten_nhom, he_so_loi_nhuan FROM danh_muc_nhom_khach ORDER BY id ASC LIMIT 4";
$groups = $pdo->query($sqlGroups)->fetchAll(PDO::FETCH_ASSOC);
$numGroups = count($groups);

// 2. TRUY VẤN DỮ LIỆU TỔNG HỢP
$sql = "SELECT 
            sp.ma_sp, 
            sp.ma_thuong_mai, 
            sp.ten_sp, 
            sp.gia_thanh_du_kien as gia_von_nl, 
            sp.ghi_chu as ghi_chu_sp,
            sp.hang_san_ban,
            gt.chi_phi_co_dinh,
            gt.chi_phi_canh_tranh,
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
        WHERE sp.hang_san_ban = 1
        ORDER BY sp.ma_sp ASC";

$products = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

// 3. CẤU HÌNH XUẤT FILE EXCEL
header('Content-Type: application/vnd.ms-excel; charset=utf-8');
header('Content-Disposition: attachment; filename=Bang_Gia_AMIBOND_' . date('d-m-Y') . '.xls');
echo '<meta http-equiv="content-type" content="application/plain; charset=UTF-8" />';
?>

<table border="1">
    <thead>
        <tr style="background-color: #003366; color: white; font-weight: bold; text-align: center;">
            <th rowspan="3" style="vertical-align: middle;">Mã SP</th>
            <th rowspan="3" style="vertical-align: middle;">Mã Thương Mại</th>
            <th rowspan="3" style="vertical-align: middle;">Tên Sản Phẩm</th>
            <th colspan="2" style="vertical-align: middle;">Thông Số Kỹ Thuật</th>
            <th rowspan="3" style="vertical-align: middle;">Ghi Chú</th>
            
            <th rowspan="3" style="background-color: #5D4037; vertical-align: middle;">Giá vốn NL</th>
            <th rowspan="3" style="background-color: #5D4037; vertical-align: middle;">CP Cố định</th>
            <th rowspan="3" style="background-color: #5D4037; vertical-align: middle;">CP Cạnh tranh</th>
            
            <th rowspan="3" style="background-color: #2E7D32; vertical-align: middle;">Giá Thành Tổng</th>
            
            <th colspan="<?= $numGroups ?>" style="background-color: #D35400; vertical-align: middle;">
                GIÁ BÁN (LÀM TRÒN HÀNG TRĂM)
            </th>
            <!-- Cột mới thêm vào header -->
            <th rowspan="3" style="vertical-align: middle; background-color: #7f8c8d;">Hàng sẵn bán</th>
        </tr>
        <tr style="background-color: #f2f2f2; font-weight: bold; text-align: center;">
            <th rowspan="2" style="background-color: #003366; color: white;">H.Lượng Rắn (%)</th>
            <th rowspan="2" style="background-color: #003366; color: white;">Độ Nhớt (cps)</th>
            <?php foreach ($groups as $g): ?>
                <th style="background-color: #E65100; color: white;"><?= htmlspecialchars($g['ten_nhom']) ?></th>
            <?php endforeach; ?>
        </tr>
        <tr style="background-color: #f2f2f2; font-weight: bold; text-align: center;">
            <?php foreach ($groups as $g): ?>
                <th style="font-size: 10px; color: #555;">x<?= number_format($g['he_so_loi_nhuan'], 2) ?></th>
            <?php endforeach; ?>
        </tr>
    </thead>
    
    <tbody>
        <?php foreach ($products as $p): ?>
        <tr>
            <td style="vnd.ms-excel.numberformat:@"><?= htmlspecialchars($p['ma_sp']) ?></td>
            <td style="vnd.ms-excel.numberformat:@; font-weight: bold; color: #0d6efd;">
                <?= htmlspecialchars($p['ma_thuong_mai'] ?? '-') ?>
            </td>
            <td><?= htmlspecialchars($p['ten_sp']) ?></td>
            <td align="center"><?= htmlspecialchars($p['ham_luong_ran_muc_tieu'] ?? '-') ?></td>
            <td align="center"><?= htmlspecialchars($p['do_nhot_muc_tieu'] ?? '-') ?></td>
            <td style="font-size: 11px; color: #666;"><?= htmlspecialchars($p['ghi_chu_sp'] ?? '') ?></td>
            
            <td align="right" style="vnd.ms-excel.numberformat:#,##0; background-color: #EFEBE9;">
                <?= (float)($p['gia_von_nl'] ?? 0) ?>
            </td>
            <td align="right" style="vnd.ms-excel.numberformat:#,##0; background-color: #EFEBE9;">
                <?= (float)($p['chi_phi_co_dinh'] ?? 0) ?>
            </td>
            <td align="right" style="vnd.ms-excel.numberformat:#,##0; background-color: #EFEBE9;">
                <?= (float)($p['chi_phi_canh_tranh'] ?? 0) ?>
            </td>

            <td align="right" style="vnd.ms-excel.numberformat:#,##0; background-color: #F1F8E9; font-weight: bold;">
                <?= (float)($p['gia_thanh_tong'] ?? 0) ?>
            </td>

            <?php foreach ($groups as $g): 
                $gia_goc = (float)($p['gia_thanh_tong'] ?? 0);
                $gia_ban_raw = $gia_goc * (float)$g['he_so_loi_nhuan'];
                $gia_ban_final = round($gia_ban_raw / 100) * 100; 
            ?>
                <td align="right" style="font-weight: bold; color: #E65100; vnd.ms-excel.numberformat:#,##0">
                    <?= $gia_ban_final ?>
                </td>
            <?php endforeach; ?>

            <!-- Hiển thị giá trị cột Hàng sẵn bán ở cuối dòng -->
            <td align="center fw-bold">
                <?= ($p['hang_san_ban'] == 1) ? 'Yes' : 'No' ?>
            </td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>