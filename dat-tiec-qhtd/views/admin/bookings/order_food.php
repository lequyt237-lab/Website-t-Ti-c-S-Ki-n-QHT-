<?php
$bookingCode = '#DB' . str_pad($booking['id'], 4, '0', STR_PAD_LEFT);
$daTra       = (float)($booking['so_tien_da_tra'] ?? 0);
$phuPhi      = (!empty($booking['loai_ban']) && $booking['loai_ban'] === 'phong_rieng')
    ? (float)($booking['phu_phi'] ?? 0)
    : 0;
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <div class="d-flex align-items-center gap-2 mb-1">
            <a href="<?= BASE_URL ?>?action=admin-dat-ban-chi-tiet&id=<?= $booking['id'] ?>" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i>Quay lại chi tiết đơn
            </a>
            <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1 fw-bold">
                <?= $bookingCode ?>
            </span>
        </div>
        <h4 class="fw-bold text-dark mb-0">Thêm / Cập Nhật Món Cho Bàn Khách (Admin)</h4>
        <div class="small text-muted mt-1">
            Khách hàng: <strong><?= htmlspecialchars($booking['ten_khach'] ?? 'Khách đặt bàn') ?></strong>
            • Bàn/Phòng: <strong><?= !empty($booking['ten_ban']) ? htmlspecialchars($booking['ten_ban']) : 'Chưa xếp bàn' ?></strong>
            • Ngày: <strong><?= date('d/m/Y', strtotime($booking['ngay_dat'])) ?></strong> (Ca <?= $booking['ca'] === 'trua' ? 'Trưa' : 'Tối' ?>)
        </div>
    </div>
</div>

