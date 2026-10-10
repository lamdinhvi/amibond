<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Phân hệ: Kế Toán Quản Trị - XỬ LÝ ĐỒNG BỘ ĐỔ FILE EXCEL SO SÁNH GIÁ
 */
require '../../config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ngay_doi_chieu'])) {
    $ngay_doi_chieu = $_POST['ngay_doi_chieu'];
    
    // Cấu hình Header của trình duyệt để ép nhận diện file Excel tải về
    $filename = "AMIBOND_Gia_Vat_Tu_Doi_Chieu_" . date('Ymd', strtotime($ngay_doi_chieu)) . ".xls";
    header("Content-Type: application/vnd.ms-excel; charset=utf-8");
    header("Content-Disposition: attachment; filename=$filename");
    header("Expires: 0");
    header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
    header("Cache-Control: private", false);

    // 1. LẤY TOÀN BỘ DANH MỤC NGUYÊN LIỆU HIỆN CÓ
    $stmt_nl = $pdo->query("SELECT ma_nl, ten_nl, don_vi_tinh FROM nguyen_lieu ORDER BY ma_nl ASC");
    $list_nl = $stmt_nl->fetchAll();

    // 2. CHUẨN BỊ MẢNG CHỨA DỮ LIỆU FLAT
    $report_data = [];

    foreach ($list_nl as $nl) {
        $ma_nl = $nl['ma_nl'];

        // A. Tìm giá HIỆN TẠI mới nhất của nguyên liệu này
        $stmt_curr = $pdo->prepare("SELECT gia_nl FROM gia_nguyen_lieu WHERE ma_nl = ? ORDER BY ngay_ap_dung DESC, id DESC LIMIT 1");
        $stmt_curr->execute([$ma_nl]);
        $gia_hien_tai = (float)($stmt_curr->fetchColumn() ?: 0);

        // B. Tìm giá QUÁ KHỨ tính tới ngày được chọn đối chiếu (Lấy mốc giá cuối của ngày đó hoặc trước đó)
        $stmt_past = $pdo->prepare("SELECT gia_nl FROM gia_nguyen_lieu 
                                    WHERE ma_nl = ? AND ngay_ap_dung <= ? 
                                    ORDER BY ngay_ap_dung DESC, id DESC LIMIT 1");
        $stmt_past->execute([$ma_nl, $ngay_doi_chieu]);
        $gia_qua_khu = (float)($stmt_past->fetchColumn() ?: 0);

        // C. Tính toán biến động hạch toán
        $chenh_lech = $gia_hien_tai - $gia_qua_khu;
        $phan_tram_tang = 0;
        if ($gia_qua_khu > 0) {
            $phan_tram_tang = ($chenh_lech / $gia_qua_khu) * 100;
        }

        $report_data[] = [
            'ma_nl' => $ma_nl,
            'ten_nl' => $nl['ten_nl'],
            'don_vi_tinh' => $nl['don_vi_tinh'],
            'gia_qua_khu' => $gia_qua_khu,
            'gia_hien_tai' => $gia_hien_tai,
            'chenh_lech' => $chenh_lech,
            'phan_tram' => $phan_tram_tang
        ];
    }

    // 3. XUẤT CẤU TRÚC HTML/XML FORMAT SANG EXCEL
    echo "<html xmlns:o='urn:schemas-microsoft-com:office:office' xmlns:x='urn:schemas-microsoft-com:office:excel' xmlns='http://www.w3.org/TR/REC-html40'>";
    echo "<head><meta charset='utf-8'></head>";
    echo "<body>";
    
    // Tiêu đề báo cáo phẳng văn phòng AMIBOND
    echo "<h2>CÔNG TY TNHH AMIBOND</h2>";
    echo "<h3>BÁO CÁO BIẾN ĐỘNG GIÁ VẬT TƯ ĐẦU VÀO</h3>";
    echo "<p>Thời điểm đối chiếu: Từ ngày <b>" . date('d/m/Y', strtotime($ngay_doi_chieu)) . "</b> so với ngày hôm nay (<b>" . date('d/m/Y') . "</b>)</p>";
    
    // Thiết lập bảng dữ liệu Excel chuẩn
    echo "<table border='1' style='border-collapse:collapse; font-family:Arial, sans-serif; font-size:13px;'>";
    echo "<tr style='background-color:#1e293b; color:#ffffff; font-weight:bold; text-align:center;'>";
    echo "<th style='padding:10px;'>Mã Vật Tư</th>";
    echo "<th style='padding:10px; width:250px; text-align:left;'>Tên Nguyên Vật Liệu</th>";
    echo "<th style='padding:10px;'>ĐVT</th>";
    echo "<th style='padding:10px; background-color:#475569;'>Giá Ngày " . date('d/m', strtotime($ngay_doi_chieu)) . " (đ/kg)</th>";
    echo "<th style='padding:10px; background-color:#0284c7;'>Giá Hiện Tại (đ/kg)</th>";
    echo "<th style='padding:10px;'>Chênh Lệch (VND)</th>";
    echo "<th style='padding:10px;'>Biến Động (%)</th>";
    echo "</tr>";

    foreach ($report_data as $row) {
        // Thiết lập màu sắc trực quan dựa trên biến động biên độ giá
        $color_style = "";
        $text_prefix = "";
        if ($row['chenh_lech'] > 0) {
            // Tăng giá: Tô nền đỏ nhạt, chữ đỏ
            $color_style = "background-color:#fef2f2; color:#b91c1c; font-weight:bold;";
            $text_prefix = "+";
        } elseif ($row['chenh_lech'] < 0) {
            // Giảm giá: Tô nền xanh lá nhạt, chữ xanh
            $color_style = "background-color:#f0fdf4; color:#15803d; font-weight:bold;";
        } else {
            // Không đổi: Giữ nguyên chữ xám nhẹ
            $color_style = "color:#64748b;";
        }

        echo "<tr>";
        echo "<td style='text-align:center; font-family:Courier New; padding:6px;'>" . $row['ma_nl'] . "</td>";
        echo "<td style='padding:6px;'>" . htmlspecialchars($row['ten_nl']) . "</td>";
        echo "<td style='text-align:center; padding:6px;'>" . htmlspecialchars($row['don_vi_tinh']) . "</td>";
        
        // Giá quá khứ và giá hiện tại
        echo "<td style='text-align:right; padding:6px;'>" . number_format($row['gia_qua_khu'], 0, ',', '.') . "</td>";
        echo "<td style='text-align:right; padding:6px; font-weight:bold;'>" . number_format($row['gia_hien_tai'], 0, ',', '.') . "</td>";
        
        // Cột chênh lệch VNĐ và % được gán style màu sắc trực quan
        echo "<td style='text-align:right; padding:6px; $color_style'>" . $text_prefix . number_format($row['chenh_lech'], 0, ',', '.') . " đ</td>";
        echo "<td style='text-align:center; padding:6px; $color_style'>" . $text_prefix . number_format($row['phan_tram'], 2, ',', '.') . " %</td>";
        echo "</tr>";
    }

    echo "</table>";
    echo "<br><p style='font-size:11px; color:#94a3b8;'>Báo cáo được xuất tự động từ Hệ thống điều hành AMIBOND ERP vào lúc " . date('H:i:s d/m/Y') . "</p>";
    echo "</body>";
    echo "</html>";
    exit();
} else {
    die("Yêu cầu hạch toán xuất file không hợp lệ.");
}