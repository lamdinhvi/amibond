<?php
/**
 * AMIBOND ERP - Smart API
 * FILE: api_get_customer_items.php
 * PHÂN HỆ: Thương mại - Báo giá thông minh (Bản V6.5 - Đồng bộ Thu Hồi Bao Bì, Người Lập & Ghi Chú)
 * KHẮC PHỤC: Bổ sung lấy cột thu_hoi_bb từ CSDL để đồng bộ chính xác trạng thái checkbox Thu hồi bao bì.
 */

ini_set('display_errors', 0);
error_reporting(0);

require '../config.php';
header('Content-Type: application/json; charset=utf-8');

$ma_kh = $_GET['ma_kh'] ?? '';

if (empty($ma_kh)) {
    echo json_encode([
        'nguoi_lap' => '',
        'items'     => []
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    // 1. LẤY THÔNG TIN NGƯỜI LẬP / NGƯỜI LIÊN HỆ GẦN NHẤT TỪ BẢNG LỊCH SỬ BÁO GIÁ
    $stmt_user = $pdo->prepare("SELECT nguoi_lap 
                                FROM lich_su_bao_gia 
                                WHERE ma_kh = ? AND nguoi_lap IS NOT NULL AND TRIM(nguoi_lap) != '' 
                                ORDER BY id DESC LIMIT 1");
    $stmt_user->execute([$ma_kh]);
    $saved_nguoi_lap = $stmt_user->fetchColumn() ?: '';

    // 2. TRUY VẤN LẤY DANH SÁCH SẢN PHẨM HỒ SƠ GIÁ CỦA KHÁCH HÀNG (ĐÃ BỔ SUNG CỘT kh.thu_hoi_bb)
    $sql = "SELECT 
                kh.id,
                kh.ma_kh,
                kh.ma_sp,
                kh.ma_ban,
                kh.quy_cach,
                kh.thu_hoi_bb,
                kh.ghi_chu_cu,
                
                CAST(kh.gia_ban_cu AS FLOAT) as gia_ban_cu, 
                CAST(kh.gia_bao_bi_cu AS FLOAT) as gia_bao_bi_cu, 
                CAST(kh.gia_van_chuyen_cu AS FLOAT) as gia_van_chuyen_cu, 
                CAST(kh.hoa_hong AS FLOAT) as hoa_hong, 
                CAST(kh.gia_chenh_lech_cu AS FLOAT) as gia_chenh_lech_cu,
                CAST(kh.chi_phi_khac AS FLOAT) as chi_phi_khac,
                
                CAST(qgt.gia_thanh_tong AS FLOAT) as gia_thanh_tong,
                
                -- Tính toán giá vốn hiện tại từ công thức mới nhất
                (SELECT 
                    SUM(t1.thanh_tien) / NULLIF(SUM(t1.ti_le_phan_tram) / 100, 0)
                 FROM cong_thuc_san_pham t1
                 WHERE TRIM(t1.ma_sp) = TRIM(kh.ma_sp) 
                 AND t1.phien_ban = (
                    SELECT MAX(phien_ban) 
                    FROM cong_thuc_san_pham 
                    WHERE TRIM(ma_sp) = TRIM(kh.ma_sp)
                 )
                ) AS gia_von_sandbox
                
            FROM khach_hang_san_pham kh
            LEFT JOIN quan_ly_gia_thanh qgt ON TRIM(kh.ma_sp) = TRIM(qgt.ma_sp)
            WHERE kh.ma_kh = ?";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$ma_kh]);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($items as &$item) {
        // Giá vốn hiện tại: Ưu tiên tính từ công thức, nếu không có lấy giá dự phòng
        $item['gia_von_hien_tai'] = (float)($item['gia_von_sandbox'] ?? 0);
        
        if ($item['gia_von_hien_tai'] <= 0) {
            $stmt_backup = $pdo->prepare("SELECT gia_thanh_du_kien FROM danh_muc_san_pham_moi WHERE TRIM(ma_sp) = TRIM(?)");
            $stmt_backup->execute([$item['ma_sp']]);
            $item['gia_von_hien_tai'] = (float)$stmt_backup->fetchColumn();
        }

        // Giá thành tổng: Lấy từ bảng quan_ly_gia_thanh, nếu chưa chốt thì lấy tạm giá vốn
        $item['gia_thanh_tong'] = (float)($item['gia_thanh_tong'] ?? $item['gia_von_hien_tai']);

        // Ép kiểu để JS xử lý chính xác các trường số
        $item['gia_ban_cu']        = (float)$item['gia_ban_cu'];
        $item['gia_bao_bi_cu']     = (float)$item['gia_bao_bi_cu'];
        $item['gia_van_chuyen_cu'] = (float)$item['gia_van_chuyen_cu'];
        $item['hoa_hong']          = (float)$item['hoa_hong'];
        $item['gia_chenh_lech_cu'] = (float)$item['gia_chenh_lech_cu'];
        $item['chi_phi_khac']      = (float)$item['chi_phi_khac'];
        $item['thu_hoi_bb']        = (int)($item['thu_hoi_bb'] ?? 0);
        
        // Làm sạch dữ liệu chuỗi để JS không bị lỗi undefined
        $item['quy_cach']          = trim($item['quy_cach'] ?? '');
        $item['ghi_chu_cu']        = trim($item['ghi_chu_cu'] ?? '');
        
        $item['status'] = ($item['gia_thanh_tong'] > 0) ? 'READY' : 'NO_COST_DATA';
    }

    // Trả về JSON bao gồm tên người lập đã lưu và mảng danh sách sản phẩm
    echo json_encode([
        'nguoi_lap' => $saved_nguoi_lap,
        'items'     => $items
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false, 
        'message' => 'Lỗi hệ thống API: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}