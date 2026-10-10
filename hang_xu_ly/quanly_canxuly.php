<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Trang: Quản Lý Phân Hệ Kho Hàng Cần Xử Lý (Hàng Lỗi / Trả Về) - V2.8
 * Tối ưu: Chuyển đổi toàn bộ cấu trúc hiển thị sang cặp dấu ngoặc nhọn { } để sửa triệt để lỗi Syntax Parser Error.
 */
require '../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

// Tải danh mục thành phẩm để phục vụ chọn mặt hàng khi lập phiếu nhập thủ công
$sql_products = "SELECT ma_hang, ten_hang, don_vi_tinh FROM danh_muc_thanh_pham ORDER BY ma_hang ASC";
$danh_muc_sp = $pdo->query($sql_products)->fetchAll(PDO::FETCH_ASSOC);

// 1. Tải toàn bộ danh sách bãi lỗi hiện tại liên thông danh_muc_thanh_pham
$sql_list = "SELECT cxl.*, d.ten_hang 
             FROM kho_can_xu_ly cxl
             JOIN danh_muc_thanh_pham d ON cxl.ma_sp = d.ma_hang
             WHERE cxl.so_kien > 0
             ORDER BY cxl.ngay_vao DESC";
$hang_loi = $pdo->query($sql_list)->fetchAll(PDO::FETCH_ASSOC);

// 2. Tải lịch sử 10 lệnh xử lý gần nhất liên thông danh_muc_thanh_pham
$sql_history = "SELECT h.*, d.ten_hang 
                FROM nhat_ky_xu_ly_hang_loi h
                JOIN danh_muc_thanh_pham d ON h.ma_sp = d.ma_hang
                ORDER BY h.ngay_xu_ly DESC LIMIT 10";
