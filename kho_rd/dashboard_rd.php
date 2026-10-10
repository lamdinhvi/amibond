<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * FILE: dashboard_rd.php
 * PHÂN HỆ: R&D - Quản lý kho thí nghiệm & Phát triển mẫu
 * KHẮC PHỤC: Bổ sung cấu trúc cấu hình Phân loại nguyên liệu (Sản xuất, kép, thương mại) khi liên thông mã nhà máy
 */
require '../config.php';

// Lấy danh sách nguyên liệu thử nghiệm
$stmt = $pdo->query("SELECT * FROM nguyen_lieu_thu_nghiem ORDER BY id DESC");
$materials = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>AMIBOND - Kho Thí Nghiệm & Phát Triển</title>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { background-color: #f8fafc; font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 35px; }
        .misa-card { border: none; border-radius: 12px; background: #fff; box-shadow: 0 4px 12px rgba(0,0,0,0.02); border: 1px solid #e2e8f0; overflow: hidden; }
        .misa-header { background: #1e293b; color: white; padding: 15px 25px; font-weight: 700; font-size: 14px; }
        .table-rd thead th { font-size: 12px; vertical-align: middle; text-align: center; background: #f8f9fa; color: #475569; font-weight: 700; padding: 12px 8px; }
    </style>
</head>
<body>

<?php include '../sidebar.php'; ?>

<div class="main-content">
    <?php if (isset($_GET['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm rounded-3 mb-3" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i> <strong>Thành công!</strong> Giao dịch cập nhật kho thí nghiệm R&D đã được ghi nhận khép kín.
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['success_convert'])): ?>
        <div class="alert alert-primary alert-dismissible fade show border-0 shadow-sm rounded-3 mb-3" role="alert">
            <i class="bi bi-rocket-takeoff-fill me-2"></i> <strong>Nâng cấp thành công!</strong> Đã chuyển giao vật tư sang kho sản xuất và cấp mã định danh chuẩn: <span class="badge bg-dark font-monospace"><?= htmlspecialchars($_GET['success_convert']) ?></span>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="text-darkfw-bold mb-1">🧪 KHO THÍ NGHIỆM & PHÁT TRIỂN (R&D)</h4>
            <small class="text-muted fw-semibold">Quản lý bãi mẫu thử nghiệm và danh mục hóa chất chưa cấp mã sản xuất</small>
        </div>
        <button class="btn btn-success fw-bold rounded-3 shadow-sm px-4" data-bs-toggle="modal" data-bs-target="#modalNhapXuat">
            <i class="bi bi-plus-circle me-1.5"></i> Nhập / Xuất Kho R&D
        </button>
    </div>

    <div class="misa-card">
        <div class="misa-header d-flex justify-content-between align-items-center">
            <span><i class="bi bi-funnel-fill me-2"></i>Danh mục vật tư bãi mẫu Lab hiện hành</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle table-rd mb-0 text-center">
                <thead>
                    <tr>
                        <th width="60">STT</th>
                        <th class="text-start" style="width: 30%;">Tên Nguyên Liệu Mẫu (Chưa có mã)</th>
                        <th>Nhà Cung Cấp Mẫu</th>
                        <th class="text-end" style="padding-right: 20px;">Số Lượng Tồn</th>
                        <th>Đơn Vị Tính</th>
                        <th class="text-start">Ghi Chú Vết</th>
                        <th width="180">Tác Vụ Quy Đổi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($materials)): ?>
                        <tr><td colspan="7" class="text-center py-5 text-muted"><i class="bi bi-inbox fs-3 d-block mb-2 opacity-50"></i>Chưa có nguyên liệu thử nghiệm nào trong kho phòng Lab.</td></tr>
                    <?php else: foreach ($materials as $index => $item): ?>
                        <tr>
                            <td><?= $index + 1 ?></td>
                            <td class="text-start fw-bold text-dark"><?= htmlspecialchars($item['ten_nl_thu_nghiem']) ?></td>
                            <td class="text-muted fw-semibold"><?= htmlspecialchars($item['nha_cung_cap'] ?? 'Chưa xác định') ?></td>
                            <td class="text-end fw-bold text-danger pe-3" style="font-family: 'JetBrains Mono', monospace; font-size: 14px;"><?= number_format($item['so_luong_ton'], 2) ?></td>
                            <td><span class="badge bg-light text-primary border border-primary-subtle px-2.5 py-1.5"><?= htmlspecialchars($item['don_vi_tinh']) ?></span></td>
                            <td class="text-start small text-muted text-truncate" style="max-width: 200px;"><?= htmlspecialchars($item['ghi_chu'] ?? '') ?></td>
                            <td>
                                <?php if ((float)$item['so_luong_ton'] > 0): ?>
                                    <button class="btn btn-sm btn-warning fw-bold text-dark rounded-pill px-3 shadow-sm btn-convert" 
                                            data-id="<?= $item['id'] ?>"
                                            data-name="<?= htmlspecialchars($item['ten_nl_thu_nghiem']) ?>"
                                            data-ton="<?= $item['so_luong_ton'] ?>"
                                            data-dvt="<?= htmlspecialchars($item['don_vi_tinh']) ?>">
                                        🚀 Lên Mã Sản Xuất
                                    </button>
                                <?php else: ?>
                                    <span class="badge bg-light text-secondary border rounded-pill px-2.5">Hết hàng mẫu</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="modalNhapXuat" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="api_rd_action.php" method="POST" class="modal-content border-0 shadow">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title fw-bold"><i class="bi bi-box-seam me-2"></i>Giao dịch Kho Thí Nghiệm</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3">
                    <label class="form-label small fw-bold">Loại giao dịch thương vụ</label>
                    <select name="loai_giao_dich" class="form-select" required>
                        <option value="NHAP_MAU">📥 Nhập mẫu thử nghiệm mới (Cộng dồn)</option>
                        <option value="XUAT_TEST">📤 Xuất kho bãi phá mẫu test nghiên cứu</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Tên Nguyên Liệu Mẫu</label>
                    <input type="text" name="ten_nl_thu_nghiem" class="form-control" placeholder="Gõ chính xác tên hóa chất mẫu..." required>
                    <div class="form-text text-muted">Nếu trùng tên có sẵn, hệ thống tự động cộng/trừ tồn kho.</div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label small fw-bold">Số lượng trọng tải</label>
                        <input type="number" step="0.01" name="so_luong" class="form-control text-end fw-bold" placeholder="0.00" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label small fw-bold">Đơn vị tính quy chuẩn</label>
                        <input type="text" name="don_vi_tinh" class="form-control text-center font-monospace" value="kg" required>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Quy cách đóng gói mẫu</label>
                    <input type="text" name="quy_cach" class="form-control" placeholder="Chai 500ml, Can 25kg, Phuy..." required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Hạn sử dụng hóa chất (Nếu có)</label>
                    <input type="date" name="han_su_dung" class="form-control">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Nhà cung cấp / Đối tác lab gửi mẫu</label>
                    <input type="text" name="nha_cung_cap" class="form-control" placeholder="Tên hãng phân phối hóa chất...">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Ghi chú mục đích</label>
                    <textarea name="ghi_chu" class="form-control" rows="2" placeholder="Ghi mục đích test mẫu hoặc mã bồn bãi..."></textarea>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary btn-sm px-3 rounded-pill" data-bs-dismiss="modal">Đóng lại</button>
                <button type="submit" class="btn btn-success btn-sm px-4 rounded-pill fw-bold">Xác nhận thực thi</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalChuyenDoi" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form action="api_rd_convert.php" method="POST" class="modal-content border-0 shadow">
            <input type="hidden" name="id_thu_nghiem" id="inv_id">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title fw-bold"><i class="bi bi-gear-fill me-2"></i>THIẾT LẬP NÂNG CẤP THÀNH NGUYÊN LIỆU SẢN XUẤT</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="alert alert-info border-0 rounded-3 small text-dark mb-4" style="background-color: #e0f2fe;">
                    <i class="bi bi-info-circle-fill text-primary me-1.5"></i> Đang thực hiện chuyển đổi cho vật tư: <strong id="lbl_ten_cu" class="text-primary"></strong> 
                    <br>&nbsp;&nbsp;&nbsp;&nbsp;Tồn thực tế bãi phòng Lab: <strong id="lbl_ton_cu" class="text-danger"></strong> <span id="lbl_dvt_cu" class="fw-bold text-muted"></span>
                </div>
                
                <h6 class="fw-bold border-bottom pb-2 text-dark text-uppercase small" style="letter-spacing: 0.5px;"><i class="bi bi-qr-code text-primary me-1"></i> 1. Cấp thông tin định danh quy chuẩn sản xuất</h6>
                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label class="form-label small fw-bold text-danger">Mã Nguyên Liệu Mới (*)</label>
                        <input type="text" name="ma_nl_moi" class="form-control font-monospace fw-bold" placeholder="Ví dụ: NL-PGA-01" style="text-transform: uppercase;" required>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label small fw-bold text-dark">Tính chất danh mục kho</label>
                        <select name="danh_muc_nl" class="form-select fw-bold text-primary" required>
                            <option value="SX_THUAN">🏭 Phục vụ sản xuất thuần</option>
                            <option value="SX_THUONG_MAI">🔄 Hàng kép (Sản xuất + Thương mại)</option>
                            <option value="THUONG_MAI_THUAN">🛒 Hàng thương mại thuần túy</option>
                        </select>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label small fw-bold">Tên Chuẩn Hóa Nhà Máy</label>
                        <input type="text" name="ten_nl_chinh_thuc" id="txt_ten_chinh_thuc" class="form-control fw-bold" required>
                    </div>
                </div>

                <h6 class="fw-bold border-bottom pb-2 pt-2 text-dark text-uppercase small" style="letter-spacing: 0.5px;"><i class="bi bi-truck text-success me-1"></i> 2. Định lượng điều chuyển kho bãi</h6>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label small fw-bold">Số lượng bốc sang Kho Sản Xuất chính thức</label>
                        <input type="number" step="0.01" name="so_luong_chuyen" id="num_so_luong_chuyen" class="form-control text-end fw-bold text-primary fs-5" required>
                        <div class="form-text text-muted">Hệ thống tự động khấu trừ kho Lab mẹ và đẩy sang bãi xưởng sản xuất.</div>
                    </div>
                    <div class="col-md-3 col-6 mb-3">
                        <label class="form-label small fw-bold text-muted">Ngưỡng báo thiếu (Min)</label>
                        <input type="number" step="0.01" name="ton_kho_toi_thieu" class="form-control text-center font-monospace" value="500">
                    </div>
                    <div class="col-md-3 col-6 mb-3">
                        <label class="form-label small fw-bold text-muted">Sức chứa tối đa (Max)</label>
                        <input type="number" step="0.01" name="ton_kho_toi_da" class="form-control text-center font-monospace" value="5000">
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary btn-sm px-3 rounded-pill" data-bs-dismiss="modal">Hủy bỏ</button>
                <button type="submit" class="btn btn-primary btn-sm px-4 rounded-pill fw-bold">Xác nhận cấp mã & Chuyển kho</button>
            </div>
        </form>
    </div>
</div>

<script>
// Kích hoạt dữ liệu đưa vào modal quy đổi khi bấm nút chuyên môn
document.querySelectorAll('.btn-convert').forEach(btn => {
    btn.addEventListener('click', function() {
        document.getElementById('inv_id').value = this.dataset.id;
        document.getElementById('lbl_ten_cu').innerText = this.dataset.name;
        document.getElementById('txt_ten_chinh_thuc').value = this.dataset.name;
        document.getElementById('lbl_ton_cu').innerText = this.dataset.ton;
        document.getElementById('num_so_luong_chuyen').max = this.dataset.ton;
        document.getElementById('num_so_luong_chuyen').value = this.dataset.ton;
        document.getElementById('lbl_dvt_cu').innerText = this.dataset.dvt;
        
        var modal = new bootstrap.Modal(document.getElementById('modalChuyenDoi'));
        modal.show();
    });
});
</script>
</body>
</html>