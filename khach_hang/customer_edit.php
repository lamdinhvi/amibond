<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Trang: Chỉnh Sửa Hồ Sơ Đối Tác Hợp Nhất (V7.4 - Bổ sung tích chọn loại đối tượng linh hoạt hai chiều)
 * Tính năng: Cho phép đổi mã KH, phục hồi dữ liệu cũ, liên thông kế toán/công nợ, lưu không reload trang (AJAX), thông báo nổi thành công.
 */
require '../config.php';
require 'functions_customer.php';

// 1. Kiểm tra ID đối tác
$ma_kh = isset($_GET['id']) ? trim($_GET['id']) : '';
if (empty($ma_kh)) {
    die("Thiếu mã khách hàng / đối tác!");
}

// 2. Lấy dữ liệu đối tác hiện tại từ danh_muc_khach_hang
$customer = getCustomerDetail($pdo, $ma_kh);
if (!$customer) {
    die("Không tìm thấy thông tin đối tác này!");
}

// Kiểm tra loại đối tác để làm fallback đường lùi mặc định
$is_supplier_partner = (($customer['is_nha_cung_cap'] ?? 0) == 1 || strpos($ma_kh, 'NCC') === 0);
$default_fallback = $is_supplier_partner ? 'supplier_list.php' : 'customer_list.php';

// Tách chuỗi email thành mảng để hiển thị vào các ô repeater
$email_list = [];
if (!empty($customer['email_KH'])) {
    $email_list = explode(',', $customer['email_KH']);
}

// 3. Lấy danh sách tài khoản ngân hàng giao dịch của đối tác
$banks = $pdo->prepare("SELECT * FROM khach_hang_ngan_hang WHERE ma_kh = ? ORDER BY is_default DESC, id ASC");
$banks->execute([$ma_kh]);
$bank_list = $banks->fetchAll();

// 4. Lấy danh sách địa chỉ giao hàng / kho hàng
$addresses = $pdo->prepare("SELECT * FROM khach_hang_dia_chi WHERE ma_kh = ? ORDER BY is_default DESC, id ASC");
$addresses->execute([$ma_kh]);
$address_list = $addresses->fetchAll();

// 5. Lấy danh sách nhân sự liên hệ phòng ban
$contacts = $pdo->prepare("SELECT * FROM khach_hang_lien_he WHERE ma_kh = ? ORDER BY id ASC");
$contacts->execute([$ma_kh]);
$contact_list = $contacts->fetchAll();

