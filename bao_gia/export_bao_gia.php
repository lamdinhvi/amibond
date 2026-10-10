<?php
/**
 * FILE: export_comparison_excel.php
 * HỆ THỐNG AMIBOND - ĐỐI SOÁT GIÁ (Thêm cột NVBH)
 */

require 'vendor/autoload.php';
require '../config.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

try {
    // 1. TRUY VẤN DỮ LIỆU - Thêm trường nv_ban_hang
    $sql = "SELECT 
                kh.ten_khach_hang,
                dmk.nvbh, 
                kh.ma_sp, 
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
            ORDER BY dmk.nvbh ASC, kh.ten_khach_hang ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Doi soat gia AMIBOND');

    // 2. TẠO CẤU TRÚC TIÊU ĐỀ TẦNG (Dòng 1 và Dòng 2)
    // Dịch chuyển các cột từ C trở đi để nhường chỗ cho NVBH ở cột C
    
    $sheet->mergeCells('A1:A2'); $sheet->setCellValue('A1', 'Tên khách hàng');
    $sheet->mergeCells('B1:B2'); $sheet->setCellValue('B1', 'Nhóm KH');
    $sheet->mergeCells('C1:C2'); $sheet->setCellValue('C1', 'NVBH'); // CỘT MỚI
    $sheet->mergeCells('D1:D2'); $sheet->setCellValue('D1', 'Mã SP');
    $sheet->mergeCells('E1:E2'); $sheet->setCellValue('E1', 'Giá đang bán');
    
    // GỘP Ô NGANG CHO NHÓM CHI PHÍ (F -> I)
    $sheet->mergeCells('F1:I1');
    $sheet->setCellValue('F1', 'CHI PHÍ');
    
    // Tiêu đề con cho Chi phí
    $sheet->setCellValue('F2', 'HH');
    $sheet->setCellValue('G2', 'VC');
    $sheet->setCellValue('H2', 'BB');
    $sheet->setCellValue('I2', 'CL');

    // Các cột kết quả
    $sheet->mergeCells('J1:J2'); $sheet->setCellValue('J1', 'THỰC THU');
    $sheet->mergeCells('K1:K2'); $sheet->setCellValue('K1', 'GIÁ MỚI (Hệ số)');
    $sheet->mergeCells('L1:L2'); $sheet->setCellValue('L1', 'CHÊNH LỆCH');

    // 3. ĐỊNH DẠNG STYLE HEADER
    $headerStyle = [
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
        'alignment' => [
            'horizontal' => Alignment::HORIZONTAL_CENTER,
            'vertical' => Alignment::VERTICAL_CENTER,
        ],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0D6EFD']],
        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]
    ];
    
    $sheet->getStyle('A1:L2')->applyFromArray($headerStyle);
    $sheet->getStyle('F1:I2')->getFill()->getStartColor()->setRGB('E67E22'); // Màu cam Chi phí

    // 4. ĐỔ DỮ LIỆU
    $rowNum = 3;
    foreach ($data as $row) {
        $gia_cu = (float)$row['gia_ban_cu'];
        $hh = (float)$row['hoa_hong'];
        $vc = (float)$row['gia_van_chuyen_cu'];
        $bb = (float)$row['gia_bao_bi_cu'];
        $cl = (float)$row['gia_chenh_lech_cu'];
        $he_so = (float)$row['he_so_kh'];
        $gia_sx = (float)$row['gia_thanh_san_xuat'];

        // Công thức tính toán
        $thuc_thu = $gia_cu - ($hh + $vc + $bb + $cl);
        $gia_moi = round(($gia_sx * $he_so) / 100) * 100;
        $chenh_lech = $gia_moi - $thuc_thu;

        $sheet->setCellValue('A' . $rowNum, $row['ten_khach_hang']);
        $sheet->setCellValue('B' . $rowNum, $row['ten_nhom']);
        $sheet->setCellValue('C' . $rowNum, $row['nvbh']); // Đổ dữ liệu NVBH
        $sheet->setCellValue('D' . $rowNum, $row['ma_sp']);
        $sheet->setCellValue('E' . $rowNum, $gia_cu);
        $sheet->setCellValue('F' . $rowNum, $hh);
        $sheet->setCellValue('G' . $rowNum, $vc);
        $sheet->setCellValue('H' . $rowNum, $bb);
        $sheet->setCellValue('I' . $rowNum, $cl);
        $sheet->setCellValue('J' . $rowNum, $thuc_thu);
        $sheet->setCellValue('K' . $rowNum, $gia_moi);
        $sheet->setCellValue('L' . $rowNum, $chenh_lech);

        // Màu sắc cho cột chênh lệch (L)
        if ($chenh_lech < 0) {
            $sheet->getStyle('L' . $rowNum)->getFont()->getColor()->setRGB('FF0000');
        } else {
            $sheet->getStyle('L' . $rowNum)->getFont()->getColor()->setRGB('198754');
        }

        $rowNum++;
    }

    // 5. ĐỊNH DẠNG SỐ & TỰ GIÃN CỘT
    foreach (range('A', 'L') as $col) {
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }
    $sheet->getStyle('E3:L' . ($rowNum - 1))->getNumberFormat()->setFormatCode('#,##0');

    // 6. XUẤT FILE
    $fileName = 'Doi_soat_gia_AMIBOND_' . date('dmY') . '.xlsx';
    if (ob_get_length()) ob_end_clean();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="' . $fileName . '"');
    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;

} catch (Exception $e) {
    die("Lỗi: " . $e->getMessage());
}