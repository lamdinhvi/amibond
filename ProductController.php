<?php
require 'config.php';

class ProductController {
    private $pdo;

    public function __construct($pdo) {
        $this->pdo = $pdo;
    }

    public function getProductRecipe($ma_sp) {
    // Thêm điều kiện: ngay_ap_dung <= CURDATE()
    $sql = "SELECT ct.*, nl.ten_nl, nl.gia_nl, nl.don_vi_tinh, 
            (nl.gia_nl * ct.ti_le_phan_tram / 100) as thanh_tien
            FROM cong_thuc_san_pham ct
            JOIN nguyen_lieu nl ON ct.ma_nl = nl.ma_nl
            WHERE ct.ma_sp = ? 
            AND nl.ngay_ap_dung = (
                SELECT MAX(ngay_ap_dung) 
                FROM nguyen_lieu 
                WHERE ma_nl = ct.ma_nl AND ngay_ap_dung <= CURDATE()
            )"; // Lọc chỉ lấy giá đã đến ngày áp dụng
    
    $stmt = $this->pdo->prepare($sql);
    $stmt->execute([$ma_sp]);
    return $stmt->fetchAll();
}

    // Tính tổng giá vốn cuối cùng
    public function getTotalCost($recipe) {
        return array_sum(array_column($recipe, 'thanh_tien'));
    }
}
?>