// 6. Lấy danh sách nhóm khách hàng
$groups = getAllCustomerGroups($pdo);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Chỉnh sửa đối tác: <?= htmlspecialchars($customer['ten_khach_hang']) ?></title>
    <?php include '../head_assets.php'; ?>
    <!-- Tích hợp SweetAlert2 để bật Toast thông báo siêu mượt -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        :root { --ami-primary: #0d6efd; --ami-supplier: #d97706; --ami-bg: #f4f7fe; }
        body { background-color: var(--ami-bg); font-family: 'Inter', sans-serif; }
        .edit-card { border: none; border-radius: 24px; box-shadow: 0 10px 40px rgba(0,0,0,0.04); background: #fff; }
        .section-title { font-size: 0.85rem; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 20px; display: flex; align-items: center; transition: all 0.3s ease; }
        .section-title::after { content: ""; flex: 1; height: 1px; background: #e2e8f0; margin-left: 15px; }
        .section-title-ncc { color: #b45309 !important; }
        .repeater-item { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 16px; padding: 20px; margin-bottom: 15px; position: relative; }
        .btn-remove { position: absolute; top: -10px; right: -10px; background: #ef4444; color: white; border-radius: 50%; width: 26px; height: 26px; border: none; display: flex; align-items: center; justify-content: center; font-size: 1.2rem; cursor: pointer; box-shadow: 0 4px 10px rgba(239, 68, 68, 0.3); z-index: 5; }
        .profit-preview { background: #f0f7ff; border-radius: 12px; padding: 15px; border: 1px dashed #0d6efd; }
        .bg-erp-light { background-color: #f1f5f9; border-radius: 12px; padding: 15px; }
        .checkbox-group-erp { background: #fff; border: 1px solid #dee2e6; border-radius: 10px; padding: 10px 15px; transition: 0.3s; }
        .bg-dual-highlight { background-color: #fef3c7 !important; border-color: #fde68a !important; }
        #alert-toast-container { position: fixed; top: 20px; right: 20px; z-index: 9999; min-width: 320px; }
    </style>
</head>
<body>

<?php include '../sidebar.php'; ?>

<!-- KHU VỰC CHỨA THÔNG BÁO TỰ ĐỘNG -->
<div id="alert-toast-container"></div>

<div class="main-content p-4">
    <div class="container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <!-- NÚT QUAY LẠI UNDO TRÌNH DUYỆT -->
                <button type="button" class="btn btn-light border rounded-pill px-4 shadow-sm fw-bold small text-secondary" onclick="smartUndo('<?= $default_fallback ?>')">
                    <i class="bi bi-arrow-left me-1"></i> QUAY LẠI
                </button>

                <h3 class="fw-bold text-dark mt-3 mb-0" id="main_heading">
                    <i class="bi <?= $is_supplier_partner ? 'bi-truck text-warning' : 'bi-person-gear text-primary' ?> me-2" id="main_icon"></i>
                    <span id="main_title_text">CẬP NHẬT HỒ SƠ ĐỐI TÁC HỢP NHẤT</span>
                </h3>
            </div>
            
            <!-- KHU VỰC CHỈNH SỬA MÃ KHÁCH HÀNG -->
            <div class="text-end" style="width: 300px;">
                <div class="input-group input-group-sm shadow-sm">
                    <span class="input-group-text bg-white fw-bold text-secondary">Mã ĐT:</span>
                    <input type="text" name="new_ma_kh" class="form-control fw-bold font-monospace text-uppercase text-primary" value="<?= htmlspecialchars($ma_kh) ?>" required form="editForm">
                </div>
                <div class="form-text text-muted small mt-1">Có thể thay đổi mã định danh đối tác.</div>
            </div>
        </div>

        <form action="process_edit_customer.php" method="POST" id="editForm">
            <!-- Lưu vết mã cũ phục vụ việc update khóa chính & khóa ngoại liên thông -->
            <input type="hidden" name="old_ma_kh" value="<?= htmlspecialchars($ma_kh) ?>">

            <div class="row g-4">
                <div class="col-lg-8">
                    <div class="edit-card p-4 p-md-5 mb-4">
                        
                        <!-- BLOCK 1: THÔNG TIN PHÁP NHÂN & VAI TRÒ -->
                        <div class="section-title" id="sec_title_1">1. Thông tin pháp nhân & Vai trò phân hệ</div>
                        <div class="row g-3 mb-4">
                            
                            <!-- BỔ SUNG: TÍCH CHỌN LOẠI ĐỐI TƯỢNG LINH HOẠT HAI CHIỀU -->
                            <div class="col-md-12 mb-2">
                                <label class="form-label small fw-bold text-secondary d-block">Vai trò của đối tác trên hệ thống ERP (Có thể chọn đồng thời cả 2) <span class="text-danger">*</span></label>
                                <div class="d-flex gap-4 checkbox-group-erp" id="role_box_container">
                                    <div class="form-check form-check-inline mb-0">
                                        <input class="form-check-input" type="checkbox" name="is_khach_hang" id="is_khach_hang" value="1" <?= (isset($customer['is_khach_hang']) && $customer['is_khach_hang'] == 1) ? 'checked' : '' ?> onchange="handleRoleChange()">
                                        <label class="form-check-label fw-bold text-dark small" for="is_khach_hang">📊 Là Khách hàng (Mua thành phẩm)</label>
                                    </div>
                                    <div class="form-check form-check-inline mb-0">
                                        <input class="form-check-input" type="checkbox" name="is_nha_cung_cap" id="is_nha_cung_cap" value="1" <?= (isset($customer['is_nha_cung_cap']) && $customer['is_nha_cung_cap'] == 1) ? 'checked' : '' ?> onchange="handleRoleChange()">
                                        <label class="form-check-label fw-bold text-dark small" for="is_nha_cung_cap">📦 Là Nhà cung cấp (Bán nguyên liệu)</label>
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-12">
                                <label class="form-label fw-bold small">Tên công ty / Doanh nghiệp / Đối tác <span class="text-danger">*</span></label>
                                <input type="text" name="ten_khach_hang" id="ten_kh" class="form-control fw-bold text-uppercase" value="<?= htmlspecialchars($customer['ten_khach_hang']) ?>" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-bold small">Mã số thuế doanh nghiệp</label>
                                <input type="text" name="ma_so_thue" class="form-control" value="<?= htmlspecialchars($customer['ma_so_thue'] ?? '') ?>">
                            </div>

                            <div class="col-md-8">
                                <label class="form-label fw-bold small d-block">Danh sách Email liên hệ</label>
                                <div id="email-container">
                                    <?php 
                                    $emails_to_show = !empty($email_list) ? $email_list : ['']; 
                                    foreach ($emails_to_show as $mail): 
                                    ?>
                                        <div class="input-group mb-2">
                                            <input type="email" name="email_KH[]" class="form-control" value="<?= htmlspecialchars(trim($mail)) ?>" placeholder="vi_du@congty.com">
                                            <button type="button" class="btn btn-outline-danger" onclick="this.parentElement.remove()">×</button>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill mt-1" onclick="addEmail()">
                                    <i class="bi bi-plus-circle me-1"></i> Thêm Email
                                </button>
                            </div>
                            
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Điện thoại công ty</label>
                                <input type="text" name="dien_thoai_cty" class="form-control" value="<?= htmlspecialchars($customer['dien_thoai_cty'] ?? '') ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Số Fax</label>
                                <input type="text" name="fax" class="form-control" value="<?= htmlspecialchars($customer['fax'] ?? '') ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Website</label>
                                <input type="text" name="website" class="form-control" value="<?= htmlspecialchars($customer['website'] ?? '') ?>" placeholder="www.doitac.com">
                            </div>

                            <div class="col-12">
                                <label class="form-label fw-bold small">Địa chỉ văn phòng / Trụ sở chính (ĐKKD)</label>
                                <textarea name="dia_chi_dkkd" class="form-control" rows="2"><?= htmlspecialchars($customer['dia_chi_dkkd'] ?? '') ?></textarea>
                            </div>

                            <!-- BLOCK CẤU HÌNH ĐIỀU KHOẢN CÔNG NỢ CHUẨN ERP -->
                            <div class="col-12 mt-3">
                                <div class="bg-erp-light">
                                    <h6 class="fw-bold text-primary mb-3">
                                        <i class="bi bi-shield-check me-1"></i> CẤU HÌNH ĐIỀU KHOẢN & HẠN MỨC CÔNG NỢ
                                    </h6>
                                    
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label small fw-bold mb-1">Hình thức thanh toán <span class="text-danger">*</span></label>
                                            <select name="dieu_khoan_tt" class="form-select form-select-sm">
                                                <option value="TM_CK" <?= ($customer['dieu_khoan_tt'] ?? '') == 'TM_CK' ? 'selected' : '' ?>>Tiền mặt / Chuyển khoản</option>
                                                <option value="CONG_NO" <?= ($customer['dieu_khoan_tt'] ?? '') == 'CONG_NO' ? 'selected' : '' ?>>Công nợ theo kỳ</option>
                                                <option value="TRA_TRUOC" <?= ($customer['dieu_khoan_tt'] ?? '') == 'TRA_TRUOC' ? 'selected' : '' ?>>Thanh toán 100% trước khi giao</option>
                                            </select>
                                        </div>

                                        <div class="col-md-6">
                                            <label class="form-label small fw-bold mb-1">Phương thức chốt công nợ <span class="text-danger">*</span></label>
                                            <select name="loai_dieu_khoan" id="loai_dieu_khoan" class="form-select form-select-sm fw-bold text-dark" onchange="toggleCreditFields()">
                                                <option value="THEO_NGAY" <?= ($customer['loai_dieu_khoan'] ?? '') == 'THEO_NGAY' ? 'selected' : '' ?>>1. Theo số ngày giao hàng (N ngày)</option>
                                                <option value="CHOT_CUOI_THANG" <?= ($customer['loai_dieu_khoan'] ?? '') == 'CHOT_CUOI_THANG' ? 'selected' : '' ?>>2. Chốt cuối tháng (EOM)</option>
                                                <option value="CHOT_NGAY_CO_DINH" <?= ($customer['loai_dieu_khoan'] ?? '') == 'CHOT_NGAY_CO_DINH' ? 'selected' : '' ?>>3. Chốt ngày cố định hàng tháng</option>
                                                <option value="THANH_TOAN_NGAY" <?= ($customer['loai_dieu_khoan'] ?? '') == 'THANH_TOAN_NGAY' ? 'selected' : '' ?>>4. Thanh toán ngay (Không nợ)</option>
                                            </select>
                                        </div>

                                        <div class="col-md-4" id="box_so_ngay_no">
                                            <label class="form-label small fw-bold mb-1">Thời gian nợ (Tính từ ngày giao)</label>
                                            <div class="input-group input-group-sm">
                                                <input type="number" name="so_ngay_no" class="form-control text-end fw-bold" value="<?= htmlspecialchars($customer['so_ngay_no'] ?? 30) ?>">
                                                <span class="input-group-text small">ngày</span>
                                            </div>
                                        </div>

                                        <div class="col-md-4 d-none" id="box_ngay_chot">
                                            <label class="form-label small fw-bold mb-1">Ngày chốt sổ hàng tháng</label>
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text small">Ngày</span>
                                                <input type="number" name="ngay_chot_so" min="1" max="31" class="form-control text-center fw-bold" value="<?= htmlspecialchars($customer['ngay_chot_so'] ?? '') ?>" placeholder="VD: 25">
                                                <span class="input-group-text small">hàng tháng</span>
                                            </div>
                                        </div>

                                        <div class="col-md-4 d-none" id="box_gia_han">
                                            <label class="form-label small fw-bold mb-1">Hạn thanh toán sau khi chốt</label>
                                            <div class="input-group input-group-sm">
                                                <input type="number" name="so_ngay_gia_han" class="form-control text-end fw-bold" value="<?= htmlspecialchars($customer['so_ngay_gia_han'] ?? 10) ?>" placeholder="VD: 10">
                                                <span class="input-group-text small">ngày sau chốt</span>
                                            </div>
                                        </div>

                                        <div class="col-md-4">
                                            <label class="form-label small fw-bold mb-1">Hạn mức nợ tối đa (Trần nợ)</label>
                                            <div class="input-group input-group-sm">
                                                <input type="text" name="no_toi_da" class="form-control text-end fw-bold text-danger" value="<?= isset($customer['no_toi_da']) ? number_format($customer['no_toi_da']) : 0 ?>" placeholder="0 = Không giới hạn">
                                                <span class="input-group-text small">VND</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- BLOCK 2: TÀI KHOẢN NGÂN HÀNG -->
                        <div class="section-title" id="sec_title_2">2. Tài khoản ngân hàng giao dịch (Thanh toán & Công nợ)</div>
                        <div id="bank-container" class="mb-3">
                            <?php foreach($bank_list as $bank): 
                                $bank_idx = "old_" . $bank['id']; 
                            ?>
                            <div class="repeater-item">
                                <button type="button" class="btn-remove" onclick="this.parentElement.remove()">&times;</button>
                                <input type="hidden" name="ngan_hang[<?= $bank_idx ?>][id_dong]" value="<?= $bank['id'] ?>">
                                
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="small fw-bold">Số tài khoản ngân hàng <span class="text-danger">*</span></label>
                                        <input type="text" name="ngan_hang[<?= $bank_idx ?>][so_tai_khoan]" class="form-control form-control-sm fw-bold font-monospace" value="<?= htmlspecialchars($bank['so_tai_khoan']) ?>" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="small fw-bold">Tên ngân hàng (Thương hiệu/Viết tắt) <span class="text-danger">*</span></label>
                                        <input type="text" name="ngan_hang[<?= $bank_idx ?>][ten_ngan_hang]" class="form-control form-control-sm" value="<?= htmlspecialchars($bank['ten_ngan_hang']) ?>" placeholder="Ví dụ: Vietcombank, Techcombank..." required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="small fw-bold">Chi nhánh phòng giao dịch</label>
                                        <input type="text" name="ngan_hang[<?= $bank_idx ?>][chi_nhanh_nh]" class="form-control form-control-sm" value="<?= htmlspecialchars($bank['chi_nhanh_nh'] ?? '') ?>" placeholder="Ví dụ: Chi nhánh Tây Sài Gòn">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="small fw-bold">Tỉnh / Thành phố nơi mở TK</label>
                                        <input type="text" name="ngan_hang[<?= $bank_idx ?>][tinh_thanh_nh]" class="form-control form-control-sm" value="<?= htmlspecialchars($bank['tinh_thanh_nh'] ?? '') ?>" placeholder="Ví dụ: TP. Hồ Chí Minh">
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <button type="button" class="btn btn-outline-success btn-sm rounded-pill mb-5" onclick="addBank()">
                            <i class="bi bi-credit-card-2-back me-1"></i> Thêm tài khoản ngân hàng
                        </button>

                        <!-- BLOCK 3: KHO HÀNG -->
                        <div class="section-title" id="sec_title_3">3. Danh sách kho hàng / Điểm giao nhận hàng</div>
                        <div id="address-container" class="mb-3">
                            <?php foreach($address_list as$addr): 
                                $addr_idx = "old_" . $addr['id']; 
                            ?>
                            <div class="repeater-item">
                                <button type="button" class="btn-remove" onclick="this.parentElement.remove()">&times;</button>
                                <input type="hidden" name="dia_chi[<?= $addr_idx ?>][id_dong]" value="<?= $addr['id'] ?>">
                                
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label class="small fw-bold">Tên gợi nhớ (VD: Kho chính)</label>
                                        <input type="text" name="dia_chi[<?= $addr_idx ?>][ten_kho]" class="form-control form-control-sm" value="<?= htmlspecialchars($addr['ten_kho_nhanh'] ?? '') ?>" required>
                                    </div>
                                    <div class="col-md-8">
                                        <label class="small fw-bold">Địa chỉ giao nhận chi tiết <span class="text-danger">*</span></label>
                                        <input type="text" name="dia_chi[<?= $addr_idx ?>][chi_tiet]" class="form-control form-control-sm" value="<?= htmlspecialchars($addr['dia_chi_chi_tiet'] ?? '') ?>" required>
                                    </div>
                                    <div class="col-12">
                                        <label class="small fw-bold text-primary"><i class="bi bi-geo-alt-fill me-1"></i>Tọa độ GPS / Định vị chi tiết</label>
                                        <input type="text" name="dia_chi[<?= $addr_idx ?>][dinh_vi_chi_tiet]" class="form-control form-control-sm" value="<?= htmlspecialchars($addr['dinh_vi_chi_tiet'] ?? '') ?>" placeholder="Ví dụ: 10.8231, 106.6297 hoặc link chia sẻ vị trí Maps">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="small fw-bold">Người đại diện nhận hàng</label>
                                        <input type="text" name="dia_chi[<?= $addr_idx ?>][nguoi_nhan]" class="form-control form-control-sm" value="<?= htmlspecialchars($addr['nguoi_nhan_tai_kho'] ?? '') ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="small fw-bold">SĐT liên hệ tại kho</label>
                                        <input type="text" name="dia_chi[<?= $addr_idx ?>][sdt]" class="form-control form-control-sm" value="<?= htmlspecialchars($addr['sdt_nhan_tai_kho'] ?? '') ?>">
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <button type="button" class="btn btn-outline-primary btn-sm rounded-pill mb-5" onclick="addAddress()">
                            <i class="bi bi-plus-circle me-1"></i> Thêm kho hàng
                        </button>

                        <!-- BLOCK 4: NHÂN SỰ LIÊN HỆ -->
                        <div class="section-title" id="sec_title_4">4. Nhân sự liên hệ phòng ban</div>
                        <div id="contact-container" class="mb-3">
                            <?php foreach($contact_list as$con): 
                                $con_idx = "old_" . $con['id'];
                            ?>
                            <div class="repeater-item">
                                <button type="button" class="btn-remove" onclick="this.parentElement.remove()">&times;</button>
                                <input type="hidden" name="lien_he[<?= $con_idx ?>][id_dong]" value="<?= $con['id'] ?>">

                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label class="small fw-bold">Họ và tên</label>
                                        <input type="text" name="lien_he[<?= $con_idx ?>][ho_ten]" class="form-control form-control-sm" value="<?= htmlspecialchars($con['ho_ten'] ?? '') ?>" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="small fw-bold">Chức vụ phụ trách</label>
                                        <select name="lien_he[<?= $con_idx ?>][chuc_vu]" class="form-select form-select-sm">
                                            <option value="MUA_HANG" <?= ($con['chuc_vu'] ?? '') == 'MUA_HANG' ? 'selected' : '' ?>>Kinh doanh / Mua hàng</option>
                                            <option value="KE_TOAN" <?= ($con['chuc_vu'] ?? '') == 'KE_TOAN' ? 'selected' : '' ?>>Kế toán công nợ</option>
                                            <option value="THU_KHO" <?= ($con['chuc_vu'] ?? '') == 'THU_KHO' ? 'selected' : '' ?>>Quản lý kho xưởng</option>
                                            <option value="GIA_DOC" <?= ($con['chuc_vu'] ?? '') == 'GIA_DOC' ? 'selected' : '' ?>>Ban giám đốc</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="small fw-bold">Số điện thoại di động</label>
                                        <input type="text" name="lien_he[<?= $con_idx ?>][sdt]" class="form-control form-control-sm" value="<?= htmlspecialchars($con['so_dien_thoai'] ?? '') ?>" required>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <button type="button" class="btn btn-outline-info btn-sm rounded-pill" onclick="addContact()">
                            <i class="bi bi-person-plus me-1"></i> Thêm người liên hệ
                        </button>
                    </div>
                </div>

                <!-- BLOCK 5: ĐIỀU PHỐI & LƯU -->
                <div class="col-lg-4">
                    <div class="edit-card p-4 sticky-top" style="top: 20px;">
                        <div class="section-title" id="sec_title_5">5. Điều phối & Trạng thái hoạt động</div>
                        
                        <div class="mb-3" id="group_select_box">
                            <label class="form-label fw-bold small">Nhóm đối tác (Áp chính sách giá)</label>
                            <select name="id_nhom_kh" id="id_nhom_kh" class="form-select" onchange="updateMarginPreview()">
                                <?php foreach($groups as$g): ?>
                                    <option value="<?= $g['id'] ?>" 
                                            data-margin="<?= $g['he_so_loi_nhuan'] ?>"
                                            <?= ($customer['id_nhom_kh'] ==$g['id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($g['ten_nhom']) ?> (x<?=$g['he_so_loi_nhuan'] ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="profit-preview mb-3" id="margin_preview_box">
                            <h6 class="fw-bold text-primary small mb-2">DỰ KIẾN LỢI NHUẬN:</h6>
                            <div id="marginText" class="small text-dark">
                                Hệ số <b>x<span id="currentMargin">0.00</span></b> tương ứng mức lãi <b><span id="percentMargin">0</span>%</b> trên giá sản xuất.
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold small">Nhân viên AMIBOND phụ trách chính</label>
                            <input type="text" name="nvbh" class="form-control" value="<?= htmlspecialchars($customer['nvbh'] ?? '') ?>">
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold small">Phân loại tiến độ hồ sơ</label>
                            <div class="p-3 border rounded-4 bg-light">
                                <div class="form-check mb-2">
                                    <input class="form-check-input" type="radio" name="radio_loai" id="type_tn" value="TIEM_NANG" <?= ($customer['loai_kh'] ?? '') == 'TIEM_NANG' ? 'checked' : '' ?>>
                                    <label class="form-check-label fw-bold text-warning" for="type_tn">Đối Tác Tiềm Năng (Đang đàm phán)</label>
                                </div>
                                <div class="form-check mb-0">
                                    <input class="form-check-input" type="radio" name="radio_loai" id="type_ct" value="CHINH_THUC" <?= ($customer['loai_kh'] ?? '') == 'CHINH_THUC' ? 'checked' : '' ?>>
                                    <label class="form-check-label fw-bold text-success" for="type_ct">Đối Tác Chính Thức (Đang giao dịch)</label>
                                </div>
                            </div>
                        </div>

                        <div class="mb-4">
                            <label class="form-label fw-bold small">Ghi chú chiến lược nội bộ</label>
                            <textarea name="ghi_chu" class="form-control" rows="4" placeholder="Ghi nhận thói quen thanh toán, yêu cầu kỹ thuật đặc biệt..."><?= htmlspecialchars($customer['ghi_chu'] ?? '') ?></textarea>
                        </div>

                        <button type="submit" id="btnSubmitForm" class="btn btn-primary w-100 py-3 rounded-pill fw-bold shadow">
                            <i class="bi bi-cloud-check-fill me-2"></i> LƯU TẤT CẢ THAY ĐỔI
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
// HÀM UNDO THÔNG MINH CÓ ĐƯỜNG LÙI FALLBACK
function smartUndo(defaultUrl) {
    if (window.history.length > 1 && document.referrer !== "") {
        window.history.back();
    } else {
        window.location.href = defaultUrl;
    }
}

function generateUniqueIndex() {
    return 'new_' + Date.now() + Math.floor(Math.random() * 1000);
}

// XỬ LÝ SỰ KIỆN THAY ĐỔI CHECKBOX VAI TRÒ ĐỘNG HAI CHIỀU
function handleRoleChange() {
    const isNCC = document.getElementById('is_nha_cung_cap').checked;
    const isKH = document.getElementById('is_khach_hang').checked;
    const groupSelectBox = document.getElementById('group_select_box');
    const marginPreviewBox = document.getElementById('margin_preview_box');
    const container = document.getElementById('role_box_container');

    const sectionTitles = document.querySelectorAll('.section-title');
    const mainHeading = document.getElementById('main_heading');
    const mainIcon = document.getElementById('main_icon');
    const mainTitleText = document.getElementById('main_title_text');
    const btnSubmit = document.getElementById('btnSubmitForm');

    if (isNCC && !isKH) {
        // Chỉ là Nhà Cung Cấp
        container.classList.add('bg-dual-highlight');
        mainHeading.className = "fw-bold text-warning mb-1";
        mainIcon.className = "bi bi-truck text-warning me-2";
        mainTitleText.innerText = "CẬP NHẬT HỒ SƠ NHÀ CUNG CẤP";
        btnSubmit.className = "btn btn-warning text-dark w-100 py-3 rounded-pill fw-bold shadow";
        sectionTitles.forEach(el => el.classList.add('section-title-ncc'));
        groupSelectBox.style.display = 'none';
        marginPreviewBox.style.display = 'none';
    } else if (isKH && isNCC) {
        // Vừa là Khách Hàng vừa là Nhà Cung Cấp (Đối tác song hành)
        container.classList.add('bg-dual-highlight');
        mainHeading.className = "fw-bold text-success mb-1";
        mainIcon.className = "bi bi-shuffle text-success me-2";
        mainTitleText.innerText = "CẬP NHẬT ĐỐI TÁC SONG HÀNH (KH & NCC)";
        btnSubmit.className = "btn btn-success text-white w-100 py-3 rounded-pill fw-bold shadow";
        sectionTitles.forEach(el => el.classList.remove('section-title-ncc'));
        groupSelectBox.style.display = 'block';
        marginPreviewBox.style.display = 'block';
    } else {
        // Mặc định thuần Khách Hàng
        container.classList.remove('bg-dual-highlight');
        mainHeading.className = "fw-bold text-dark mt-3 mb-0";
        mainIcon.className = "bi bi-person-gear text-primary me-2";
        mainTitleText.innerText = "CẬP NHẬT HỒ SƠ ĐỐI TÁC HỢP NHẤT";
        btnSubmit.className = "btn btn-primary w-100 py-3 rounded-pill fw-bold shadow";
        sectionTitles.forEach(el => el.classList.remove('section-title-ncc'));
        groupSelectBox.style.display = 'block';
        marginPreviewBox.style.display = 'block';
    }
}

// HÀM TỰ ĐỘNG ĐÓNG/MỞ CÁC Ô NHẬP LIỆU CÔNG NỢ THEO LOẠI ĐIỀU KHOẢN
function toggleCreditFields() {
    const val = document.getElementById('loai_dieu_khoan').value;
    const boxSoNgay = document.getElementById('box_so_ngay_no');
    const boxNgayChot = document.getElementById('box_ngay_chot');
    const boxGiaHan = document.getElementById('box_gia_han');

    boxSoNgay.classList.add('d-none');
    boxNgayChot.classList.add('d-none');
    boxGiaHan.classList.add('d-none');

    if (val === 'THEO_NGAY') {
        boxSoNgay.classList.remove('d-none');
    } else if (val === 'CHOT_CUOI_THANG') {
        boxGiaHan.classList.remove('d-none');
    } else if (val === 'CHOT_NGAY_CO_DINH') {
        boxNgayChot.classList.remove('d-none');
        boxGiaHan.classList.remove('d-none');
    }
}

function addBank() {
    const idx = generateUniqueIndex();
    const html = `
    <div class="repeater-item">
        <button type="button" class="btn-remove" onclick="this.parentElement.remove()">&times;</button>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="small fw-bold">Số tài khoản ngân hàng <span class="text-danger">*</span></label>
                <input type="text" name="ngan_hang[${idx}][so_tai_khoan]" class="form-control form-control-sm fw-bold font-monospace" placeholder="Nhập số tài khoản" required>
            </div>
            <div class="col-md-6">
                <label class="small fw-bold">Tên ngân hàng (Thương hiệu/Viết tắt) <span class="text-danger">*</span></label>
                <input type="text" name="ngan_hang[${idx}][ten_ngan_hang]" class="form-control form-control-sm" placeholder="Ví dụ: Vietcombank, MB..." required>
            </div>
            <div class="col-md-6">
                <label class="small fw-bold">Chi nhánh phòng giao dịch</label>
                <input type="text" name="ngan_hang[${idx}][chi_nhanh_nh]" class="form-control form-control-sm" placeholder="Nhập chi nhánh">
            </div>
            <div class="col-md-6">
                <label class="small fw-bold">Tỉnh / Thành phố nơi mở TK</label>
                <input type="text" name="ngan_hang[${idx}][tinh_thanh_nh]" class="form-control form-control-sm" placeholder="Nhập tỉnh thành">
            </div>
        </div>
    </div>`;
    document.getElementById('bank-container').insertAdjacentHTML('beforeend', html);
}

function addEmail() {
    const html = `
    <div class="input-group mb-2">
        <input type="email" name="email_KH[]" class="form-control" placeholder="vi_du@congty.com">
        <button type="button" class="btn btn-outline-danger" onclick="this.parentElement.remove()">×</button>
    </div>`;
    document.getElementById('email-container').insertAdjacentHTML('beforeend', html);
}

function addAddress() {
    const idx = generateUniqueIndex();
    const html = `
    <div class="repeater-item">
        <button type="button" class="btn-remove" onclick="this.parentElement.remove()">&times;</button>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="small fw-bold">Tên gợi nhớ</label>
                <input type="text" name="dia_chi[${idx}][ten_kho]" class="form-control form-control-sm" placeholder="Tên chi nhánh/kho" required>
            </div>
            <div class="col-md-8">
                <label class="small fw-bold">Địa chỉ giao nhận chi tiết <span class="text-danger">*</span></label>
                <input type="text" name="dia_chi[${idx}][chi_tiet]" class="form-control form-control-sm" placeholder="Địa chỉ chi tiết" required>
            </div>
            <div class="col-12">
                <label class="small fw-bold text-primary"><i class="bi bi-geo-alt-fill me-1"></i>Tọa độ GPS / Định vị chi tiết</label>
                <input type="text" name="dia_chi[${idx}][dinh_vi_chi_tiet]" class="form-control form-control-sm" placeholder="Tọa độ hoặc link chia sẻ vị trí Maps">
            </div>
            <div class="col-md-6">
                <label class="small fw-bold">Người nhận</label>
                <input type="text" name="dia_chi[${idx}][nguoi_nhan]" class="form-control form-control-sm" placeholder="Họ tên">
            </div>
            <div class="col-md-6">
                <label class="small fw-bold">SĐT nhận hàng</label>
                <input type="text" name="dia_chi[${idx}][sdt]" class="form-control form-control-sm" placeholder="Số điện thoại">
            </div>
        </div>
    </div>`;
    document.getElementById('address-container').insertAdjacentHTML('beforeend', html);
}

function addContact() {
    const idx = generateUniqueIndex();
    const html = `
    <div class="repeater-item">
        <button type="button" class="btn-remove" onclick="this.parentElement.remove()">&times;</button>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="small fw-bold">Họ và tên</label>
                <input type="text" name="lien_he[${idx}][ho_ten]" class="form-control form-control-sm" required>
            </div>
            <div class="col-md-4">
                <label class="small fw-bold">Chức vụ</label>
                <select name="lien_he[${idx}][chuc_vu]" class="form-select form-select-sm">
                    <option value="MUA_HANG">Kinh doanh / Mua hàng</option>
                    <option value="KE_TOAN">Kế toán công nợ</option>
                    <option value="THU_KHO">Quản lý kho xưởng</option>
                    <option value="GIA_DOC">Ban giám đốc</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="small fw-bold">Số điện thoại</label>
                <input type="text" name="lien_he[${idx}][sdt]" class="form-control form-control-sm" required>
            </div>
        </div>
    </div>`;
    document.getElementById('contact-container').insertAdjacentHTML('beforeend', html);
}

function updateMarginPreview() {
    const select = document.getElementById('id_nhom_kh');
    if(!select) return;
    const selectedOption = select.options[select.selectedIndex];
    const margin = parseFloat(selectedOption.getAttribute('data-margin')) || 1.0;
    document.getElementById('currentMargin').innerText = margin.toFixed(2);
    document.getElementById('percentMargin').innerText = ((margin - 1) * 100).toFixed(0);
}

// HÀM HIỂN THỊ THÔNG BÁO TẠI TRANG
function showToastMessage(type, message) {
    if (typeof Swal !== 'undefined') {
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: type,
            title: message,
            showConfirmButton: false,
            timer: 3000,
            timerProgressBar: true
        });
    } else {
        const alertBox = `
        <div class="alert alert-${type === 'success' ? 'success' : 'danger'} alert-dismissible fade show shadow-lg rounded-4" role="alert">
            <i class="bi bi-${type === 'success' ? 'check-circle-fill' : 'exclamation-triangle-fill'} me-2"></i> ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>`;
        document.getElementById('alert-toast-container').innerHTML = alertBox;
        setTimeout(() => {
            document.getElementById('alert-toast-container').innerHTML = '';
        }, 3000);
    }
}

// XỬ LÝ NỘP FORM CẬP NHẬT QUA AJAX (GIỮ NGUYÊN TRANG)
document.getElementById('editForm').addEventListener('submit', function(e) {
    e.preventDefault();

    const formData = new FormData(this);
    const btnSubmit = document.getElementById('btnSubmitForm');
    const originalText = btnSubmit.innerHTML;

    btnSubmit.disabled = true;
    btnSubmit.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> ĐANG LƯU DỮ LIỆU...';

    fetch('process_edit_customer.php', {
        method: 'POST',
        body: formData,
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(response => {
        const contentType = response.headers.get("content-type");
        if (contentType && contentType.indexOf("application/json") !== -1) {
            return response.json();
        } else {
            return response.text().then(text => {
                if (text.toLowerCase().includes('thành công') || text.toLowerCase().includes('success')) {
                    return { success: true, message: 'Đã cập nhật hồ sơ đối tác thành công!' };
                } else {
                    return { success: false, message: 'Lưu thất bại hoặc có lỗi xử lý trên server!' };
                }
            });
        }
    })
    .then(data => {
        if (data.success) {
            showToastMessage('success', data.message || 'Cập nhật thành công!');
        } else {
            showToastMessage('error', data.message || 'Có lỗi xảy ra khi cập nhật!');
        }
    })
    .catch(error => {
        showToastMessage('error', 'Lỗi kết nối máy chủ: ' + error.message);
    })
    .finally(() => {
        btnSubmit.disabled = false;
        btnSubmit.innerHTML = originalText;
    });
});

document.getElementById('ten_kh').addEventListener('input', function() {
    this.value = this.value.toUpperCase();
});

document.addEventListener('DOMContentLoaded', function() {
    updateMarginPreview();
    toggleCreditFields();
    handleRoleChange();
});
</script>
</body>
</html>