<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * FILE: phieu_kiem_kho.php
 * PHÂN HỆ: Quản Lý Kho - Bảng Chốt Kho & Xem Lại Lịch Sử Kiểm Kê (Bản V8.8 - Giữ trạng thái tìm kiếm khi chốt dòng)
 */
require '../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

date_default_timezone_set('Asia/Ho_Chi_Minh');

// Mặc định lấy tháng hiện tại (Định dạng YYYY-MM) hoặc tiếp nhận bộ lọc URL
$thang_hien_tai =$_GET['thang'] ?? date('Y-m'); 

$dau_thang_nay =$thang_hien_tai . '-01 00:00:00';
$cuoi_thang_nay = date('Y-m-t', strtotime($dau_thang_nay)) . ' 23:59:59';

// 🌟 STEP 1: KIỂM TRA XEM CÁC MÃ NÀO ĐÃ ĐƯỢC CHỐT KHO TRONG CƠ SỞ DỮ LIỆU
$stmt_check_da_chot =$pdo->prepare("SELECT ma_nl, ton_dau_ky, tong_nhap, tong_xuat, ton_cuoi_he_thong, ton_cuoi_thuc_te, ngay_chot, nguoi_chot FROM chot_kho_dinh_ky WHERE thang_chot = ?");
$stmt_check_da_chot->execute([$thang_hien_tai]);
$data_da_chot_raw =$stmt_check_da_chot->fetchAll(PDO::FETCH_ASSOC);

$data_da_chot_map = [];
foreach ($data_da_chot_raw as $d) {$data_da_chot_map[$d['ma_nl']] =$d;
}

// 🌟 STEP 2: TRUY VẤN DỮ LIỆU PHÁT SINH SỔ SÁCH (Sử dụng ngày hạch toán ngay_giao_dich)
$sql_biendong_thang = "
    SELECT 
        nl.ma_nl,
        nl.ten_nl,
        nl.don_vi_tinh,
        COALESCE(SUM(CASE WHEN nk.ngay_giao_dich >= :dau_thang_nhap AND nk.ngay_giao_dich <= :cuoi_thang_nhap 
                         AND nk.loai_giao_dich LIKE 'NHAP_%' 
                         AND nk.loai_giao_dich NOT LIKE 'HUY_%'
                         AND nk.loai_giao_dich NOT LIKE '%_KIEM_KE_BU'
                         AND NOT (nk.ghi_chu LIKE '%(ĐÃ BỊ HỦY%') THEN nk.so_luong ELSE 0 END), 0) as tong_nhap_thang,
                         
        COALESCE(SUM(CASE WHEN nk.ngay_giao_dich >= :dau_thang_xuat AND nk.ngay_giao_dich <= :cuoi_thang_xuat 
                         AND nk.loai_giao_dich LIKE 'XUAT_%' 
                         AND nk.loai_giao_dich NOT LIKE 'HUY_%'
                         AND nk.loai_giao_dich NOT LIKE '%_KIEM_KE_BU'
                         AND NOT (nk.ghi_chu LIKE '%(ĐÃ BỊ HỦY%') THEN nk.so_luong ELSE 0 END), 0) as tong_xuat_thang
    FROM nguyen_lieu nl
    LEFT JOIN nhat_ky_nguyen_lieu nk ON nl.ma_nl = nk.ma_nl
    GROUP BY nl.ma_nl
    ORDER BY nl.ma_nl ASC";

$stmt =$pdo->prepare($sql_biendong_thang);$stmt->execute([
    'dau_thang_nhap'  => $dau_thang_nay,
    'cuoi_thang_nhap' => $cuoi_thang_nay,
    'dau_thang_xuat'  => $dau_thang_nay,
    'cuoi_thang_xuat' => $cuoi_thang_nay
]);
$report_data =$stmt->fetchAll(PDO::FETCH_ASSOC);

