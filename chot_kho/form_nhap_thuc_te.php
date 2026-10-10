<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * FILE: form_nhap_thuc_te.php
 * Chức năng: Màn hình nhập số liệu thực tế từ giấy vào hệ thống để khóa sổ
 */
require '../config.php';
$thang_hien_tai = date('Y-m');

// Lấy danh sách nguyên liệu và số lượng tồn máy tính tính toán tự động
$sql = "SELECT nl.ma_nl, nl.ten_nl, nl.don_vi_tinh, nl.so_luong_ton 
        FROM nguyen_lieu nl ORDER BY nl.ma_nl ASC";
$items = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>AMIBOND | Nhập Số Liệu Kiểm Kho Thực Tế</title>
    <?php include '../head_assets.php'; ?>
    <style>
        body { background: #f1f5f9; font-family: 'Inter', sans-serif; }
        .main-content { margin-left: 260px; padding: 30px; }
        .input-misa { border: 2px solid #0284c7 !important; background-color: #f0f9ff; font-weight: 700; text-align: right; }
        .input-misa:focus { box-shadow: 0 0 0 0.25rem rgba(2, 132, 199, 0.25); }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>

    <div class="main-content">
        <div class="card border-0 shadow-sm rounded-3 p-4 bg-white">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h3 class="fw-bold mb-0 text-dark">📥 CẬP NHẬT BIÊN BẢN KIỂM KÊ THỰC TẾ</h3>
                    <small class="text-muted">Nhập dữ liệu viết tay từ phiếu giấy vào hệ thống để chốt đầu kỳ tháng sau</small>
                </div>
                <a href="phieu_kiem_kho_amibond.pdf" target="_blank" class="btn btn-outline-danger fw-bold btn-sm rounded-3">
                    <i class="bi bi-file-pdf-fill me-1.5"></i> Tải file in phiếu kiểm kho (PDF)
                </a>
            </div>

            <form action="api_save_stocktake.php" method="POST">
                <input type="hidden" name="thang_chot" value="<?= $thang_hien_tai ?>">
                
                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle text-center">
                        <thead class="table-dark">
                            <tr>
                                <th width="60">STT</th>
                                <th width="120">Mã Số NL</th>
                                <th class="text-start">Tên Nguyên Liệu / Hóa Chất</th>
                                <th width="80">ĐVT</th>
                                <th class="text-end" width="180">Tồn Cuối Hệ Thống</th>
                                <th class="text-center" width="200" style="background-color: #0284c7; color: white;">TỒN THỰC TẾ CÂN BÃI</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($items as $idx => $row): ?>
                            <tr>
                                <td><?= $idx + 1 ?></td>
                                <td class="fw-bold font-monospace text-primary"><?= $row['ma_nl'] ?></td>
                                <td class="text-start fw-semibold"><?= htmlspecialchars($row['ten_nl']) ?></td>
                                <td><span class="badge bg-light text-dark border"><?= $row['don_vi_tinh'] ?></span></td>
                                <td class="text-end font-monospace text-muted fw-bold"><?= number_format($row['so_luong_ton'], 2) ?></td>
                                
                                <td>
                                    <input type="hidden" name="ma_nl[]" value="<?= $row['ma_nl'] ?>">
                                    <input type="hidden" name="ton_cuoi_he_thong[]" value="<?= $row['so_luong_ton'] ?>">
                                    <input type="number" step="0.01" name="ton_cuoi_thuc_te[]" 
                                           class="form-control input-misa" 
                                           value="<?= round($row['so_luong_ton'], 2) ?>" required>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="text-end mt-4">
                    <button type="submit" class="btn btn-success px-4 fw-bold rounded-pill shadow">
                        <i class="bi bi-cloud-check-fill me-1.5"></i> KHÓA SỔ & ĐỒNG BỘ SỐ LIỆU SẢN XUẤT
                    </button>
                </div>
            </form>
        </div>
    </div>
</body>
</html>