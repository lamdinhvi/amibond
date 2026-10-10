<?php
require 'config.php';
$ma_lo = $_GET['ma_lo'] ?? ''; // Nhập mã lô từ tờ giấy

// Lấy thông tin lệnh sản xuất dựa trên mã lô (giả sử bạn đã lưu lúc in)
// Nếu chưa lưu lúc in, ta có thể lấy lại dựa trên mã SP và phiên bản
$ma_sp = $_GET['ma_sp']; 
$phien_ban = $_GET['v'];
$tong_kl = $_GET['kl'];

$stmt = $pdo->prepare("SELECT ct.*, nl.ten_nl FROM cong_thuc_san_pham ct 
                       JOIN nguyen_lieu nl ON ct.ma_nl = nl.ma_nl 
                       WHERE ma_sp = ? AND phien_ban = ?");
$stmt->execute([$ma_sp, $phien_ban]);
$recipe = $stmt->fetchAll();

// Lấy toàn bộ danh sách NVL để chọn loại thay thế
$all_nl = $pdo->query("SELECT ma_nl, ten_nl FROM nguyen_lieu GROUP BY ma_nl")->fetchAll();
?>

<form action="process_sync_stock.php" method="POST">
    <input type="hidden" name="ma_lo" value="<?= $ma_lo ?>">
    <input type="hidden" name="tong_kl" value="<?= $tong_kl ?>">

    <table class="table table-bordered">
        <thead>
            <tr>
                <th>NVL Theo Công Thức</th>
                <th>Tỉ Lệ %</th>
                <th>NVL Thực Tế (Sửa nếu thay thế)</th>
                <th>KL Thực Tế (kg)</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach($recipe as $index => $row): ?>
            <tr>
                <td><?= $row['ten_nl'] ?> (<?= $row['ma_nl'] ?>)</td>
                <td><?= $row['ti_le_phan_tram'] ?>%</td>
                <td>
                    <select name="actual_ma_nl[]" class="form-select">
                        <?php foreach($all_nl as $nl): ?>
                            <option value="<?= $nl['ma_nl'] ?>" <?= ($nl['ma_nl'] == $row['ma_nl']) ? 'selected' : '' ?>>
                                <?= $nl['ma_nl'] ?> - <?= $nl['ten_nl'] ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </td>
                <td>
                    <input type="number" step="0.1" name="actual_kl[]" 
                           value="<?= ($row['ti_le_phan_tram'] / 100) * $tong_kl ?>" class="form-control">
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <button type="submit" class="btn btn-danger fw-bold">XÁC NHẬN HOÀN THÀNH & TRỪ KHO THỰC TẾ</button>
</form>