// NGUỒN ĐẦU KỲ THÁNG TRƯỚC
$thang_truoc = date('Y-m', strtotime('-1 month', strtotime($thang_hien_tai . '-01')));
$stmt_dau_ky =$pdo->prepare("SELECT ma_nl, ton_cuoi_thuc_te FROM chot_kho_dinh_ky WHERE thang_chot = ?");
$stmt_dau_ky->execute([$thang_truoc]);
$dau_ky_chot_list =$stmt_dau_ky->fetchAll(PDO::FETCH_KEY_PAIR);

// LŨY KẾ THUẬN (FALLBACK)
$sql_luy_ke_dau_ky = "
    SELECT 
        nl.ma_nl,
        COALESCE(SUM(CASE WHEN nk.ngay_giao_dich < :lk_dau_thang_nhap AND nk.loai_giao_dich LIKE 'NHAP_%' AND nk.loai_giao_dich NOT LIKE 'HUY_%' AND nk.loai_giao_dich NOT LIKE '%_KIEM_KE_BU' AND NOT (nk.ghi_chu LIKE '%(ĐÃ BỊ HỦY%') THEN nk.so_luong ELSE 0 END), 0) -
        COALESCE(SUM(CASE WHEN nk.ngay_giao_dich < :lk_dau_thang_xuat AND nk.loai_giao_dich LIKE 'XUAT_%' AND nk.loai_giao_dich NOT LIKE 'HUY_%' AND nk.loai_giao_dich NOT LIKE '%_KIEM_KE_BU' AND NOT (nk.ghi_chu LIKE '%(ĐÃ BỊ HỦY%') THEN nk.so_luong ELSE 0 END), 0) AS ton_luy_ke
    FROM nguyen_lieu nl
    LEFT JOIN nhat_ky_nguyen_lieu nk ON nl.ma_nl = nk.ma_nl
    GROUP BY nl.ma_nl";