<form action="<?= BASE_URL ?>?action=admin-dat-ban-luu-mon" method="POST" id="adminOrderFoodForm">
    <input type="hidden" name="booking_id" value="<?= $booking['id'] ?>">

    <div class="row g-4">
        <!-- CỘT TRÁI: CHỌN SET & DANH SÁCH MÓN -->
        <div class="col-lg-8">

            <!-- CHỌN SET TIỆC (NẾU CÓ) -->
            <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px;">
                <div class="card-header bg-white py-3 border-bottom">
                    <h6 class="fw-bold mb-0 text-dark">
                        <i class="bi bi-box2-heart-fill text-primary me-2"></i>Set Thực Đơn Tiệc
                    </h6>
                </div>
                <div class="card-body">
                    <select name="set_id" id="adminSetSelect" class="form-select" onchange="recalcAdminOrderTotal()">
                        <option value="" data-price="0">-- Không chọn Set (Chỉ gọi món lẻ) --</option>
                        <?php foreach ($sets as $st): ?>
                            <option value="<?= $st['id'] ?>"
                                    data-price="<?= (float)$st['gia'] ?>"
                                    <?= ((int)($booking['set_id'] ?? 0) === (int)$st['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($st['ten']) ?> — <?= number_format($st['gia'], 0, ',', '.') ?> đ
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <!-- BỘ LỌC & DANH SÁCH MÓN LẺ -->
            <div class="card border-0 shadow-sm" style="border-radius: 12px;">
                <div class="card-header bg-white py-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h6 class="fw-bold mb-0 text-dark">
                        <i class="bi bi-basket2-fill text-warning me-2"></i>Danh Sách Món Ăn Gọi Thêm / Món Lẻ
                    </h6>
                    <div class="d-flex gap-2 flex-wrap">
                        <input type="text" id="adminDishSearch" class="form-control form-control-sm" style="width: 200px;" placeholder="Tìm tên món...">
                        <select id="adminDishCategory" class="form-select form-select-sm" style="width: 170px;">
                            <option value="">Tất cả nhóm món</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= htmlspecialchars($cat) ?>"><?= htmlspecialchars($cat) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive" style="max-height: 540px; overflow-y: auto;">
                        <table class="table table-hover align-middle mb-0 small" id="adminDishesTable">
                            <thead class="table-light sticky-top">
                                <tr>
                                    <th class="ps-3">Tên món</th>
                                    <th>Nhóm</th>
                                    <th class="text-end">Đơn giá</th>
                                    <th class="text-center" style="width: 150px;">Số lượng</th>
                                    <th class="text-end pe-3" style="width: 130px;">Thành tiền</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($dishes as $dish): ?>
                                    <?php
                                    $monId = (int)$dish['id'];
                                    $qty   = $currentDishesMap[$monId]['so_luong'] ?? 0;
                                    $price = (float)$dish['gia'];
                                    ?>
                                    <tr class="admin-dish-row <?= $qty > 0 ? 'table-warning' : '' ?>"
                                        data-name="<?= strtolower(htmlspecialchars($dish['ten'])) ?>"
                                        data-category="<?= htmlspecialchars($dish['nhom_mon'] ?? '') ?>"
                                        data-price="<?= $price ?>">
                                        <td class="ps-3">
                                            <div class="fw-bold text-dark"><?= htmlspecialchars($dish['ten']) ?></div>
                                            <?php if (!empty($dish['mo_ta'])): ?>
                                                <div class="text-muted" style="font-size: 0.72rem;">
                                                    <?= htmlspecialchars(mb_strimwidth($dish['mo_ta'], 0, 55, '...')) ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-light text-secondary border"><?= htmlspecialchars($dish['nhom_mon'] ?? 'Món lẻ') ?></span>
                                        </td>
                                        <td class="text-end fw-semibold"><?= number_format($price, 0, ',', '.') ?> đ</td>
                                        <td class="text-center">
                                            <div class="input-group input-group-sm justify-content-center" style="width: 120px; margin: 0 auto;">
                                                <button type="button" class="btn btn-outline-secondary" onclick="stepDishQty(<?= $monId ?>, -1)">-</button>
                                                <input type="number"
                                                       name="dishes[<?= $monId ?>]"
                                                       id="dish_qty_<?= $monId ?>"
                                                       class="form-control text-center fw-bold admin-dish-qty"
                                                       value="<?= $qty ?>"
                                                       min="0"
                                                       max="999"
                                                       onchange="onDishQtyChange(this)">
                                                <button type="button" class="btn btn-outline-secondary" onclick="stepDishQty(<?= $monId ?>, 1)">+</button>
                                            </div>
                                        </td>
                                        <td class="text-end pe-3 fw-bold text-danger dish-subtotal">
                                            <?= $qty > 0 ? number_format($price * $qty, 0, ',', '.') . ' đ' : '0 đ' ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </div>

        <!-- CỘT PHẢI: TÓM TẮT CHI PHÍ & LƯU -->
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm sticky-top" style="top: 85px; border-radius: 12px;">
                <div class="card-header bg-white py-3 border-bottom">
                    <h6 class="fw-bold mb-0 text-dark">
                        <i class="bi bi-calculator text-success me-2"></i>Tổng Kết Hóa Đơn Sau Cập Nhật
                    </h6>
                </div>
                <div class="card-body">
                    <div class="d-flex justify-content-between small mb-2">
                        <span class="text-muted">Tiền Set tiệc:</span>
                        <span class="fw-bold text-dark" id="summarySetPrice">0 đ</span>
                    </div>
                    <div class="d-flex justify-content-between small mb-2">
                        <span class="text-muted">Món gọi thêm (<span id="summaryDishCount">0</span> món):</span>
                        <span class="fw-bold text-dark" id="summaryDishesPrice">0 đ</span>
                    </div>
                    <?php if ($phuPhi > 0): ?>
                        <div class="d-flex justify-content-between small mb-2">
                            <span class="text-muted">Phụ phí phòng VIP:</span>
                            <span class="fw-bold text-dark"><?= number_format($phuPhi, 0, ',', '.') ?> đ</span>
                        </div>
                    <?php endif; ?>

                    <hr>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="fw-bold text-dark">Tổng chi phí mới:</span>
                        <span class="fw-bold text-danger fs-5" id="summaryNewTotal">0 đ</span>
                    </div>
                    <div class="d-flex justify-content-between small mb-2">
                        <span class="text-muted">Khách đã thanh toán:</span>
                        <span class="fw-bold text-success">- <?= number_format($daTra, 0, ',', '.') ?> đ</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center p-2 rounded bg-light border mb-3">
                        <span class="fw-bold small text-dark">Còn lại phải thu:</span>
                        <span class="fw-bold text-danger fs-6" id="summaryRemaining">0 đ</span>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-muted">Ghi chú đơn hàng</label>
                        <textarea name="ghi_chu" class="form-control form-control-sm" rows="2" placeholder="Ghi chú thêm món tại bàn..."><?= htmlspecialchars($booking['ghi_chu'] ?? '') ?></textarea>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 py-2 fw-bold shadow-sm">
                        <i class="bi bi-save2 me-1"></i>Lưu Thực Đơn &amp; Cập Nhật Hóa Đơn
                    </button>
                </div>
            </div>
        </div>
    </div>
</form>

<script>
const vipFee = <?= $phuPhi ?>;
const paidAmount = <?= $daTra ?>;

function formatVnd(num) {
    return new Intl.NumberFormat('vi-VN').format(Math.round(num)) + ' đ';
}

function stepDishQty(monId, delta) {
    const input = document.getElementById('dish_qty_' + monId);
    if (!input) return;
    let val = parseInt(input.value || '0', 10) + delta;
    if (val < 0) val = 0;
    input.value = val;
    onDishQtyChange(input);
}

function onDishQtyChange(input) {
    let val = parseInt(input.value || '0', 10);
    if (isNaN(val) || val < 0) {
        val = 0;
        input.value = 0;
    }
    const row = input.closest('.admin-dish-row');
    if (row) {
        row.classList.toggle('table-warning', val > 0);
        const price = parseFloat(row.dataset.price || '0');
        const subEl = row.querySelector('.dish-subtotal');
        if (subEl) subEl.innerText = formatVnd(price * val);
    }
    recalcAdminOrderTotal();
}

function recalcAdminOrderTotal() {
    const setSelect = document.getElementById('adminSetSelect');
    const setPrice = setSelect && setSelect.selectedOptions[0]
        ? parseFloat(setSelect.selectedOptions[0].dataset.price || '0')
        : 0;

    let dishesPrice = 0;
    let dishCount = 0;
    document.querySelectorAll('.admin-dish-row').forEach(row => {
        const qtyInput = row.querySelector('.admin-dish-qty');
        const qty = parseInt(qtyInput?.value || '0', 10) || 0;
        if (qty > 0) {
            dishCount++;
            dishesPrice += parseFloat(row.dataset.price || '0') * qty;
        }
    });

    const newTotal = setPrice + dishesPrice + vipFee;
    const remaining = Math.max(0, newTotal - paidAmount);

    document.getElementById('summarySetPrice').innerText = formatVnd(setPrice);
    document.getElementById('summaryDishCount').innerText = dishCount;
    document.getElementById('summaryDishesPrice').innerText = formatVnd(dishesPrice);
    document.getElementById('summaryNewTotal').innerText = formatVnd(newTotal);
    document.getElementById('summaryRemaining').innerText = formatVnd(remaining);
}

function filterAdminDishes() {
    const kw = (document.getElementById('adminDishSearch')?.value || '').trim().toLowerCase();
    const cat = document.getElementById('adminDishCategory')?.value || '';
    document.querySelectorAll('.admin-dish-row').forEach(row => {
        const name = row.dataset.name || '';
        const rowCat = row.dataset.category || '';
        const matchKw = !kw || name.includes(kw);
        const matchCat = !cat || rowCat === cat;
        row.style.display = (matchKw && matchCat) ? '' : 'none';
    });
}

document.getElementById('adminDishSearch')?.addEventListener('input', filterAdminDishes);
document.getElementById('adminDishCategory')?.addEventListener('change', filterAdminDishes);
recalcAdminOrderTotal();
</script>
