<?php
require 'config.php';

// 1. Lấy danh sách sản phẩm để chọn
$products = $pdo->query("SELECT DISTINCT ma_sp, ten_sp FROM cong_thuc_san_pham GROUP BY ma_sp")->fetchAll();
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Lập Lệnh Sản Xuất - AMIBOND</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light p-4">
    <div class="container card shadow-sm p-4">
        <h3 class="fw-bold text-primary mb-4 text-uppercase">Tạo Lệnh Sản Xuất Mới</h3>
        
        <form action="view_order.php" method="GET" target="_blank">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="fw-bold">1. Chọn Mã Hàng</label>
                    <select name="ma_sp" id="ma_sp" class="form-select" required onchange="loadVersions(this.value)">
                        <option value="">-- Chọn sản phẩm --</option>
                        <?php foreach($products as $p): ?>
                            <option value="<?= $p['ma_sp'] ?>"><?= $p['ma_sp'] ?> - <?= $p['ten_sp'] ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="fw-bold">2. Chọn Phiên Bản Công Thức</label>
                    <select name="phien_ban" id="phien_ban" class="form-select" required>
                        <option value="">-- Chọn mã hàng trước --</option>
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="fw-bold">3. Tổng Khối Lượng Sản Xuất (kg)</label>
                    <input type="number" name="tong_kl" class="form-control" placeholder="Ví dụ: 9700" required>
                </div>

                <div class="col-12 mt-4">
                    <button type="submit" class="btn btn-success btn-lg w-100 fw-bold">
                        <i class="bi bi-printer"></i> XEM & IN LỆNH SẢN XUẤT
                    </button>
                </div>
            </div>
        </form>
    </div>

    <script>
    function loadVersions(ma_sp) {
        if (!ma_sp) return;
        fetch('get_versions.php?ma_sp=' + ma_sp)
            .then(response => response.json())
            .then(data => {
                let html = '<option value="">-- Chọn phiên bản --</option>';
                data.forEach(v => {
                    html += `<option value="${v.phien_ban}">Phiên bản ${v.phien_ban} (Hàm lượng rắn: ${v.solids}%)</option>`;
                });
                document.getElementById('phien_ban').innerHTML = html;
            });
    }
    </script>
</body>
</html>