$stmt_lk =$pdo->prepare($sql_luy_ke_dau_ky);$stmt_lk->execute(['lk_dau_thang_nhap' => $dau_thang_nay, 'lk_dau_thang_xuat' =>$dau_thang_nay]);
$dau_ky_luy_ke_list =$stmt_lk->fetchAll(PDO::FETCH_KEY_PAIR);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>AMIBOND | Phiếu Kiểm Điểm Kho Cuối Tháng</title>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
    <style>
        body { background: #f1f5f9; font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 30px; }
        .table-print th { font-size: 11px; text-transform: uppercase; background: #0f172a !important; color: white !important; vertical-align: middle; text-align: center; padding: 12px 6px; }
        .table-print td { vertical-align: middle; font-size: 13px; }
        .input-thuc-te { width: 120px; font-weight: bold; text-align: right; border: 2px solid #0284c7 !important; border-radius: 6px; background-color: #f0f9ff; }
        .input-thuc-te[readonly] { background-color: #e2e8f0 !important; border-color: #94a3b8 !important; color: #1e293b; cursor: not-allowed; }
        .badge-source { font-size: 10px; font-weight: 700; padding: 3px 6px; border-radius: 4px; display: inline-block; margin-top: 2px; }
        .cursor-pointer { cursor: pointer; }
        
        @media print {
            .no-print, .sidebar-wrapper, .main-sidebar, #sidebar { display: none !important; }
            .main-content { margin-left: 0 !important; padding: 0 !important; width: 100% !important; }
            body { background: #fff; color: #000; }
            .card { border: none !important; box-shadow: none !important; }
            .input-thuc-te { border: none !important; background: transparent !important; text-align: center; }
            .print-signature { display: block !important; margin-top: 50px; }
        }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>
    
    <div class="main-content">
        <div class="card shadow-sm border-0 rounded-3 p-4 bg-white">
            <div class="row align-items-center mb-4">
                <div class="col-md-4">
                    <h5 class="fw-bold text-dark mb-0">CÔNG TY TNHH AMIBOND</h5>
                    <small class="text-muted">Bộ phận: Quản lý vật tư - Kho thô sản xuất lớn</small>
                </div>
                <div class="col-md-8 text-end no-print d-flex gap-2 justify-content-end align-items-center">
                    <div class="d-flex align-items-center gap-1.5">
                        <label class="small fw-bold text-muted mb-0 white-space-nowrap">Chọn kỳ kiểm:</label>
                        <input type="month" class="form-control form-control-sm border-2 fw-bold text-primary" style="width: 140px;" value="<?= $thang_hien_tai ?>" onchange="location.href='?thang='+this.value">
                    </div>
                    <div class="position-relative" style="width: 180px;">
                        <input type="text" id="inputSearchNL" class="form-control form-control-sm border-2" onkeyup="filterNguyenLieuTable()" placeholder="🔍 Tìm nhanh vật tư...">
                    </div>

                    <label class="btn btn-outline-success btn-sm rounded-3 px-3 fw-bold mb-0 cursor-pointer d-flex align-items-center gap-1">
                        <i class="bi bi-file-earmark-excel-fill fs-6"></i> 📥 ĐỌC TỒN TỪ EXCEL
                        <input type="file" id="excelStockInput" accept=".xlsx, .xls" style="display: none;" onchange="importStockFromExcel(event)">
                    </label>

                    <button onclick="window.print()" class="btn btn-outline-dark px-3 fw-bold btn-sm rounded-3">
                        <i class="bi bi-printer me-1.5"></i> IN PHIẾU
                    </button>
                </div>
            </div>

            <div class="text-center mb-4">
                <h3 class="fw-bold text-dark mb-1">BIÊN BẢN KIỂM KÊ VÀ CHỐT SỔ TỒN KHO</h3>
                <div class="d-flex justify-content-center align-items-center gap-2">
                    <span class="badge bg-primary rounded-pill font-monospace px-3 py-1.5 fs-6">Kỳ kế toán: Tháng <?= date('m/Y', strtotime($thang_hien_tai . '-01')) ?></span>
                    <span class="badge bg-info text-dark rounded-pill px-3 py-1.5 fs-6"><i class="bi bi-info-circle me-1"></i> Hỗ trợ chốt toàn bộ hoặc chốt riêng từng dòng</span>
                </div>
            </div>

            <form id="formChotKho">
                <input type="hidden" name="thang_chot" value="<?= $thang_hien_tai ?>">
                <div class="table-responsive">
                    <table class="table table-bordered align-middle text-center table-print" id="tableKiemKho">
                        <thead>
                            <tr>
                                <th width="50">STT</th>
                                <th width="100">Mã Vật Tư</th>
                                <th class="text-start" style="width: 22%;">Tên Hóa Chất / Nguyên Liệu</th>
                                <th width="60">ĐVT</th>
                                <th class="text-end" style="width: 110px;">Tồn Đầu Kỳ</th>
                                <th class="text-end" style="width: 90px;">Tổng Nhập</th>
                                <th class="text-end" style="width: 90px;">Tổng Xuất</th>
                                <th class="text-end bg-light text-dark fw-bold" style="width: 110px;">Tồn Sách Vở</th>
                                <th class="text-center bg-info-subtle text-dark fw-bold" style="width: 120px;">TỒN THỰC TẾ</th>
                                <th width="100" class="no-print">Tác nghiệp</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($report_data as$i => $row):$ma_nl = $row['ma_nl'];$is_row_locked = isset($data_da_chot_map[$ma_nl]);

                                if ($is_row_locked) {
                                    $saved_row =$data_da_chot_map[$ma_nl];$ton_dau = (float)$saved_row['ton_dau_ky'];$tong_nhap = (float)$saved_row['tong_nhap'];$tong_xuat = (float)$saved_row['tong_xuat'];$ton_he_thong_cuoi_ky = (float)$saved_row['ton_cuoi_he_thong'];$val_thuc_te_display = (float)$saved_row['ton_cuoi_thuc_te'];$source_badge = '<span class="badge-source bg-success-subtle text-success source-badge-container"><i class="bi bi-lock-fill"></i> Đã chốt</span>';
                                } else {
                                    $tong_nhap = (float)$row['tong_nhap_thang'];
                                    $tong_xuat = (float)$row['tong_xuat_thang'];
                                    
                                    if (isset($dau_ky_chot_list[$ma_nl])) {
                                        $ton_dau = (float)$dau_ky_chot_list[$ma_nl];$source_badge = '<span class="badge-source bg-success-subtle text-success source-badge-container"><i class="bi bi-lock-fill"></i> Hồ sơ chốt</span>';
                                    } else {
                                        $ton_dau = (float)($dau_ky_luy_ke_list[$ma_nl] ?? 0);$source_badge = '<span class="badge-source bg-warning-subtle text-warning source-badge-container"><i class="bi bi-calculator"></i> Lũy kế thuận</span>';
                                    }
                                    
                                    $ton_he_thong_cuoi_ky =$ton_dau + $tong_nhap -$tong_xuat;
                                    $val_thuc_te_display = round($ton_he_thong_cuoi_ky, 2);
                                }
                            ?>
                            <tr class="item-row-kho" data-manl="<?= $ma_nl ?>">
                                <td class="text-muted small index-cell"><?= $i + 1 ?></td>
                                <td class="fw-bold font-monospace text-dark search-ma"><?= $ma_nl ?></td>
                                <td class="text-start fw-semibold text-secondary search-ten">
                                    <?= htmlspecialchars($row['ten_nl']) ?>
                                    <input type="hidden" name="ma_nl[]" value="<?= $ma_nl ?>">
                                    <input type="hidden" name="ton_dau_ky[]" value="<?= $ton_dau ?>">
                                    <input type="hidden" name="tong_nhap[]" value="<?= $tong_nhap ?>">
                                    <input type="hidden" name="tong_xuat[]" value="<?= $tong_xuat ?>">
                                    <input type="hidden" name="ton_cuoi_he_thong[]" value="<?= $ton_he_thong_cuoi_ky ?>">
                                </td>
                                <td><span class="badge bg-light text-dark border"><?= $row['don_vi_tinh'] ?></span></td>
                                <td class="text-end font-monospace text-dark pe-2">
                                    <div class="fw-bold"><?= number_format($ton_dau, 2) ?></div>
                                    <div class="no-print badge-container"><?= $source_badge ?></div>
                                </td>
                                <td class="text-end font-monospace text-success"><?= $tong_nhap > 0 ? '+'.number_format($tong_nhap, 2) : '0.00' ?></td>
                                <td class="text-end font-monospace text-danger"><?= $tong_xuat > 0 ? '-'.number_format($tong_xuat, 2) : '0.00' ?></td>
                                <td class="text-end font-monospace fw-bold bg-light"><?= number_format($ton_he_thong_cuoi_ky, 2) ?></td>
                                <td class="bg-info-subtle">
                                    <input type="number" step="0.01" name="ton_cuoi_thuc_te[]" 
                                           class="form-control input-misa input-thuc-te mx-auto" 
                                           value="<?= number_format($val_thuc_te_display, 2, '.', '') ?>" 
                                           <?= $is_row_locked ? 'readonly' : 'required' ?>>
                                </td>
                                <td class="no-print text-center action-cell">
                                    <?php if (!$is_row_locked): ?>
                                        <button type="button" class="btn btn-sm btn-outline-success fw-bold px-2 py-1" onclick="chotRiengVatTu('<?= $ma_nl ?>', this)">
                                            <i class="bi bi-check2-circle"></i> Chốt
                                        </button>
                                    <?php else: ?>
                                        <span class="badge bg-secondary text-white">Đã khóa</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="row print-signature d-none" style="margin-top: 40px;">
                    <div class="col-4 text-center">
                        <p class="fw-bold mb-5">Người Lập Phiếu</p>
                        <br><small class="text-muted">(Ký, ghi rõ họ tên)</small>
                    </div>
                    <div class="col-4 text-center">
                        <p class="fw-bold mb-5">Thủ Kho Độc Lập</p>
                        <br><small class="text-muted">(Ký, xác nhận cân bãi)</small>
                    </div>
                    <div class="col-4 text-center">
                        <p class="fw-bold mb-5">Ban Giám Đốc Duyệt</p>
                        <br><small class="text-muted">(Ký, đóng dấu phê chuẩn)</small>
                    </div>
                </div>

                <div class="text-end mt-4 no-print">
                    <button type="button" onclick="submitChotKho()" class="btn btn-success fw-bold rounded-pill px-4 shadow">
                        <i class="bi bi-cloud-check-fill me-1.5"></i> KHÓA SỔ TOÀN BỘ KỲ THÁNG
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        function filterNguyenLieuTable() {
            let value = document.getElementById('inputSearchNL').value.toLowerCase().trim();
            let rows = document.querySelectorAll('#tableKiemKho .item-row-kho');
            let visibleIndex = 1;

            rows.forEach(row => {
                let txtMa = row.querySelector('.search-ma').innerText.toLowerCase();
                let txtTen = row.querySelector('.search-ten').innerText.toLowerCase();
                
                if (txtMa.includes(value) || txtTen.includes(value)) {
                    row.style.display = "";
                    row.querySelector('.index-cell').innerText = visibleIndex++;
                } else {
                    row.style.display = "none";
                }
            });
        }

        function importStockFromExcel(event) {
            const file = event.target.files[0];
            if (!file) return;

            const reader = new FileReader();
            reader.onload = function(e) {
                try {
                    const data = new Uint8Array(e.target.result);
                    const workbook = XLSX.read(data, { type: 'array' });
                    const sheetName = workbook.SheetNames[0];
                    const worksheet = workbook.Sheets[sheetName];
                    
                    const jsonData = XLSX.utils.sheet_to_json(worksheet, { header: 1 });
                    
                    let matchCount = 0;
                    let rows = document.querySelectorAll('#tableKiemKho .item-row-kho');

                    jsonData.forEach(row => {
                        let maNL = row[0] ? String(row[0]).trim() : '';
                        let tonThucTe = row[4] !== undefined ? parseFloat(row[4]) : null;

                        if (maNL && tonThucTe !== null && !isNaN(tonThucTe)) {
                            rows.forEach(r => {
                                let inputMa = r.querySelector('input[name="ma_nl[]"]');
                                if (inputMa && inputMa.value.trim() === maNL) {
                                    let inputThucTe = r.querySelector('input[name="ton_cuoi_thuc_te[]"]');
                                    if (inputThucTe && !inputThucTe.readOnly) {
                                        inputThucTe.value = tonThucTe;
                                        inputThucTe.style.backgroundColor = '#dcfce7';
                                        inputThucTe.style.borderColor = '#16a34a';
                                        matchCount++;
                                    }
                                }
                            });
                        }
                    });

                    event.target.value = '';

                    if (matchCount > 0) {
                        Swal.fire({
                            icon: 'success',
                            title: 'Tự động điền thành công!',
                            text: `Đã khớp mã và cập nhật số tồn thực tế cho ${matchCount} nguyên vật tư từ file Excel.`,
                            confirmButtonColor: '#10b981'
                        });
                    } else {
                        Swal.fire({
                            icon: 'warning',
                            title: 'Không khớp dữ liệu',
                            text: 'Không tìm thấy Mã Vật Tư nào trùng khớp giữa file Excel và hệ thống!',
                            confirmButtonColor: '#f59e0b'
                        });
                    }

                } catch (err) {
                    Swal.fire('Lỗi đọc file Excel', err.message, 'error');
                }
            };
            reader.readAsArrayBuffer(file);
        }

        // 🌟 TÍNH NĂNG CHỐT RIÊNG CHO TỪNG NGUYÊN LIỆU (Cập nhật không cần load lại trang, giữ nguyên bộ lọc tìm kiếm)
        function chotRiengVatTu(ma_nl, btnElement) {
            let row = btnElement.closest('tr');
            let tonThucTeInput = row.querySelector('input[name="ton_cuoi_thuc_te[]"]');
            
            if (!tonThucTeInput.value) {
                Swal.fire('Cảnh báo', 'Vui lòng nhập số lượng tồn thực tế trước khi chốt!', 'warning');
                return;
            }

            Swal.fire({
                title: `Xác nhận chốt kho cho mã: ${ma_nl}?`,
                text: "Hệ thống sẽ cập nhật thẳng tồn thực tế vào kho tổng và khóa dòng này lại!",
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#10b981',
                confirmButtonText: 'Đồng ý chốt'
            }).then((result) => {
                if (result.isConfirmed) {
                    let formData = new FormData();
                    formData.append('thang_chot', document.querySelector('input[name="thang_chot"]').value);
                    formData.append('single_ma_nl', ma_nl);

                    formData.append('ma_nl[]', ma_nl);
                    formData.append('ton_dau_ky[]', row.querySelector('input[name="ton_dau_ky[]"]').value);
                    formData.append('tong_nhap[]', row.querySelector('input[name="tong_nhap[]"]').value);
                    formData.append('tong_xuat[]', row.querySelector('input[name="tong_xuat[]"]').value);
                    formData.append('ton_cuoi_he_thong[]', row.querySelector('input[name="ton_cuoi_he_thong[]"]').value);
                    formData.append('ton_cuoi_thuc_te[]', tonThucTeInput.value);

                    fetch('api_save_stocktake.php', { method: 'POST', body: formData })
                    .then(r => r.json())
                    .then(data => {
                        if(data.success) {
                            // Cập nhật giao diện trực tiếp tại dòng mà không cần tải lại trang
                            tonThucTeInput.readOnly = true;
                            tonThucTeInput.style.backgroundColor = '#e2e8f0';
                            tonThucTeInput.style.borderColor = '#94a3b8';

                            // Cập nhật nhãn trạng thái đã chốt
                            let badgeContainer = row.querySelector('.badge-container');
                            if (badgeContainer) {
                                badgeContainer.innerHTML = '<span class="badge-source bg-success-subtle text-success"><i class="bi bi-lock-fill"></i> Đã chốt</span>';
                            }

                            // Chuyển nút chốt thành nhãn đã khóa
                            let actionCell = row.querySelector('.action-cell');
                            if (actionCell) {
                                actionCell.innerHTML = '<span class="badge bg-secondary text-white">Đã khóa</span>';
                            }

                            Swal.fire({
                                icon: 'success',
                                title: 'Thành công',
                                text: data.message,
                                timer: 1500,
                                showConfirmButton: false
                            });
                        } else {
                            Swal.fire('Lỗi', data.message, 'error');
                        }
                    })
                    .catch(err => {
                        Swal.fire('Lỗi kết nối', err.message, 'error');
                    });
                }
            });
        }

        // CHỐT TOÀN BỘ KỲ THÁNG (Giữ nguyên cơ chế load lại trang vì chốt toàn bộ là thao tác kết thúc kỳ)
        function submitChotKho() {
            Swal.fire({
                title: 'Xác nhận khóa sổ toàn bộ kho tháng này?',
                text: "Hệ thống sẽ gán thẳng tồn thực tế vào kho tổng cho tất cả các mã chưa chốt!",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#10b981',
                confirmButtonText: 'Xác nhận khóa sổ'
            }).then((result) => {
                if(result.isConfirmed) {
                    fetch('api_save_stocktake.php', { method: 'POST', body: new FormData(document.getElementById('formChotKho')) })
                    .then(r => r.json())
                    .then(data => {
                        if(data.success) {
                            Swal.fire('Thành công', data.message, 'success').then(() => location.reload());
                        } else {
                            Swal.fire('Lỗi tác nghiệp', data.message, 'error');
                        }
                    });
                }
            });
        }
    </script>
</body>
</html>