<?php
/**
 * AMIBOND ERP - SCRIPT GHI SỔ & CẤT HÀNG LOẠT (Đã khớp chính xác cấu trúc bảng nhat_ky_xuat_kho)
 * File: dong_bo_tat_ca.php
 */
require_once '../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }

echo "<h3>Đang tiến hành đồng bộ và cất toàn bộ phiếu xuất kho vào sổ công nợ...</h3><hr>";

try {
    // 1. Kiểm tra bảng nhat_ky_xuat_kho
    $chk_table = $pdo->query("SHOW TABLES LIKE 'nhat_ky_xuat_kho'")->fetchColumn();
    if (!$chk_table) {
        die("<b style='color:red;'>Lỗi: Không tìm thấy bảng nhat_ky_xuat_kho trong cơ sở dữ liệu!</b>");
    }

    // 2. Xóa dữ liệu cũ sinh từ xuất kho trong sổ công nợ để nạp lại sạch sẽ
    try {
        $pdo->exec("DELETE FROM so_chi_tiet_cong_no WHERE loai_doi_tuong = 'KH' AND (dien_giai LIKE '%Xuất hàng%' OR dien_giai LIKE '%bán hàng%')");
    } catch (Exception $exDel) {}

    // 3. Kiểm tra cấu trúc bảng so_chi_tiet_cong_no để chèn linh hoạt
    $cols_cong_no = $pdo->query("SHOW COLUMNS FROM so_chi_tiet_cong_no")->fetchAll(PDO::FETCH_COLUMN);
    $has_tk_no = in_array('tk_no', $cols_cong_no);
    $has_tk_co = in_array('tk_co', $cols_cong_no);

    $insert_fields = "ngay_hach_toan, ngay_chung_tu, so_chung_tu, so_hoa_don, ma_doi_tuong, ten_doi_tuong, dien_giai, ps_no, ps_co, loai_doi_tuong";
    
    // Khớp chính xác tên cột từ bảng nhat_ky_xuat_kho của bạn:
    // - ma_phieu -> so_chung_tu
    // - ngay_xuat -> ngày chứng từ / ngày hạch toán
    // - khach_hang -> mã đối tượng (ma_doi_tuong) và tên đối tượng
    // - thanh_tien -> ps_no
    $select_fields = "
        COALESCE(ngay_xuat, CURRENT_DATE),
        COALESCE(ngay_xuat, CURRENT_DATE),
        ma_phieu,
        COALESCE(NULLIF(TRIM(so_hoa_don), ''), '-'),
        khach_hang,
        khach_hang,
        COALESCE(NULLIF(TRIM(ghi_chu), ''), 'Xuất hàng bán thương mại'),
        COALESCE(thanh_tien, tong_tien_co_vat, 0),
        0,
        'KH'
    ";

    if ($has_tk_no) {
        $insert_fields .= ", tk_no";
        $select_fields .= ", '131'";
    }
    if ($has_tk_co) {
        $insert_fields .= ", tk_co";
        $select_fields .= ", '5111'";
    }

    $sql_bulk = "INSERT INTO so_chi_tiet_cong_no ({$insert_fields})
                 SELECT {$select_fields}
                 FROM nhat_ky_xuat_kho 
                 WHERE khach_hang IS NOT NULL AND khach_hang != ''";

    $affectedRows = $pdo->exec($sql_bulk);

    echo "<p style='color:green; font-size:15px; font-weight:bold;'>✔ Đã đồng bộ và cất thành công <b>{$affectedRows}</b> chứng từ xuất kho vào sổ công nợ chi tiết!</p>";
    echo "<br><a href='danh_sach_no.php' style='padding: 10px 18px; background: #003366; color: #fff; text-decoration: none; border-radius: 4px; font-weight: bold;'>⬅ Quay lại trang Danh sách công nợ</a>";

} catch (Exception $e) {
    echo "<p style='color:red; font-weight:bold;'>Lỗi thực thi: " . $e->getMessage() . "</p>";
}
?>