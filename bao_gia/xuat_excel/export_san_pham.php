<?php
/**
 * HỆ THỐNG AMIBOND - XUẤT EXCEL DANH MỤC THÔNG TIN SẢN PHẨM
 */
require '../../config.php';

// Kiểm tra quyền đăng nhập nếu cần
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../login.php");
    exit;
}

// 1. TRUY VẤN DỮ LIỆU SẢN PHẨM & THÔNG SỐ KỸ THUẬT MỚI NHẤT
$sql = "SELECT 
            sp.ma_sp, 
            sp.ma_thuong_mai, 
            sp.ten_sp, 
            sp.ung_dung,
            sp.gia_thanh_du_kien, 
            sp.ghi_chu,
            sp.hang_san_ban,
            ct.do_nhot_muc_tieu,
            ct.ham_luong_ran_muc_tieu
        FROM danh_muc_san_pham_moi sp
        LEFT JOIN (
            SELECT c1.ma_sp, c1.do_nhot_muc_tieu, c1.ham_luong_ran_muc_tieu
            FROM cong_thuc_san_pham c1
            WHERE c1.id = (SELECT MAX(id) FROM cong_thuc_san_pham c2 WHERE c2.ma_sp = c1.ma_sp)
        ) ct ON sp.ma_sp = ct.ma_sp
        ORDER BY sp.ma_sp ASC";

$products = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

// 2. CẤU HÌNH HEADER XUẤT FILE EXCEL (.xls định dạng bảng HTML)
header('Content-Type: application/vnd.ms-excel; charset=utf-8');
header('Content-Disposition: attachment; filename=Danh_Muc_Thong_Tin_San_Pham_' . date('d-m-Y') . '.xls');
echo '<meta http-equiv="content-type" content="application/plain; charset=UTF-8" />';
?>

<table border="1">
    <thead>
        <tr style="background-color: #003366; color: white; font-weight: bold; text-align: center;">
            <th style="vertical-align: middle;">STT</th>
            <th style="vertical-align: middle;">Mã Sản Phẩm</th>
            <th style="vertical-align: middle;">Mã Thương Mại</th>
            <th style="vertical-align: middle;">Tên Sản Phẩm</th>
            <th style="vertical-align: middle;">Ứng Dụng</th>
            <th style="vertical-align: middle;">H.Lượng Rắn (%)</th>
            <th style="vertical-align: middle;">Độ Nhớt (cps)</th>
            <th style="vertical-align: middle;">Giá Thành Dự Kiến (VNĐ)</th>
            <th style="vertical-align: middle;">Hàng Sẵn Bán</th>
            <th style="vertical-align: middle;">Ghi Chú</th>
        </tr>
    </thead>
    <tbody>
        <?php if (!empty($products)): ?>
            <?php foreach ($products as $index => $p): ?>
            <tr>
                <td align="center"><?= $index + 1 ?></td>
                <td style="vnd.ms-excel.numberformat:@; font-weight: bold;"><?= htmlspecialchars($p['ma_sp']) ?></td>
                <td style="vnd.ms-excel.numberformat:@; font-weight: bold; color: #0d6efd;">
                    <?= htmlspecialchars($p['ma_thuong_mai'] ?? '-') ?>
                </td>
                <td><?= htmlspecialchars($p['ten_sp']) ?></td>
                <td><?= htmlspecialchars($p['ung_dung'] ?? '') ?></td>
                <td align="center"><?= htmlspecialchars($p['ham_luong_ran_muc_tieu'] ?? '-') ?></td>
                <td align="center"><?= htmlspecialchars($p['do_nhot_muc_tieu'] ?? '-') ?></td>
                <td align="right" style="vnd.ms-excel.numberformat:#,##0;">
                    <?= (float)($p['gia_thanh_du_kien'] ?? 0) ?>
                </td>
                <td align="center" style="font-weight: bold;">
                    <?= ($p['hang_san_ban'] == 1) ? 'Yes' : 'No' ?>
                </td>
                <td style="font-size: 11px; color: #666;"><?= htmlspecialchars($p['ghi_chu'] ?? '') ?></td>
            </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr>
                <td colspan="10" align="center">Không có dữ liệu sản phẩm nào trong hệ thống.</td>
            </tr>
        <?php endif; ?>
    </tbody>
</table>