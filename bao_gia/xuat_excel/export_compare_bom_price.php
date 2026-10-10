<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Phân hệ: Kế Toán Quản Trị - XỬ LÝ XUẤT EXCEL GIÁ THÀNH ĐỐI CHIẾU CHUẨN CÔNG THỨC MỚI (BOM COSTING)
 * Cập nhật: Sửa lại logic tính giá thành quá khứ = Giá vốn NL + Chi phí cố định + (% Cạnh tranh * Giá vốn NL)
 */
require '../../config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ngay_doi_chieu'])) {
    $ngay_doi_chieu = $_POST['ngay_doi_chieu'];
    
    // Cấu hình ép tải file Excel (.xls) sạch từ trình duyệt
    $filename = "AMIBOND_Doi_Chieu_Gia_Thanh_BOM_Ver2_" . date('Ymd', strtotime($ngay_doi_chieu)) . ".xls";
    header("Content-Type: application/vnd.ms-excel; charset=utf-8");
    header("Content-Disposition: attachment; filename=$filename");
    header("Expires: 0");
    header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
    header("Cache-Control: private", false);

    // 1. TRUY VẤN LIÊN THÔNG: Lấy danh mục sản phẩm và các trường cấu hình từ bảng quan_ly_gia_thanh
    $sql_sp = "SELECT p.ma_sp, p.ten_sp, 
                      IFNULL(g.chi_phi_co_dinh, 0) as chi_phi_co_dinh, 
                      IFNULL(g.chi_phi_canh_tranh, 0) as chi_phi_canh_tranh,
                      IFNULL(g.gia_thanh_tong_da_chot, 0) as gia_thanh_tong_da_chot
               FROM danh_muc_san_pham_moi p
               LEFT JOIN quan_ly_gia_thanh g ON p.ma_sp = g.ma_sp
               ORDER BY p.ma_sp ASC";
    $stmt_sp = $pdo->query($sql_sp);
    $list_sp = $stmt_sp->fetchAll();

    $report_data = [];

    foreach ($list_sp as $sp) {
        $ma_sp = $sp['ma_sp'];
        $cp_co_dinh = (float)$sp['chi_phi_co_dinh'];
        $cp_canh_tranh_pct = (float)$sp['chi_phi_canh_tranh']; // Ví dụ lưu số 5.00 nghĩa là 5%
        
        // Giá thành hiện hành lấy thẳng từ cột ĐÃ CHỐT trong database
        $total_cost_current = (float)$sp['gia_thanh_tong_da_chot'];

        // A. Tìm phiên bản công thức BOM lớn nhất đang áp dụng
        $stmt_v = $pdo->prepare("SELECT MAX(phien_ban) FROM cong_thuc_san_pham WHERE ma_sp = ?");
        $version = $stmt_v->execute([$ma_sp]) ? $stmt_v->fetchColumn() : null;

        if (!$version) {
            // Nếu sản phẩm không có công thức thô nhưng có giá thành chốt, giữ lại đối chiếu phẳng
            if ($total_cost_current <= 0) continue;
            $version = "---";
        }

        // B. Tính toán động giá vốn hóa chất thô (Nguyên liệu) trong QUÁ KHỨ
        $raw_cost_past = 0;
        if ($version !== "---") {
            $stmt_recipe = $pdo->prepare("SELECT ma_nl, ti_le_phan_tram FROM cong_thuc_san_pham WHERE ma_sp = ? AND phien_ban = ?");
            $stmt_recipe->execute([$ma_sp, $version]);
            $ingredients = $stmt_recipe->fetchAll();

            foreach ($ingredients as $ing) {
                $ma_nl = $ing['ma_nl'];
                $pct = (float)$ing['ti_le_phan_tram'];

                $stmt_past = $pdo->prepare("SELECT gia_nl FROM gia_nguyen_lieu 
                                            WHERE ma_nl = ? AND ngay_ap_dung <= ? 
                                            ORDER BY ngay_ap_dung DESC, id DESC LIMIT 1");
                $stmt_past->execute([$ma_nl, $ngay_doi_chieu]);
                $p_past = (float)($stmt_past->fetchColumn() ?: 0);
                
                // Cộng dồn tỷ lệ cấu thành vật tư thô
                $raw_cost_past += ($pct * $p_past) / 100;
            }
        }

        // ─── ĐÃ SỬA CÔNG THỨC THEO YÊU CẦU CHUẨN ───
        // Giá thành cũ = Giá vốn NL quá khứ + Chi phí cố định + (% Chi phí cạnh tranh * Giá vốn NL quá khứ)
        $cost_competition_past = ($cp_canh_tranh_pct / 100) * $raw_cost_past;
        $total_cost_past = $raw_cost_past + $cp_co_dinh + $cost_competition_past;

        // C. Tính biên độ lệch giá thành phẩm
        $diff = $total_cost_current - $total_cost_past;
        $pct_change = 0;
        if ($total_cost_past > 0) {
            $pct_change = ($diff / $total_cost_past) * 100;
        }

        $report_data[] = [
            'ma_sp' => $ma_sp,
            'ten_sp' => $sp['ten_sp'],
            'version' => $version !== "---" ? "v" . $version : "---",
            'raw_cost_past' => $raw_cost_past,
            'cp_co_dinh' => $cp_co_dinh,
            'cp_canh_tranh_pct' => $cp_canh_tranh_pct,
            'cost_past' => $total_cost_past,
            'cost_current' => $total_cost_current,
            'diff' => $diff,
            'pct' => $pct_change
        ];
    }

    // 2. BUILD GIAO DIỆN BẢNG TÍNH EXCEL FLAT
    echo "<html xmlns:o='urn:schemas-microsoft-com:office:office' xmlns:x='urn:schemas-microsoft-com:office:excel' xmlns='http://www.w3.org/TR/REC-html40'>";
    echo "<head><meta charset='utf-8'></head>";
    echo "<body>";
    
    echo "<h2>CÔNG TY TNHH AMIBOND</h2>";
    echo "<h3>BÁO CÁO ĐỐI CHIẾU BIẾN ĐỘNG GIÁ THÀNH SẢN PHẨM</h3>";
    echo "<p>Kỳ phân tích: So sánh giá thành mốc ngày <b>" . date('d/m/Y', strtotime($ngay_doi_chieu)) . "</b> với <b>Giá Thành Tổng Đã Chốt</b> hiện hành hôm nay (<b>" . date('d/m/Y') . "</b>)</p>";
    echo "<p style='font-size:12px; color:#475569;'><i>* Quy tắc hạch toán cũ: Giá thành quá khứ = Giá vốn NL + Chi phí cố định + (Chi phí cạnh tranh % * Giá vốn NL)</i></p>";
    
    echo "<table border='1' style='border-collapse:collapse; font-family:Arial, sans-serif; font-size:13px;'>";
    echo "<tr style='background-color:#1e293b; color:#ffffff; font-weight:bold; text-align:center;'>";
    echo "<th style='padding:10px;'>Mã Sản Phẩm</th>";
    echo "<th style='padding:10px; width:260px; text-align:left;'>Tên Sản Phẩm</th>";
    echo "<th style='padding:10px;'>BOM</th>";
    echo "<th style='padding:10px; background-color:#475569;'>Giá Vốn NL Cũ</th>";
    echo "<th style='padding:10px; background-color:#475569;'>CP Cố Định</th>";
    echo "<th style='padding:10px; background-color:#475569;'>CP Cạnh Tranh (%)</th>";
    echo "<th style='padding:10px; background-color:#334155;'>Giá Thành Ngày (" . date('d/m', strtotime($ngay_doi_chieu)) . ")</th>";
    echo "<th style='padding:10px; background-color:#166534;'>Giá Thành Hiện Tại</th>";
    echo "<th style='padding:10px;'>Chênh Lệch</th>";
    echo "<th style='padding:10px;'>Biến Động</th>";
    echo "</tr>";

    foreach ($report_data as $row) {
        $style = "";
        $prefix = "";
        if ($row['diff'] > 0) {
            $style = "background-color:#fef2f2; color:#b91c1c; font-weight:bold;";
            $prefix = "+";
        } elseif ($row['diff'] < 0) {
            $style = "background-color:#f0fdf4; color:#15803d; font-weight:bold;";
        } else {
            $style = "color:#64748b;";
        }

        echo "<tr>";
        echo "<td style='text-align:center; font-family:Courier New; padding:6px;'>" . $row['ma_sp'] . "</td>";
        echo "<td style='padding:6px;'>" . htmlspecialchars($row['ten_sp']) . "</td>";
        echo "<td style='text-align:center; padding:6px;'>" . $row['version'] . "</td>";
        
        // Hiển thị bốc tách các biến cấu thành theo công thức mới để đối chiếu tường minh
        echo "<td style='text-align:right; padding:6px; color:#475569;'>" . number_format($row['raw_cost_past'], 0, ',', '.') . " đ</td>";
        echo "<td style='text-align:right; padding:6px; color:#475569;'>" . number_format($row['cp_co_dinh'], 0, ',', '.') . " đ</td>";
        echo "<td style='text-align:center; padding:6px; color:#475569;'>" . number_format($row['cp_canh_tranh_pct'], 2, ',', '.') . " %</td>";
        
        // Kết quả tổng hợp giá thành 2 thời kỳ
        echo "<td style='text-align:right; padding:6px; font-weight:500;'>" . number_format($row['cost_past'], 0, ',', '.') . " đ</td>";
        echo "<td style='text-align:right; padding:6px; font-weight:bold; background-color:#f8fafc;'>" . number_format($row['cost_current'], 0, ',', '.') . " đ</td>";
        
        // Tính toán biến động chênh lệch phẳng
        echo "<td style='text-align:right; padding:6px; $style'>" . $prefix . number_format($row['diff'], 0, ',', '.') . " đ</td>";
        echo "<td style='text-align:center; padding:6px; $style'>" . $prefix . number_format($row['pct'], 2, ',', '.') . " %</td>";
        echo "</tr>";
    }

    echo "</table>";
    echo "<br><p style='font-size:11px; color:#94a3b8;'>Báo cáo hạch toán xuất tự động từ hệ thống AMIBOND ERP vào lúc " . date('H:i:s d/m/Y') . "</p>";
    echo "</body>";
    echo "</html>";
    exit();
} else {
    die("Yêu cầu tác nghiệp không hợp lệ.");
}