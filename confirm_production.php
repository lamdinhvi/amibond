<?php require 'config.php'; ?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Xác nhận Sản xuất - AMIBOND</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5">
    <div class="card shadow-sm border-0">
        <div class="card-header bg-success text-white py-3">
            <h5 class="mb-0 fw-bold"><i class="bi bi-check-all"></i> BÁO CÁO KẾT QUẢ SẢN XUẤT</h5>
        </div>
        <div class="card-body p-4">
            <form action="process_confirm_production.php" method="POST">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label fw-bold">Mã Lô (Ghi trên lệnh)</label>
                        <input type="text" name="ma_lo" class="form-control" placeholder="Ví dụ: P3100A-130326-1028" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold">Chọn Sản Phẩm</label>
                        <select name="ma_sp" class="form-select" required>
                            <?php
                            $stmt = $pdo->query("SELECT DISTINCT ma_sp FROM cong_thuc_san_pham");
                            while($row = $stmt->fetch()) echo "<option value='{$row['ma_sp']}'>{$row['ma_sp']}</option>";
                            ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold">Tổng KL Thực Tế (kg)</label>
                        <input type="number" step="0.1" name="kl_thuc_te" class="form-control" required>
                    </div>
                    <div class="col-12 mt-4">
                        <div class="alert alert-info">
                            <i class="bi bi-info-circle"></i> Hệ thống sẽ tự động tính toán lượng nguyên liệu tiêu hao dựa trên công thức và trừ vào kho.
                        </div>
                        <button type="submit" class="btn btn-success w-100 fw-bold">XÁC NHẬN & TRỪ KHO</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
</body>
</html>