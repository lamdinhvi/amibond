<?php
/**
 * HỆ THỐNG AMIBOND - API TRA CỨU PHÂN PHỐI SẢN PHẨM (V3.0 - ĐỒNG BỘ CÔNG THỨC TÍCH HỢP)
 * Trang: api_get_product_customers.php
 * Nhiệm vụ: Trích xuất đơn giá hiện hành (gia_dang_ban), các phụ phí mẻ gần nhất, 
 * giá thành tổng đã chốt nền và hệ số barem nhóm khách hàng để Front-end tính toán.
 */
require '../config.php';
header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['user_id'])) {
    echo json_encode(["error" => "Chưa đăng nhập hệ thống!"]);
    exit;
}

$ma_sp = isset($_GET['ma_sp']) ? trim($_GET['ma_sp']) : '';

if (empty($ma_sp)) {
    echo json_encode([]);
    exit;
}

try {
    /**
     * LUỒNG TRUY VẤN LIÊN THÔNG TOÀN DIỆN:
     * - LEFT JOIN sang bảng quan_ly_gia_thanh để lấy giá thành nền chốt chính thức (gia_thanh_tong_da_chot).
     * - LEFT JOIN sang danh_muc_khach_hang & danh_muc_nhom_khach để bốc hệ số lợi nhuận nhóm (he_so_loi_nhuan).
     */
    $sql = "SELECT 
                h.ma_kh,
                h.ten_khach_hang,
                h.nvbh,
                IFNULL(h.ma_ban, '') as ma_ban,
                IFNULL(h.quy_cach, '') as quy_cach,
                
                -- 1. GIÁ ĐANG BÁN THỰC TẾ NGOÀI THỊ TRƯỜNG: Bốc từ mẻ lịch sử mới nhất (Fallback về gia_ban_cu gốc)
                IFNULL((
                    SELECT l.gia_moi_cuoi_cung 
                    FROM lich_su_bao_gia_chi_tiet l
                    INNER JOIN lich_su_bao_gia p ON l.id_bao_gia = p.id
                    WHERE p.ma_kh = h.ma_kh AND l.ma_sp = h.ma_sp 
                    ORDER BY l.id DESC 
                    LIMIT 1
                ), h.gia_ban_cu) as gia_dang_ban,

                -- 2. BÓC TÁCH CÁC PHỤ PHÍ THEO LẦN BÁO GIÁ GẦN NHẤT (MISA Standard Fallback)
                IFNULL((SELECT l.bao_bi_moi FROM lich_su_bao_gia_chi_tiet l INNER JOIN lich_su_bao_gia p ON l.id_bao_gia = p.id WHERE p.ma_kh = h.ma_kh AND l.ma_sp = h.ma_sp ORDER BY l.id DESC LIMIT 1), IFNULL(h.gia_bao_bi_cu, 0)) as chi_phi_bao_bi,
                IFNULL((SELECT l.van_chuyen_moi FROM lich_su_bao_gia_chi_tiet l INNER JOIN lich_su_bao_gia p ON l.id_bao_gia = p.id WHERE p.ma_kh = h.ma_kh AND l.ma_sp = h.ma_sp ORDER BY l.id DESC LIMIT 1), IFNULL(h.gia_van_chuyen_cu, 0)) as chi_phi_van_chuyen,
                IFNULL((SELECT l.hoa_hong_moi FROM lich_su_bao_gia_chi_tiet l INNER JOIN lich_su_bao_gia p ON l.id_bao_gia = p.id WHERE p.ma_kh = h.ma_kh AND l.ma_sp = h.ma_sp ORDER BY l.id DESC LIMIT 1), IFNULL(h.hoa_hong, 0)) as hoa_hong,
                IFNULL((SELECT l.khac_moi FROM lich_su_bao_gia_chi_tiet l INNER JOIN lich_su_bao_gia p ON l.id_bao_gia = p.id WHERE p.ma_kh = h.ma_kh AND l.ma_sp = h.ma_sp ORDER BY l.id DESC LIMIT 1), IFNULL(h.chi_phi_khac, 0)) as chi_phi_khac,
                IFNULL((SELECT l.chenh_lech_moi FROM lich_su_bao_gia_chi_tiet l INNER JOIN lich_su_bao_gia p ON l.id_bao_gia = p.id WHERE p.ma_kh = h.ma_kh AND l.ma_sp = h.ma_sp ORDER BY l.id DESC LIMIT 1), IFNULL(h.gia_chenh_lech_cu, 0)) as bien_cl,

                -- 3. GIÁ THÀNH TỔNG ĐÃ CHỐT NỀN CỦA NHÀ MÁY
                IFNULL(q.gia_thanh_tong_da_chot, IFNULL(q.gia_thanh_tong, 0)) as gia_thanh_chot,

                -- 4. HỆ SỐ BIÊN LỢI NHUẬN NHÓM ĐỐI TÁC THƯƠNG MẠI
                IFNULL(nk.he_so_loi_nhuan, 1.20) as he_so_nhom

            FROM khach_hang_san_pham h
            LEFT JOIN quan_ly_gia_thanh q ON h.ma_sp = q.ma_sp
            LEFT JOIN danh_muc_khach_hang k ON h.ma_kh = k.ma_kh
            LEFT JOIN danh_muc_nhom_khach nk ON k.id_nhom_kh = nk.id
            WHERE h.ma_sp = ?
            ORDER BY h.id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$ma_sp]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode($results, JSON_NUMERIC_CHECK | JSON_UNESCAPED_UNICODE);

} catch (PDOException $e) {
    echo json_encode([
        "sql_error" => true,
        "message" => "Lỗi cấu trúc SQL thực tế: " . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
    exit;
}