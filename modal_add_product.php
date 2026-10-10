<!-- MODAL THÊM SẢN PHẨM MỚI -->
<div class="modal fade" id="modalAddProduct" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header bg-dark text-white border-0 py-3">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-plus-circle me-2"></i>Thêm Sản Phẩm Mới
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            
            <form id="formAddProduct" onsubmit="submitAddProduct(event)">
                <input type="hidden" name="add_new_product_ajax" value="1">
                
                <div class="modal-body p-4">

                    <!-- KHU VỰC HIỂN THỊ THÔNG BÁO LỖI (TRÙNG MÃ) NGAY TRÊN MODAL -->
                    <div id="modal_alert_msg"></div>

                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted text-uppercase">Mã Sản Phẩm (Nội bộ)</label>
                        <input type="text" name="ma_sp" id="input_ma_sp" class="form-control border-2 py-2 fw-bold" 
                               placeholder="VD: 3026A" required style="text-transform: uppercase;" oninput="suggestTradeCode(this.value)">
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold small text-primary text-uppercase">Mã Thương Mại (Kinh doanh)</label>
                        <input type="text" name="ma_thuong_mai" id="input_ma_tm" class="form-control border-primary border-2 py-2 fw-bold" 
                               placeholder="VD: AMIPOL 3026A">
                        <div class="form-text" style="font-size: 10px;">Mã này sẽ hiển thị trên bảng giá gửi khách hàng.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted text-uppercase">Tên Sản Phẩm / Phân Loại</label>
                        <input type="text" name="ten_sp" class="form-control border-2 py-2" 
                               placeholder="VD: Keo PÚ" required>
                    </div>

                    <!-- BỔ SUNG Ô NHẬP ỨNG DỤNG -->
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted text-uppercase">Ứng dụng sản phẩm</label>
                        <textarea name="ung_dung" class="form-control border-2 py-2" rows="2" 
                                  placeholder="VD: Chạy ống giấy, dán thùng carton..."></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted text-uppercase">Thông số / Ghi chú</label>
                        <textarea name="ghi_chu" class="form-control border-2 py-2" rows="2" 
                                  placeholder="Đặc tính riêng, S, V, pH..."></textarea>
                    </div>

                    <div class="alert alert-info border-0 small mb-0">
                        <i class="bi bi-info-circle me-2"></i> Sau khi tạo, hãy vào <b>Quản lý công thức</b> để thiết lập thành phần.
                    </div>
                </div>
                
                <div class="modal-footer border-0 p-4 pt-0">
                    <button type="submit" id="btnSubmitForm" class="btn btn-primary btn-lg w-100 fw-bold rounded-pill shadow">
                        KHỞI TẠO SẢN PHẨM
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    // XỬ LÝ GỬI FORM BẰNG AJAX (Không reload trang để giữ Modal khi trùng mã)
    function submitAddProduct(event) {
        event.preventDefault(); // Ngăn submit form truyền thống
        
        const form = document.getElementById('formAddProduct');
        const alertDiv = document.getElementById('modal_alert_msg');
        const btnSubmit = document.getElementById('btnSubmitForm');
        const formData = new FormData(form);

        // Hiển thị trạng thái đang xử lý
        btnSubmit.disabled = true;
        btnSubmit.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> ĐANG KIỂM TRA & TẠO...';
        alertDiv.innerHTML = '';

        fetch('process.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            btnSubmit.disabled = false;
            btnSubmit.innerHTML = 'KHỞI TẠO SẢN PHẨM';

            if (data.status === 'error') {
                // NẾU BỊ TRÙNG MÃ HẶC CÓ LỖI: Giữ nguyên Modal và hiện thông báo đỏ ngay trên Modal
                alertDiv.innerHTML = `
                    <div class="alert alert-danger alert-dismissible fade show fw-bold mb-3 small" role="alert">
                        <i class="bi bi-exclamation-triangle-fill me-2"></i> ${data.message}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>`;
                document.getElementById('input_ma_sp').focus();
            } else if (data.status === 'success') {
                // NẾU THÀNH CÔNG: Tự động đóng Modal và chuyển sang trang Quản lý công thức
                var myModalEl = document.getElementById('modalAddProduct');
                var modal = bootstrap.Modal.getInstance(myModalEl);
                if (modal) modal.hide();

                window.location.href = data.redirect;
            }
        })
        .catch(error => {
            btnSubmit.disabled = false;
            btnSubmit.innerHTML = 'KHỞI TẠO SẢN PHẨM';
            alertDiv.innerHTML = `
                <div class="alert alert-danger alert-dismissible fade show fw-bold mb-3 small" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i> Lỗi kết nối hệ thống! Vui lòng thử lại.
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>`;
        });
    }

    // Reset thông báo lỗi khi đóng/mở lại Modal
    document.getElementById('modalAddProduct').addEventListener('hidden.bs.modal', function () {
        document.getElementById('formAddProduct').reset();
        document.getElementById('modal_alert_msg').innerHTML = '';
    });
</script>