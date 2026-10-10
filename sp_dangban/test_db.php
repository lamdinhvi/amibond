<?php
/**
 * HỆ THỐNG AMIBOND - API TRA CỨU PHÂN PHỐI SẢN PHẨM (V2.5 - KHỚP 100% DATA VẬT LÝ)
 * Trang: api_get_product_customers.php
 * Cập nhật: Khớp chuẩn xác khóa ngoại id_bao_gia và bóc tách phụ phí mới nhất từ bảng lịch sử chi tiết.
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
     * THUẬT TOÁN ĐỐI SOÁT LIÊN THÔNG TỐI ƯU KHÔNG JOIN PHẲNG:
     * - B bốc trực tiếp ma_kh, ten_khach_hang, nvbh từ master khach_hang_san_pham (h).
     * - Kết nối sang lịch sử chi tiết (l) qua trường 'id_bao_gia' liên thông đồng bộ sang bảng cha 'lich_su_bao_gia' (p).
     */
    $sql = "SELECT 
                h.ma_kh,
                h.ten_khach_hang,
                h.nvbh,
                IFNULL(h.ma_ban, '') as ma_ban,
                IFNULL(h.quy_cach, '') as quy_cach,
                IFNULL(h.gia_ban_cu, 0) as gia_ban_cu,
                
                -- BÓC TÁCH GIÁ MỚI CHỐT VÀ PHỤ PHÍ THEO LẦN BÁO GIÁ GẦN NHẤT
                IFNULL((
                    SELECT l.gia_moi_cuoi_cung 
                    FROM lich_su_bao_gia_chi_tiet l
                    INNER JOIN lich_su_bao_gia p ON l.id_bao_gia = p.id
                    WHERE p.ma_kh = h.ma_kh AND l.ma_sp = h.ma_sp 
                    ORDER BY l.id DESC 
                    LIMIT 1
                ), h.gia_ban_cu) as gia_ban_moi_nhat,

                IFNULL((
                    SELECT l.bao_bi_moi 
                    FROM lich_su_bao_gia_chi_tiet l
                    INNER JOIN lich_su_bao_gia p ON l.id_bao_gia = p.id
                    WHERE p.ma_kh = h.ma_kh AND l.ma_sp = h.ma_sp 
                    ORDER BY l.id DESC 
                    LIMIT 1
                ), IFNULL(h.chi_phi_bao_bi, 0)) as chi_phi_bao_bi,

                IFNULL((
                    SELECT l.van_chuyen_moi 
                    FROM lich_su_bao_gia_chi_tiet l
                    INNER JOIN lich_su_bao_gia p ON l.id_bao_gia = p.id
                    WHERE p.ma_kh = h.ma_kh AND l.ma_sp = h.ma_sp 
                    ORDER BY l.id DESC 
                    LIMIT 1
                ), IFNULL(h.chi_phi_van_chuyen, 0)) as chi_phi_van_chuyen,

                IFNULL((
                    SELECT l.hoa_hong_moi 
                    FROM lich_su_bao_gia_chi_tiet l
                    INNER JOIN lich_su_bao_gia p ON l.id_bao_gia = p.id
                    WHERE p.ma_kh = h.ma_kh AND l.ma_sp = h.ma_sp 
                    ORDER BY l.id DESC 
                    LIMIT 1
                ), IFNULL(h.hoa_hong, 0)) as hoa_hong,

                IFNULL((
                    SELECT l.khac_moi 
                    FROM lich_su_bao_gia_chi_tiet l
                    INNER JOIN lich_su_bao_gia p ON l.id_bao_gia = p.id
                    WHERE p.ma_kh = h.ma_kh AND l.ma_sp = h.ma_sp 
                    ORDER BY l.id DESC 
                    LIMIT 1
                ), IFNULL(h.chi_phi_khac, 0)) as chi_phi_khac

            FROM khach_hang_san_pham h
            WHERE h.ma_sp = ?
            ORDER BY gia_ban_moi_nhat DESC";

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