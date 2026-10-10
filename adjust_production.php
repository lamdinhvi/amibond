<?php require 'config.php'; ?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Điều chỉnh sai lệch sản xuất - AMIBOND</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        body { background-color: #f4f7f6; font-family: 'Segoe UI', sans-serif; }
        .card { border-radius: 15px; }
        .bg-warning-subtle { background-color: #fff3cd; }
        .select-highlight { border: 2px solid #dc3545 !important; font-weight: bold; }
        .group-hint { font-size: 0.75rem; color: #6c757d; }
    </style>
</head>
<body class="bg-light">
<div class="container py-5">
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-warning text-dark py-3">
            <h5 class="mb-0 fw-bold"><i class="bi bi-search me-2"></i>TRUY XUẤT LÔ SẢN XUẤT ĐỂ ĐIỀU CHỈNH</h5>
        </div>
        <div class="card-body p-4">
            <form action="" method="GET" class="row g-3">
                <div class="col-md-8">
                    <label class="form-label fw-bold small">Nhập Mã Lô SX (Trên phiếu ghi tay)</label>
                    <input type="text" name="ma_lo" class="form-control form-control-lg" placeholder="VD: P3100A-130326-1028" value="<?= htmlspecialchars($_GET['ma_lo'] ?? '') ?>" required>
                </div>
                <div class="col-md-4 d-flex align-items-end">
                    <button type="submit" class="btn btn-dark btn-lg w-100 fw-bold shadow-sm">
                        <i class="bi bi-database-fill-down"></i> TẢI DỮ LIỆU GỐC
                    </button>
                </div>
            </form>
        </div>
    </div>

    <?php
    if (isset($_GET['ma_lo'])):
        $ma_lo = $_GET['ma_lo'];
        
        // 1. Lấy lại lịch sử đã trừ kho tự động của lô này
        $stmt = $pdo->prepare("SELECT n.*, nl.ma_nhom, nl.ten_nl 
                               FROM nhat_ky_kho n
                               LEFT JOIN nguyen_lieu nl ON n.ma_nl = nl.ma_nl
                               WHERE n.ghi_chu LIKE ? AND n.loai_giao_dich = 'XUAT'
                               GROUP BY n.ma_nl"); // Group để tránh lặp nếu in nhiều lần
        $stmt->execute(["%$ma_lo%"]);
        $history = $stmt->fetchAll();

        // 2. Lấy toàn bộ danh sách NL để phục vụ thay thế
        $all_nl_raw = $pdo->query("SELECT ma_nl, ten_nl, ma_nhom FROM nguyen_lieu GROUP BY ma_nl ORDER BY ma_nhom ASC, ma_nl ASC")->fetchAll();

        if (empty($history)):
    ?>
        <div class="alert alert-danger shadow-sm border-0 rounded-pill px-4">
            <i class="bi bi-exclamation-octagon-fill me-2"></i> 
            Không tìm thấy dữ liệu trừ kho cho mã lô <strong><?= htmlspecialchars($ma_lo) ?></strong>. Vui lòng kiểm tra lại!
        </div>
    <?php else: ?>
    
    <form action="process_adjust.php" method="POST">
        <input type="hidden" name="ma_lo" value="<?= htmlspecialchars($ma_lo) ?>">
        <div class="card shadow-sm border-0 overflow-hidden">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-dark small text-uppercase">
                            <tr>
                                <th class="ps-4 py-3">Nguyên liệu đã trừ</th>
                                <th>SL đã trừ (kg)</th>
                                <th class="text-warning">Nguyên liệu thực dùng (Chọn mã thay thế)</th>
                                <th class="text-warning">SL thực dùng (kg)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($history as $item): 
                                $current_ma_nhom = $item['ma_nhom'];
                            ?>
                            <tr>
                                <td class="ps-4">
                                    <div class="fw-bold text-primary"><?= $item['ma_nl'] ?></div>
                                    <div class="small text-muted"><?= $item['ten_nl'] ?></div>
                                    <input type="hidden" name="old_ma_nl[]" value="<?= $item['ma_nl'] ?>">
                                    <input type="hidden" name="old_qty[]" value="<?= $item['so_luong'] ?>">
                                </td>
                                <td class="fw-bold fs-5 text-secondary"><?= number_format($item['so_luong'], 2) ?></td>
                                <td>
                                    <select name="new_ma_nl[]" class="form-select select-highlight">
                                        <optgroup label="Gợi ý thay thế (Cùng nhóm: <?= $current_ma_nhom ?: 'N/A' ?>)">
                                            <?php foreach ($all_nl_raw as $nl): 
                                                if ($nl['ma_nhom'] == $current_ma_nhom && !empty($current_ma_nhom)): ?>
                                                <option value="<?= $nl['ma_nl'] ?>" <?= ($nl['ma_nl'] == $item['ma_nl']) ? 'selected' : '' ?>>
                                                    <?= $nl['ma_nl'] ?> - <?= $nl['ten_nl'] ?>
                                                </option>
                                            <?php endif; endforeach; ?>
                                        </optgroup>
                                        
                                        <optgroup label="Tất cả nguyên liệu khác">
                                            <?php foreach ($all_nl_raw as $nl): 
                                                if ($nl['ma_nhom'] != $current_ma_nhom || empty($current_ma_nhom)): ?>
                                                <option value="<?= $nl['ma_nl'] ?>">
                                                    <?= $nl['ma_nl'] ?> - <?= $nl['ten_nl'] ?> (Nhóm: <?= $nl['ma_nhom'] ?>)
                                                </option>
                                            <?php endif; endforeach; ?>
                                        </optgroup>
                                    </select>
                                </td>
                                <td>
                                    <div class="input-group">
                                        <input type="number" step="0.01" name="new_qty[]" class="form-control select-highlight" value="<?= $item['so_luong'] ?>">
                                        <span class="input-group-text bg-white">kg</span>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card-footer bg-white text-end py-4 border-0">
                <div class="text-muted small mb-3 text-start">
                    <i class="bi bi-info-circle-fill text-danger"></i> 
                    <b>Lưu ý:</b> Hệ thống sẽ tự động cộng lại số lượng "Đã trừ" vào kho và trừ đi số lượng "Thực dùng" của mã nguyên liệu mới.
                </div>
                <a href="index.php" class="btn btn-light rounded-pill px-4 me-2 fw-bold">HỦY BỎ</a>
                <button type="submit" class="btn btn-danger rounded-pill px-5 fw-bold shadow">
                    <i class="bi bi-check2-all me-2"></i> XÁC NHẬN CẬP NHẬT LẠI KHO
                </button>
            </div>
        </div>
    </form>
    <?php endif; endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>