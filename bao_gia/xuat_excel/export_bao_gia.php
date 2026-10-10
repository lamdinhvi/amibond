<?php
/**
 * FILE: export_comparison_excel.php
 * HỆ THỐNG AMIBOND - ĐỐI SOÁT GIÁ (PHIÊN BẢN TỔNG HỢP CHI PHÍ)
 * Logic: Giá mới = (Giá SX * Hệ số) + Các chi phí (VC, HH, BB, CL)
 */

require '../vendor/autoload.php';
require '../../config.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

try {
    $filter_nvbh = $_GET['nvbh'] ?? 'all';

    // 1. TRUY VẤN DỮ LIỆU
    $where_clause = "";
    $params = [];
    if ($filter_nvbh !== 'all') {
        $where_clause = " WHERE dmk.nvbh = ? ";
        $params[] = $filter_nvbh;
    }

    $sql = "SELECT 
                kh.ten_khach_hang,
                dmk.nvbh, 
                kh.ma_sp, 
                d.ma_thuong_mai,
                kh.gia_ban_cu, 
                kh.hoa_hong, 
                kh.gia_van_chuyen_cu, 
                kh.gia_bao_bi_cu, 
                kh.gia_chenh_lech_cu,
                n.ten_nhom,
                COALESCE(n.he_so_loi_nhuan, 1.2) as he_so_kh,
                COALESCE(q.gia_thanh_tong, d.gia_thanh_du_kien, 0) as gia_thanh_san_xuat
            FROM khach_hang_san_pham kh
            LEFT JOIN danh_muc_khach_hang dmk 
                ON kh.ten_khach_hang COLLATE utf8mb4_unicode_ci = dmk.ten_khach_hang COLLATE utf8mb4_unicode_ci
            LEFT JOIN danh_muc_nhom_khach n 
                ON dmk.id_nhom_kh = n.id
            LEFT JOIN danh_muc_san_pham_moi d 
                ON UPPER(TRIM(kh.ma_sp)) COLLATE utf8mb4_unicode_ci = UPPER(TRIM(d.ma_sp)) COLLATE utf8mb4_unicode_ci
            LEFT JOIN quan_ly_gia_thanh q 
                ON d.ma_sp COLLATE utf8mb4_unicode_ci = q.ma_sp COLLATE utf8mb4_unicode_ci
            $where_clause
            ORDER BY dmk.nvbh ASC, kh.ten_khach_hang ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Doi soat gia AMIBOND');

    // 2. CẤU TRÚC TIÊU ĐỀ
    $sheet->mergeCells('A1:A2'); $sheet->setCellValue('A1', 'Tên khách hàng');
    $sheet->mergeCells('B1:B2'); $sheet->setCellValue('B1', 'Nhóm KH');
    $sheet->mergeCells('C1:C2'); $sheet->setCellValue('C1', 'NVBH');
    $sheet->mergeCells('D1:D2'); $sheet->setCellValue('D1', 'Mã sản phẩm');
    $sheet->mergeCells('E1:E2'); $sheet->setCellValue('E1', 'Mã thương mại');
    $sheet->mergeCells('F1:F2'); $sheet->setCellValue('F1', 'Giá bán (HĐ)');
    
    $sheet->mergeCells('G1:J1'); $sheet->setCellValue('G1', 'CHI PHÍ CHI TIẾT');
    $sheet->setCellValue('G2', 'Hoa hồng');
    $sheet->setCellValue('H2', 'Vận chuyển');
    $sheet->setCellValue('I2', 'Bao bì');
    $sheet->setCellValue('J2', 'Chênh lệch');

    $sheet->mergeCells('K1:K2'); $sheet->setCellValue('K1', 'THỰC THU CŨ');
    $sheet->mergeCells('L1:L2'); $sheet->setCellValue('L1', 'GIÁ MỚI ĐỀ XUẤT');
    $sheet->mergeCells('M1:M2'); $sheet->setCellValue('M1', 'SO SÁNH (Mới-Cũ)');

    // 3. STYLE
    $headerStyle = [
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '2F5597']],
        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]
    ];
    $sheet->getStyle('A1:M2')->applyFromArray($headerStyle);
    $sheet->getStyle('G1:J2')->getFill()->getStartColor()->setRGB('ED7D31');

    // 4. ĐỔ DỮ LIỆU & TÍNH TOÁN
    $rowNum = 3;
    foreach ($data as $row) {
        $gia_hd = (float)$row['gia_ban_cu'];
        $hh = (float)$row['hoa_hong'];
        $vc = (float)$row['gia_van_chuyen_cu'];
        $bb = (float)$row['gia_bao_bi_cu'];
        $cl = (float)$row['gia_chenh_lech_cu'];
        
        $he_so = (float)$row['he_so_kh'];
        $gia_sx = (float)$row['gia_thanh_san_xuat'];

        // Thực thu cũ = Giá hóa đơn - Tổng chi phí
        $thuc_thu_cu = $gia_hd - ($hh + $vc + $bb + $cl);
        
        // GIÁ MỚI = (Giá SX * Hệ số) + Các chi phí cộng thêm
        // Giúp Vũ tính được mức giá cần báo khách hàng để sau khi trừ chi phí vẫn giữ được lợi nhuận mong muốn
        $loi_nhuan_muc_tieu = $gia_sx * $he_so;
        $gia_moi_chua_lam_tron = $loi_nhuan_muc_tieu + $hh + $vc + $bb + $cl;
        $gia_moi = round($gia_moi_chua_lam_tron / 100) * 100;
        
        // So sánh giá bán mới so với giá bán hóa đơn cũ
        $so_sanh = $gia_moi - $gia_hd;

        $sheet->setCellValue('A' . $rowNum, $row['ten_khach_hang']);
        $sheet->setCellValue('B' . $rowNum, $row['ten_nhom']);
        $sheet->setCellValue('C' . $rowNum, $row['nvbh']);
        $sheet->setCellValue('D' . $rowNum, $row['ma_sp']);
        $sheet->setCellValue('E' . $rowNum, $row['ma_thuong_mai']);
        $sheet->setCellValue('F' . $rowNum, $gia_hd);
        $sheet->setCellValue('G' . $rowNum, $hh);
        $sheet->setCellValue('H' . $rowNum, $vc);
        $sheet->setCellValue('I' . $rowNum, $bb);
        $sheet->setCellValue('J' . $rowNum, $cl);
        $sheet->setCellValue('K' . $rowNum, $thuc_thu_cu);
        $sheet->setCellValue('L' . $rowNum, $gia_moi);
        $sheet->setCellValue('M' . $rowNum, $so_sanh);

        // Màu sắc cảnh báo cho cột so sánh
        if ($so_sanh > 0) {
            $sheet->getStyle('M' . $rowNum)->getFont()->getColor()->setRGB('FF0000'); // Đỏ nếu cần tăng giá
        } else {
            $sheet->getStyle('M' . $rowNum)->getFont()->getColor()->setRGB('00B050'); // Xanh nếu giá cũ vẫn cao hơn giá đề xuất
        }
        $rowNum++;
    }

    // 5. ĐỊNH DẠNG
    foreach (range('A', 'M') as $col) { $sheet->getColumnDimension($col)->setAutoSize(true); }
    $sheet->getStyle('F3:M' . ($rowNum - 1))->getNumberFormat()->setFormatCode('#,##0');
    $sheet->getStyle('A1:M' . ($rowNum - 1))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

    // 6. XUẤT FILE
    $suffix = ($filter_nvbh !== 'all') ? '_' . $filter_nvbh : '';
    $fileName = 'Doi_soat_gia_AMIBOND_V3_' . date('dmY') . '.xlsx';
    
    if (ob_get_length()) ob_end_clean();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="' . $fileName . '"');
    (new Xlsx($spreadsheet))->save('php://output');
    exit;

} catch (Exception $e) {
    die("Lỗi: " . $e->getMessage());
}