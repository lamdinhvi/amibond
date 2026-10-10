<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND ERP
 * Trang: API Xuất Dữ Liệu Giá Đang Bán Của Khách Hàng Ra Excel
 */
require 'vendor/autoload.php';
require '../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

// --- KIỂM TRA ĐĂNG NHẬP ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// Gọi thư viện PhpSpreadsheet (Cần cài đặt qua composer trước đó)
// Nếu dùng autoload của composer: require '../vendor/autoload.php';
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

try {
    // 1. TRUY VẤN DỮ LIỆU TỪ BẢNG KHACH_HANG_SAN_PHAM
    $sql = "SELECT 
                ma_kh, 
                ten_khach_hang, 
                ma_sp, 
                ma_ban, 
                quy_cach, 
                COALESCE(gia_ban_cu, 0) AS gia_ban_cu, 
                COALESCE(gia_bao_bi_cu, 0) AS gia_bao_bi_cu, 
                COALESCE(gia_van_chuyen_cu, 0) AS gia_van_chuyen_cu, 
                COALESCE(hoa_hong, 0) AS hoa_hong, 
                COALESCE(gia_chenh_lech_cu, 0) AS gia_chenh_lech_cu, 
                COALESCE(chi_phi_khac, 0) AS chi_phi_khac,
                ghi_chu_cu,
                ngay_cap_nhat
            FROM khach_hang_san_pham
            ORDER BY ma_kh ASC, ma_sp ASC";
            
    $stmt = $pdo->query($sql);
    $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 2. KHỞI TẠO ĐỐI TƯỢNG SPREADSHEET
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Gia_Dang_Ban_KH');

    // 3. THIẾT KẾ TIÊU ĐỀ BẢNG DỮ LIỆU
    $sheet->setCellValue('A1', 'BẢNG THỐNG KÊ CHI TIẾT GIÁ ĐANG BÁN CHO KHÁCH HÀNG');
    $sheet->mergeCells('A1:M1');
    $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
    $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    $sheet->setCellValue('A2', 'Ngày xuất dữ liệu: ' . date('d/m/Y H:i'));
    $sheet->mergeCells('A2:M2');
    $sheet->getStyle('A2')->getFont()->setItalic(true);
    $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    // 4. THIẾT LẬP CỘT TIÊU ĐỀ (HEADERS)
    $headers = [
        'A3' => 'Mã KH',
        'B3' => 'Tên Khách Hàng',
        'C3' => 'Mã Sản Phẩm',
        'D3' => 'Mã Bán (Thương Mại)',
        'E3' => 'Quy Cách Đóng Gói',
        'F3' => 'Giá Đang Bán (đ/kg)',
        'G3' => 'Giá Bao Bì (đ/kg)',
        'H3' => 'Giá Vận Chuyển (đ/kg)',
        'I3' => 'Hoa Hồng (đ/kg)',
        'J3' => 'Biên Chênh Lệch (đ/kg)',
        'K3' => 'Chi Phí Khác (đ/kg)',
        'L3' => 'Ghi Chú Hồ Sơ',
        'M3' => 'Ngày Cập Nhật'
    ];

    foreach ($headers as $cell => $text) {
        $sheet->setCellValue($cell, $text);
    }

    // Style cho Header
    $headerStyle = [
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E293B']],
        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]
    ];
    $sheet->getStyle('A3:M3')->applyFromArray($headerStyle);
    $sheet->getRowDimension('3')->setRowHeight(28);

    // 5. ĐỔ DỮ LIỆU VÀO CÁC DÒNG
    $rowIdx = 4;
    foreach ($data as $row) {
        $sheet->setCellValue('A' . $rowIdx, $row['ma_kh']);
        $sheet->setCellValue('B' . $rowIdx, $row['ten_khach_hang']);
        $sheet->setCellValue('C' . $rowIdx, $row['ma_sp']);
        $sheet->setCellValue('D' . $rowIdx, $row['ma_ban']);
        $sheet->setCellValue('E' . $rowIdx, $row['quy_cach']);
        
        // Kiểu dữ liệu số tài chính
        $sheet->setCellValue('F' . $rowIdx, $row['gia_ban_cu']);
        $sheet->setCellValue('G' . $rowIdx, $row['gia_bao_bi_cu']);
        $sheet->setCellValue('H' . $rowIdx, $row['gia_van_chuyen_cu']);
        $sheet->setCellValue('I' . $rowIdx, $row['hoa_hong']);
        $sheet->setCellValue('J' . $rowIdx, $row['gia_chenh_lech_cu']);
        $sheet->setCellValue('K' . $rowIdx, $row['chi_phi_khac']);
        
        $sheet->setCellValue('L' . $rowIdx, $row['ghi_chu_cu']);
        $sheet->setCellValue('M' . $rowIdx, !empty($row['ngay_cap_nhat']) ? date('d/m/Y', strtotime($row['ngay_cap_nhat'])) : '');

        // Định dạng hiển thị tiền tệ VNĐ cho các cột số từ F đến K
        $sheet->getStyle("F{$rowIdx}:K{$rowIdx}")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle("A{$rowIdx}:A{$rowIdx}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("C{$rowIdx}:E{$rowIdx}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("M{$rowIdx}:M{$rowIdx}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // Tạo đường kẻ mảnh giữa các ô
        $sheet->getStyle("A{$rowIdx}:M{$rowIdx}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        
        $rowIdx++;
    }

    // Tự động căn chiều rộng cột (Auto-fit width)
    foreach (range('A', 'M') as $col) {
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }

    // 6. CẤU HÌNH HEADERS ĐỂ TRÌNH DUYỆT TỰ TẢI XUỐNG FILE EXCEL
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="Bang_Gia_Khach_Hang_' . date('Ymd_His') . '.xlsx"');
    header('Cache-Control: max-age=0');

    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;

} catch (Exception $e) {
    die("Lỗi hệ thống khi trích xuất Excel: " . $e->getMessage());
}