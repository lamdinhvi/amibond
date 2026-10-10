<?php
/**
 * AMIBOND ERP - API Tra Cứu Lịch Sử Thu Tiền / Thanh Toán (Đồng bộ FIFO Chuẩn MISA)
 * File: api_lay_lich_su_thu.php
 */

require_once '../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

while (ob_get_level()) { ob_end_clean(); }
header('Content-Type: application/json; charset=utf-8');

try {
    if (!isset($pdo)) {
        throw new Exception("Không kết nối được Cơ sở dữ liệu!");
    }

    $searchKey = trim($_GET['so_chung_tu_goc'] ?? $_GET['so_phieu'] ?? $_GET['so_hoa_don'] ?? $_GET['ma_phieu'] ?? '');

    if (empty($searchKey)) {
        throw new Exception("Không nhận được mã chứng từ hoặc số hóa đơn để tra cứu!");
    }

    $cleanKey = ltrim($searchKey, '0');
    if (empty($cleanKey)) $cleanKey = $searchKey;

    // 1. TÌM BẢN GHI ĐÍCH DANH TRƯỚC
    $sql_direct = "SELECT DISTINCT
                    nk.id AS nk_id,
                    nk.ngay_hach_toan,
                    nk.so_chung_tu AS so_phieu_thu,
                    nk.tk_ngan_hang,
                    ct.dien_giai,
                    ct.so_tien,
                    ct.so_chung_tu_goc
                FROM so_nhat_ky_ngan_hang_chi_tiet ct
                INNER JOIN so_nhat_ky_ngan_hang nk ON ct.chung_tu_id = nk.id
                WHERE (
                        TRIM(LOWER(ct.so_chung_tu_goc)) = LOWER(:key1)
                        OR TRIM(LOWER(ct.so_chung_tu_goc)) = LOWER(:cleanKey1)
                        OR TRIM(LOWER(nk.so_hoa_don)) = LOWER(:key2)
                        OR TRIM(LOWER(nk.so_hoa_don)) = LOWER(:cleanKey2)
                        OR TRIM(LOWER(nk.so_chung_tu)) = LOWER(:key3)
                      )
                  AND (ct.tk_co = '131' OR nk.loai_chung_tu = 'THU_TIEN')
                ORDER BY nk.ngay_hach_toan ASC, nk.id ASC";

    $stmt_dir = $pdo->prepare($sql_direct);
    $stmt_dir->execute([
        ':key1'      => $searchKey,
        ':cleanKey1' => $cleanKey,
        ':key2'      => $searchKey,
        ':cleanKey2' => $cleanKey,
        ':key3'      => $searchKey
    ]);

    $rows = $stmt_dir->fetchAll(PDO::FETCH_ASSOC) ?: [];

    // 2. NẾU KHÔNG CÓ BẢN GHI ĐÍCH DANH -> MÔ PHỎNG THUẬT TOÁN FIFO TOÀN BỘ CÔNG NỢ KHÁCH HÀNG
    if (empty($rows)) {
        // Lấy mã khách hàng của chứng từ cần tra cứu
        $stmt_kh = $pdo->prepare("SELECT ma_doi_tuong, ten_doi_tuong 
                                  FROM so_chi_tiet_cong_no 
                                  WHERE so_chung_tu = :scd OR so_hoa_don = :shd 
                                  LIMIT 1");
        $stmt_kh->execute([':scd' => $searchKey, ':shd' => $searchKey]);
        $info_kh = $stmt_kh->fetch(PDO::FETCH_ASSOC);

        if ($info_kh) {
            $ma_kh  = $info_kh['ma_doi_tuong'];
            $ten_kh = $info_kh['ten_doi_tuong'];

            // A. Lấy tất cả các chứng từ NỢ của khách (xắp xếp theo ngày tăng dần)
            $sql_no = "SELECT 
                        so_chung_tu,
                        COALESCE(NULLIF(TRIM(so_hoa_don), ''), '-') AS so_hoa_don,
                        MIN(COALESCE(ngay_hach_toan, ngay_chung_tu)) AS ngay_ps,
                        SUM(ps_no) AS ps_no
                       FROM so_chi_tiet_cong_no 
                       WHERE (CONVERT(TRIM(ma_doi_tuong) USING utf8mb4) = CONVERT(TRIM(:kh1) USING utf8mb4)
                              OR CONVERT(TRIM(ten_doi_tuong) USING utf8mb4) = CONVERT(TRIM(:kh2) USING utf8mb4))
                         AND ps_no > 0 AND loai_doi_tuong = 'KH'
                       GROUP BY so_chung_tu, COALESCE(NULLIF(TRIM(so_hoa_don), ''), '-')
                       ORDER BY ngay_ps ASC, min(id) ASC";
            $stmt_no = $pdo->prepare($sql_no);
            $stmt_no->execute([':kh1' => $ma_kh, ':kh2' => $ten_kh]);
            $list_no = $stmt_no->fetchAll(PDO::FETCH_ASSOC) ?: [];

            // B. Lấy tất cả các phiếu THU TIỀN của khách
            $sql_co = "SELECT 
                        ct.id,
                        ct.so_chung_tu,
                        ct.so_hoa_don,
                        ct.dien_giai,
                        ct.ps_co,
                        ct.ngay_hach_toan,
                        ct_nk.so_chung_tu_goc
                       FROM so_chi_tiet_cong_no ct
                       LEFT JOIN so_nhat_ky_ngan_hang nk ON ct.so_chung_tu = nk.so_chung_tu
                       LEFT JOIN so_nhat_ky_ngan_hang_chi_tiet ct_nk ON nk.id = ct_nk.chung_tu_id
                       WHERE (CONVERT(TRIM(ct.ma_doi_tuong) USING utf8mb4) = CONVERT(TRIM(:kh1) USING utf8mb4)
                              OR CONVERT(TRIM(ct.ten_doi_tuong) USING utf8mb4) = CONVERT(TRIM(:kh2) USING utf8mb4))
                         AND ct.ps_co > 0 AND ct.loai_doi_tuong = 'KH'
                       ORDER BY ct.ngay_hach_toan ASC, ct.id ASC";
            $stmt_co = $pdo->prepare($sql_co);
            $stmt_co->execute([':kh1' => $ma_kh, ':kh2' => $ten_kh]);
            $list_co = $stmt_co->fetchAll(PDO::FETCH_ASSOC) ?: [];

            // C. Khởi tạo mảng mô phỏng dư nợ
            $inv_map = [];
            foreach ($list_no as $n) {
                $inv_map[] = [
                    'so_chung_tu' => $n['so_chung_tu'],
                    'so_hoa_don'  => $n['so_hoa_don'],
                    'ps_no'       => (float)$n['ps_no'],
                    'con_no'      => (float)$n['ps_no']
                ];
            }

            // D. Chạy mô phỏng cấn trừ FIFO
            $processed_ids = [];
            $unassigned_co = 0.0;

            foreach ($list_co as $co) {
                $amount = (float)$co['ps_co'];
                if ($amount <= 0) continue;

                $unique_key = $co['id'];
                if (isset($processed_ids[$unique_key])) continue;
                $processed_ids[$unique_key] = true;

                $target_hd   = trim($co['so_hoa_don'] ?? '');
                $target_ct   = trim($co['so_chung_tu'] ?? '');
                $target_goc  = trim($co['so_chung_tu_goc'] ?? '');
                $dien_giai   = trim($co['dien_giai'] ?? '');

                $matched = false;

                // 1. Cấn trừ ưu tiên theo chỉ định
                foreach ($inv_map as &$inv) {
                    if ($inv['con_no'] <= 0) continue;

                    $is_match = ($target_goc !== '' && $inv['so_chung_tu'] === $target_goc)
                             || ($target_hd !== '' && $target_hd !== '-' && $inv['so_hoa_don'] === $target_hd)
                             || ($target_ct !== '' && $target_ct !== '-' && $inv['so_chung_tu'] === $target_ct)
                             || (strpos($dien_giai, $inv['so_chung_tu']) !== false);

                    if ($is_match) {
                        $deduct = min($amount, $inv['con_no']);
                        $inv['con_no'] -= $deduct;
                        $amount        -= $deduct;

                        if ($inv['so_chung_tu'] === $searchKey || $inv['so_hoa_don'] === $searchKey) {
                            $rows[] = [
                                'ngay_hach_toan'  => $co['ngay_hach_toan'],
                                'so_phieu_thu'    => $co['so_chung_tu'],
                                'tk_ngan_hang'    => '1121',
                                'dien_giai'       => $co['dien_giai'] . " (Cấn trừ trực tiếp)",
                                'so_tien'         => $deduct,
                                'so_chung_tu_goc' => $inv['so_chung_tu']
                            ];
                        }
                        if ($amount <= 0) { $matched = true; break; }
                    }
                }
                unset($inv);

                if ($amount > 0) $unassigned_co += $amount;
            }

            // 2. Cấn trừ dư lượng FIFO (Tiền thu gộp/tiền chung)
            if ($unassigned_co > 0) {
                foreach ($inv_map as &$inv) {
                    if ($unassigned_co <= 0) break;
                    if ($inv['con_no'] <= 0) continue;

                    $deduct = min($unassigned_co, $inv['con_no']);
                    $inv['con_no']  -= $deduct;
                    $unassigned_co  -= $deduct;

                    if ($inv['so_chung_tu'] === $searchKey || $inv['so_hoa_don'] === $searchKey) {
                        $rows[] = [
                            'ngay_hach_toan'  => date('Y-m-d'),
                            'so_phieu_thu'    => 'CAN_TRU_FIFO',
                            'tk_ngan_hang'    => '1121',
                            'dien_giai'       => "Cấn trừ tự động từ khoản thu gộp công nợ",
                            'so_tien'         => $deduct,
                            'so_chung_tu_goc' => $inv['so_chung_tu']
                        ];
                    }
                }
                unset($inv);
            }
        }
    }

    // 3. XUẤT KẾT QUẢ JSON
    $tongDaThu = 0;
    $resultData = [];

    foreach ($rows as $r) {
        $st = (float)$r['so_tien'];
        $tongDaThu += $st;

        $resultData[] = [
            'ngay_hach_toan'  => date('d/m/Y', strtotime($r['ngay_hach_toan'])),
            'so_phieu_thu'    => $r['so_phieu_thu'],
            'tk_ngan_hang'    => !empty($r['tk_ngan_hang']) ? $r['tk_ngan_hang'] : '1121',
            'dien_giai'       => $r['dien_giai'],
            'so_tien'         => $st,
            'so_tien_format'  => number_format($st, 0, ',', '.') . ' đ',
            'so_chung_tu_goc' => $r['so_chung_tu_goc']
        ];
    }

    echo json_encode([
        'status'         => 'success',
        'query_key'      => $searchKey,
        'count'          => count($resultData),
        'tong_da_thu'    => $tongDaThu,
        'tong_da_thu_ft' => number_format($tongDaThu, 0, ',', '.') . ' đ',
        'data'           => $resultData
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    echo json_encode([
        'status' => 'error',
        'msg'    => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
exit;