$lich_su = $pdo->query($sql_history)->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>AMIBOND | Kho Hàng Cần Xử Lý</title>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root { --ami-navy: #1e293b; --ami-amber: #d97706; --ami-rose: #e11d48; --ami-emerald: #10b981; }
        body { background: #f1f5f9; font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 30px; }
        .table-card { background: #fff; border-radius: 14px; border: 1px solid #e2e8f0; overflow: hidden; box-shadow: 0 10px 15px -3px rgba(0,0,0,0.02); }
        .style-modal .form-label { font-size: 11.5px; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 0.5px; }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>
    
    <div class="main-content">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h4 class="fw-bold mb-1 text-dark"><i class="bi bi-shield-exclamation text-warning me-2"></i>KHO HÀNG CẦN XỬ LÝ</h4>
                <p class="text-muted small mb-0">Khu vực lưu trữ hàng hết hạn, lỗi chỉ số kỹ thuật, keo thu hồi chờ lệnh xử lý tái chế.</p>
            </div>
            <div class="d-flex gap-2 no-print">
                <button type="button" class="btn btn-success fw-bold rounded-3 small px-3 shadow-sm" data-bs-toggle="modal" data-bs-target="#importModal">
                    <i class="bi bi-plus-circle-fill me-1"></i> NHẬP KHO LỖI (TỪ PHIẾU GIẤY)
                </button>
                <button type="button" class="btn btn-primary fw-bold rounded-3 small px-3 shadow-sm" data-bs-toggle="modal" data-bs-target="#exportModal">
                    <i class="bi bi-dash-circle-fill me-1"></i> XUẤT KHO LỖI (TÁI CHẾ / PHỤC HỒI)
                </button>
                <button onclick="window.print()" class="btn btn-light border rounded-3 fw-semibold small"><i class="bi bi-printer me-1"></i> In báo cáo bãi</button>
            </div>
        </div>

        <div class="card table-card mb-4">
            <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
                <span class="fw-bold text-dark mb-0"><i class="bi bi-grid-3x3-gap me-2 text-secondary"></i>Danh sách phế phẩm / Hàng lỗi đang tồn bãi</span>
                <span class="badge bg-danger rounded-pill fw-bold"><?= count($hang_loi) ?> Mã kiểm định</span>
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0 table-hover">
                    <thead style="background: #f8fafc; font-size: 11.5px;" class="text-uppercase text-secondary fw-bold">
                        <tr>
                            <th class="ps-3" width="5%">STT</th>
                            <th width="15%">Mã Quy Cách</th>
                            <th width="25%">Tên Gọi Thương Phẩm</th>
                            <th width="12%">Số Lô Gốc</th>
                            <th width="10%" class="text-center">Số Lượng</th>
                            <th width="15%">Phân Loại Lỗi</th>
                            <th width="15%" class="no-print text-center">Hành Động</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        if (empty($hang_loi)) { 
                        ?>
                            <tr>
                                <td colspan="7" class="text-center py-5 text-muted fw-semibold">🎉 Tuyệt vời! Hiện tại bãi trống, không có hàng lỗi tồn đọng.</td>
                            </tr>
                        <?php 
                        } else { 
                            foreach ($hang_loi as $index => $item) {
                        ?>
                                <tr>
                                    <td class="ps-3 text-muted"><?= $index + 1 ?></td>
                                    <td><span class="fw-bold text-primary font-monospace"><?= $item['ma_sp'] ?></span></td>
                                    <td class="fw-semibold text-dark"><?= htmlspecialchars($item['ten_hang']) ?></td>
                                    <td><span class="badge bg-light text-dark border font-monospace fw-normal"><?= $item['ma_lo'] ?></span></td>
                                    <td class="text-center fw-bold text-danger fs-5"><?= (float)$item['so_kien'] ?> <small class="fs-6 fw-normal text-muted"><?= $item['don_vi_tinh'] ?></small></td>
                                    <td><span class="badge bg-amber-100 text-amber-800 border border-warning px-2 py-1" style="color:#b45309; background:#fef3c7;"><?= $item['loai_loi'] ?></span></td>
                                    <td class="no-print text-center">
                                        <button onclick="openActionModal(<?= $item['id'] ?>, '<?= $item['ma_sp'] ?>', '<?= $item['ma_lo'] ?>', <?= $item['so_kien'] ?>, '<?= $item['don_vi_tinh'] ?>')" 
                                                class="btn btn-warning btn-sm fw-bold rounded-pill px-3 shadow-sm text-dark">
                                            <i class="bi bi-gear-fill me-1"></i> RA LỆNH XỬ LÝ
                                        </button>
                                    </td>
                                </tr>
                        <?php 
                            } 
                        } 
                        ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card table-card no-print">
            <div class="card-header bg-light py-3">
                <h6 class="fw-bold mb-0 text-secondary"><i class="bi bi-clock-history me-2"></i>Nhật ký hạch toán lệnh giải quyết hàng lỗi gần đây</h6>
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0 small">
                    <thead class="text-muted text-uppercase">
                        <tr>
                            <th class="ps-3">Mã Lệnh</th>
                            <th>Mã Quy Cách</th>
                            <th>Tên Quy Cách</th>
                            <th>Số Lô</th>
                            <th class="text-center">Sản Lượng</th>
                            <th>Phương Án Giải Quyết</th>
                            <th>Người Lập</th>
                            <th>Ngày Hạch Toán</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        foreach ($lich_su as $l) { 
                        ?>
                            <tr class="table-light">
                                <td class="ps-3 font-monospace fw-bold text-dark"><?= $l['ma_phieu_xl'] ?></td>
                                <td class="font-monospace fw-semibold"><?= $l['ma_sp'] ?></td>
                                <td class="fw-semibold text-muted"><?= htmlspecialchars($l['ten_hang']) ?></td>
                                <td class="font-monospace"><?= $l['ma_lo'] ?></td>
                                <td class="text-center fw-bold text-success"><?= (float)$l['so_luong_xl'] ?></td>
                                <td><span class="badge bg-dark fw-bold px-2 py-1"><?= $l['phuong_an_xl'] ?></span></td>
                                <td class="text-muted"><?= $l['nguoi_thuc_hien'] ?></td>
                                <td class="text-muted"><?= date('d/m/Y H:i', strtotime($l['ngay_xu_ly'])) ?></td>
                            </tr>
                        <?php 
                        } 
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="modal fade" id="actionModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content style-modal" style="border-radius:16px; overflow:hidden;">
                <div class="modal-header text-white px-4" style="background: var(--ami-navy);">
                    <h5 class="modal-title fw-bold">⚙️ THIẾT LẬP PHƯƠNG ÁN XỬ LÝ</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="formAction">
                    <input type="hidden" name="action_type" value="REPROCESS_EXISTING">
                    <input type="hidden" name="id_loi" id="modal_id_loi">
                    <div class="modal-body p-4">
                        <div class="p-3 rounded-3 mb-3 border border-warning" style="background:#fffb6a1c;">
                            <div class="small text-muted text-uppercase fw-bold mb-1">Mặt hàng đang cấu hình lệnh:</div>
                            <div class="fw-bold fs-5 text-dark" id="modal_product_lbl">Mã SP - Tên SP</div>
                            <div class="small text-muted font-monospace mt-1" id="modal_batch_lbl">Số lô: --- | Tồn kho lỗi sẵn có: 0</div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">1. Nhập sản lượng thực hiện xử lý</label>
                            <div class="input-group">
                                <input type="number" step="0.1" name="so_luong_xl" id="modal_qty_input" class="form-control fw-bold text-center text-danger fs-4" min="0.1" required>
                                <span class="input-group-text fw-bold text-dark px-3" id="modal_unit_lbl">KIỆN</span>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">2. Quyết định phương án xử lý</label>
                            <select name="phuong_an_xl" class="form-select fw-bold" required style="border: 2px solid #cbd5e1;">
                                <option value="">-- Chọn phương án xử lý chứng từ --</option>
                                <option value="TÁI CHẾ (NẤU LẠI)">♻️ TÁI CHẾ (Đổ ngược về bồn lỏng Mẹ nấu lại)</option>
                                <option value="TIÊU HỦY HOÀN TOÀN">🗑️ TIÊU HỦY (Xuất hủy phế phẩm khỏi nhà máy)</option>
                                <option value="THANH LÝ GIÁ RẺ">💰 THANH LÝ (Bán giá rẻ phế liệu thu hồi vốn)</option>
                            </select>
                        </div>

                        <div class="mb-0">
                            <label class="form-label">3. Ghi chú lý do nội bộ</label>
                            <textarea name="ghi_chu_xl" class="form-control text-muted" placeholder="Nhập diễn giải chi tiết cho lệnh này..." rows="2"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer bg-light px-4 py-3">
                        <button type="button" class="btn btn-secondary rounded-pill px-3 fw-semibold" data-bs-dismiss="modal">Hủy bỏ</button>
                        <button type="button" onclick="executeSubmit('formAction')" class="btn btn-danger rounded-pill px-4 fw-bold shadow-sm" style="background:var(--ami-rose); border:none;">
                            <i class="bi bi-check-circle-fill me-1"></i> PHÊ DUYỆT GHI SỔ KHO
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="importModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content style-modal" style="border-radius:16px; overflow:hidden;">
                <div class="modal-header text-white px-4" style="background: var(--ami-emerald);">
                    <h5 class="modal-title fw-bold">📥 LẬP PHIẾU NHẬP KHO CẦN XỬ LÝ</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="formImport">
                    <input type="hidden" name="action_type" value="MANUAL_IMPORT">
                    <div class="modal-body p-4">
                        <div class="mb-3">
                            <label class="form-label">Chọn mặt hàng thành phẩm</label>
                            <select name="ma_sp" class="form-select fw-bold" required style="border: 2px solid #cbd5e1;">
                                <option value="">-- Chọn thành phẩm thương mại --</option>
                                <?php 
                                foreach ($danh_muc_sp as $sp) { 
                                ?>
                                    <option value="<?= $sp['ma_hang'] ?>"><?= $sp['ma_hang'] ?> - <?= htmlspecialchars($sp['ten_hang']) ?> (<?= $sp['don_vi_tinh'] ?>)</option>
                                <?php 
                                } 
                                ?>
                            </select>
                        </div>
                        <div class="row">
                            <div class="col-6 mb-3">
                                <label class="form-label">Số Lô Sản Xuất Gốc</label>
                                <input type="text" name="ma_lo" class="form-control font-monospace fw-bold" placeholder="VD: L250526" required>
                            </div>
                            <div class="col-6 mb-3">
                                <label class="form-label">Số Lượng Nhập Bãi</label>
                                <input type="number" step="0.1" name="so_kien" class="form-control fw-bold text-center text-danger" placeholder="0.0" min="0.1" required>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Lý do nhập kho lỗi / Nguồn gốc</label>
                            <select name="loai_loi" class="form-select fw-bold" required>
                                <option value="KHÁCH HÀNG TRẢ VỀ">⚠️ Khách hàng khiếu nại trả về</option>
                                <option value="LỖI CHỈ SỐ PH/ĐỘ NHỚT">🧪 Phòng KCS bác bỏ (Lỗi chỉ số hóa học)</option>
                                <option value="HẾT HẠN SỬ DỤNG">📅 Hàng lưu kho quá hạn sử dụng</option>
                                <option value="BỂ VỠ/HƯ HỎNG BAO BÌ">📦 Lỗi đóng gói/Bể vỡ bao bì cơ học</option>
                            </select>
                        </div>
                        <div class="mb-0">
                            <label class="form-label">Diễn giải chi tiết biên bản giấy kèm theo</label>
                            <textarea name="ghi_chu_xl" class="form-control" placeholder="Nhập tên khách hàng trả hoặc số biên bản KCS..." rows="2" required></textarea>
                        </div>
                    </div>
                    <div class="modal-footer bg-light px-4 py-3">
                        <button type="button" class="btn btn-secondary rounded-pill px-3 fw-semibold" data-bs-dismiss="modal">Hủy bỏ</button>
                        <button type="button" onclick="executeSubmit('formImport')" class="btn btn-success rounded-pill px-4 fw-bold shadow-sm">Xác Nhận Nhập Bãi</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="exportModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content style-modal" style="border-radius:16px; overflow:hidden;">
                <div class="modal-header text-white px-4" style="background: var(--ami-amber);">
                    <h5 class="modal-title fw-bold">📤 LẬP PHIẾU XUẤT KHO CẦN XỬ LÝ</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="formExport">
                    <input type="hidden" name="action_type" value="MANUAL_EXPORT">
                    <div class="modal-body p-4">
                        <div class="mb-3">
                            <label class="form-label">Chọn Mã Hàng Cần Xuất Khấu Trừ</label>
                            <select name="id_loi" class="form-select fw-bold" required style="border: 2px solid #cbd5e1;">
                                <option value="">-- Chọn lô lỗi hiện có trên bãi --</option>
                                <?php 
                                foreach ($hang_loi as $hl) { 
                                ?>
                                    <option value="<?= $hl['id'] ?>"><?= $hl['ma_sp'] ?> - Lô: <?= $hl['ma_lo'] ?> [Tồn bãi: <?= (float)$hl['so_kien'] ?> <?= $hl['don_vi_tinh'] ?>]</option>
                                <?php 
                                } 
                                ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Số Lượng Thực Xuất</label>
                            <input type="number" step="0.1" name="so_luong_xl" class="form-control fw-bold text-center text-primary fs-4" placeholder="0.0" min="0.1" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Mục Đích Đích Đến Khi Xuất Kho</label>
                            <select name="phuong_an_xl" class="form-select fw-bold" required>
                                <option value="XUẤT PHỤC HỒI - VỀ KHO THÀNH PHẨM">✅ TRẢ VỀ KHO THÀNH PHẨM (Lab duyệt đạt chuẩn)</option>
                                <option value="TÁI CHẾ (NẤU LẠI)">♻️ CHUYỂN XƯỞNG SẢN XUẤT (Nấu lại thành phẩm)</option>
                                <option value="TIÊU HỦY HOÀN TOÀN">🗑️ XUẤT TIÊU HỦY BIÊN BẢN (Hủy bỏ ra môi trường)</option>
                            </select>
                        </div>
                        <div class="mb-0">
                            <label class="form-label">Căn cứ lệnh điều động / Ghi chú</label>
                            <textarea name="ghi_chu_xl" class="form-control" placeholder="Nhập diễn giải lý do cấp xuất..." rows="2" required></textarea>
                        </div>
                    </div>
                    <div class="modal-footer bg-light px-4 py-3">
                        <button type="button" class="btn btn-secondary rounded-pill px-3 fw-semibold" data-bs-dismiss="modal">Hủy bỏ</button>
                        <button type="button" onclick="executeSubmit('formExport')" class="btn btn-warning rounded-pill px-4 fw-bold text-dark shadow-sm">Xác Nhận Xuất Bãi</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        let actionBsModal;

        function openActionModal(id, maSp, maLo, soKien, unit) {
            document.getElementById('modal_id_loi').value = id;
            document.getElementById('modal_product_lbl').innerText = maSp;
            document.getElementById('modal_batch_lbl').innerText = `Số Lô gốc: ${maLo} | Hiện trạng kẹt tại bãi lỗi: ${soKien} ${unit}`;
            document.getElementById('modal_unit_lbl').innerText = unit.toUpperCase();
            
            const qtyInput = document.getElementById('modal_qty_input');
            qtyInput.value = soKien;
            qtyInput.max = soKien;

            if(!actionBsModal) actionBsModal = new bootstrap.Modal(document.getElementById('actionModal'));
            actionBsModal.show();
        }

        function executeSubmit(formId) {
            const form = document.getElementById(formId);
            if(!form.checkValidity()) { form.reportValidity(); return; }

            Swal.fire({
                title: 'Xác nhận hạch toán chứng từ kho?',
                text: "Hệ thống sẽ thực hiện cập nhật và điều phối dữ liệu tồn bãi liên thông ngay lập tức!",
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#1e293b',
                confirmButtonText: 'Đồng ý ghi sổ',
                cancelButtonText: 'Hủy bỏ'
            }).then((res) => {
                if(res.isConfirmed) {
                    fetch('api_xu_ly_hang_loi.php', {
                        method: 'POST',
                        body: new FormData(form)
                    })
                    .then(r => r.json())
                    .then(data => {
                        if(data.status === 'success') {
                            const activeModalEl = document.querySelector('.modal.show');
                            if(activeModalEl) {
                                const modalInstance = bootstrap.Modal.getInstance(activeModalEl);
                                if(modalInstance) modalInstance.hide();
                            }
                            Swal.fire('Thành công!', data.msg, 'success').then(() => {
                                location.reload();
                            });
                        } else {
                            Swal.fire('Lỗi hạch toán', data.msg, 'error');
                        }
                    })
                    .catch(() => {
                        Swal.fire('Lỗi kết nối', 'Không thể gửi yêu cầu đến máy chủ API xử lý!', 'error');
                    });
                }
            });
        }
    </script>
</body>
</html>