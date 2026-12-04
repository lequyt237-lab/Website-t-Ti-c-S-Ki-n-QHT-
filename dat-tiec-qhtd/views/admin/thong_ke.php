<?php
$startLabel = date('d/m/Y', strtotime($startDate));
$endLabel   = date('d/m/Y', strtotime($endDate));

$statusMeta = [
    'cho_duyet'   => ['label' => 'Chờ duyệt',    'color' => 'warning',   'hex' => '#f59e0b'],
    'da_duyet'    => ['label' => 'Đã duyệt',     'color' => 'success',   'hex' => '#16a34a'],
    'hoan_thanh'  => ['label' => 'Hoàn thành',   'color' => 'primary',   'hex' => '#2563eb'],
    'yeu_cau_huy' => ['label' => 'Yêu cầu hủy',  'color' => 'danger',    'hex' => '#ea580c'],
    'tu_choi'     => ['label' => 'Từ chối',      'color' => 'danger',    'hex' => '#dc2626'],
    'da_huy'      => ['label' => 'Đã hủy',       'color' => 'secondary', 'hex' => '#64748b'],
    'huy'         => ['label' => 'Đã hủy',       'color' => 'secondary', 'hex' => '#64748b'],
    'khac'        => ['label' => 'Chưa xác định','color' => 'secondary', 'hex' => '#94a3b8'],
];

$chartStatusLabels = [];
$chartStatusData   = [];
$chartStatusColors = [];
foreach ($statusCounts as $stKey => $stVal) {
    $meta = $statusMeta[$stKey] ?? ['label' => $stKey, 'hex' => '#94a3b8'];
    $chartStatusLabels[] = $meta['label'];
    $chartStatusData[]   = (int)$stVal;
    $chartStatusColors[] = $meta['hex'];
}
?>

<style>
    .tk-card {
        border: 0;
        border-radius: 12px;
        box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
        background: #fff;
    }
    .tk-kpi-icon {
        width: 44px;
        height: 44px;
        border-radius: 10px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1.25rem;
    }
    .tk-table thead th {
        background: #f8fafc;
        font-size: 0.74rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        color: #64748b;
        font-weight: 700;
        border-bottom: 1px solid #e2e8f0;
        white-space: nowrap;
    }
    .tk-period-badge {
        background: rgba(44, 74, 53, 0.08);
        color: #2C4A35;
        border: 1px solid rgba(44, 74, 53, 0.2);
        font-weight: 600;
        border-radius: 8px;
        padding: 6px 12px;
        font-size: 0.82rem;
    }
</style>

<!-- ═══ TIÊU ĐỀ TRANG ═══ -->
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
    <div>
        <h3 class="fw-bold mb-1" style="color: var(--admin-text, #0F172A);">
            <i class="bi bi-bar-chart-line-fill text-success me-2"></i>Thống Kê &amp; Báo Cáo Hoạt Động
        </h3>
        <p class="text-muted mb-0 small">
            Phân tích doanh thu, đơn đặt bàn và hiệu suất món ăn / set tiệc theo khoảng thời gian lọc.
        </p>
    </div>
    <div class="tk-period-badge d-inline-flex align-items-center gap-2">
        <i class="bi bi-calendar-range"></i>
        <span>Kỳ thống kê: <strong><?= $startLabel ?></strong> &rarr; <strong><?= $endLabel ?></strong> (<?= $totalDays ?> ngày)</span>
    </div>
</div>

<?php if (!empty($dateSwapped)): ?>
    <div class="alert alert-info alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
        <i class="bi bi-info-circle-fill me-2"></i>
        Ngày bắt đầu lớn hơn ngày kết thúc nên hệ thống đã tự động sắp xếp lại thành <strong><?= $startLabel ?> &rarr; <?= $endLabel ?></strong>.
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- ═══ BỘ LỌC THỜI GIAN ═══ -->
<div class="card tk-card mb-4">
    <div class="card-body p-3 p-md-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <h6 class="fw-bold mb-0 text-dark">
                <i class="bi bi-funnel-fill text-primary me-2"></i>Bộ Lọc Thời Gian
            </h6>
            <div class="d-flex flex-wrap gap-2">
                <a href="<?= BASE_URL ?>?action=admin-thong-ke&start_date=2026-11-01&end_date=2026-12-17"
                   class="btn btn-sm <?= ($startDate === '2026-11-01' && $endDate === '2026-12-17') ? 'btn-success' : 'btn-outline-secondary' ?>">
                    Mặc định (01/11 - 17/12)
                </a>
                <a href="<?= BASE_URL ?>?action=admin-thong-ke&start_date=<?= date('Y-m-01') ?>&end_date=<?= date('Y-m-t') ?>"
                   class="btn btn-sm btn-outline-secondary">
                    Tháng này
                </a>
                <a href="<?= BASE_URL ?>?action=admin-thong-ke&start_date=<?= date('Y-01-01') ?>&end_date=<?= date('Y-12-31') ?>"
                   class="btn btn-sm btn-outline-secondary">
                    Năm <?= date('Y') ?>
                </a>
            </div>
        </div>

        <form method="GET" action="<?= BASE_URL ?>" class="row g-3 align-items-end">
            <input type="hidden" name="action" value="admin-thong-ke">

            <div class="col-md-4 col-sm-6">
                <label for="startDateInput" class="form-label small fw-semibold text-secondary mb-1">
                    <i class="bi bi-calendar-event me-1"></i>Ngày bắt đầu
                </label>
                <input type="date"
                       id="startDateInput"
                       name="start_date"
                       value="<?= htmlspecialchars($startDate) ?>"
                       class="form-control"
                       required>
            </div>

            <div class="col-md-4 col-sm-6">
                <label for="endDateInput" class="form-label small fw-semibold text-secondary mb-1">
                    <i class="bi bi-calendar-check me-1"></i>Ngày kết thúc
                </label>
                <input type="date"
                       id="endDateInput"
                       name="end_date"
                       value="<?= htmlspecialchars($endDate) ?>"
                       class="form-control"
                       required>
            </div>

            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-success fw-semibold flex-grow-1">
                    <i class="bi bi-search me-1"></i>Lọc Thống Kê
                </button>
                <a href="<?= BASE_URL ?>?action=admin-thong-ke" class="btn btn-light border" title="Khôi phục mặc định 01/11 - 17/12">
                    <i class="bi bi-arrow-counterclockwise"></i>
                </a>
            </div>
        </form>
    </div>
</div>

<!-- ═══ 4 THẺ KPI TRONG KỲ ═══ -->
<div class="row g-3 mb-4">
    <div class="col-xl-3 col-md-6">
        <div class="card tk-card h-100" style="background: linear-gradient(135deg, #f0fdf4, #ffffff); border-left: 4px solid #16a34a;">
            <div class="card-body p-4">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="text-success small fw-bold text-uppercase">Doanh thu thực thu</span>
                    <span class="tk-kpi-icon bg-success-subtle text-success">
                        <i class="bi bi-cash-coin"></i>
                    </span>
                </div>
                <h3 class="fw-bold mb-1 text-success"><?= number_format($paymentStats['actual_revenue'], 0, ',', '.') ?> đ</h3>
                <div class="small text-muted">
                    <?= $paymentStats['success_count'] ?> giao dịch thành công
                    <?php if ($paymentStats['pending_confirm'] > 0): ?>
                        · <span class="text-warning fw-semibold"><?= $paymentStats['pending_confirm'] ?> chờ duyệt</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-md-6">
        <div class="card tk-card h-100">
            <div class="card-body p-4">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="text-muted small fw-bold text-uppercase">Giá trị đơn hợp lệ</span>
                    <span class="tk-kpi-icon bg-primary-subtle text-primary">
                        <i class="bi bi-receipt-cutoff"></i>
                    </span>
                </div>
                <h3 class="fw-bold mb-1 text-dark"><?= number_format($summary['expected_revenue'], 0, ',', '.') ?> đ</h3>
                <div class="small text-muted">
                    Đã thu trên đơn: <strong><?= number_format($summary['booking_paid_total'], 0, ',', '.') ?> đ</strong>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-md-6">
        <div class="card tk-card h-100">
            <div class="card-body p-4">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="text-muted small fw-bold text-uppercase">Đơn đặt bàn trong kỳ</span>
                    <span class="tk-kpi-icon bg-danger-subtle text-danger">
                        <i class="bi bi-calendar2-check"></i>
                    </span>
                </div>
                <h3 class="fw-bold mb-1"><?= $summary['total_bookings'] ?> đơn</h3>
                <div class="small d-flex flex-wrap gap-1">
                    <span class="badge bg-success-subtle text-success"><?= $summary['approved_bookings'] ?> duyệt/xong</span>
                    <span class="badge bg-warning-subtle text-dark"><?= $summary['pending_bookings'] ?> chờ</span>
                    <span class="badge bg-secondary-subtle text-secondary"><?= $summary['cancelled_bookings'] ?> hủy/từ chối</span>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-md-6">
        <div class="card tk-card h-100">
            <div class="card-body p-4">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="text-muted small fw-bold text-uppercase">Tổng lượt khách</span>
                    <span class="tk-kpi-icon bg-warning-subtle text-warning">
                        <i class="bi bi-people-fill"></i>
                    </span>
                </div>
                <h3 class="fw-bold mb-1"><?= number_format($summary['total_guests']) ?> khách</h3>
                <div class="small text-muted">
                    Trung bình: <strong><?= $summary['avg_guests'] ?></strong> khách / đơn hợp lệ
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ═══ BIỂU ĐỒ THEO NGÀY & TRẠNG THÁI ═══ -->
<div class="row g-4 mb-4">
    <div class="col-lg-8">
        <div class="card tk-card h-100">
            <div class="card-header bg-white border-0 py-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold">
                    <i class="bi bi-graph-up-arrow text-success me-2"></i>Biểu Đồ Đơn Đặt Bàn &amp; Giá Trị Đơn Theo Ngày
                </h6>
                <span class="badge bg-light text-secondary border"><?= $startLabel ?> - <?= $endLabel ?></span>
            </div>
            <div class="card-body">
                <div style="height: 290px;">
                    <canvas id="dailyTrendChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card tk-card h-100">
            <div class="card-header bg-white border-0 py-3">
                <h6 class="mb-0 fw-bold">
                    <i class="bi bi-pie-chart-fill text-primary me-2"></i>Tỷ Lệ Trạng Thái Đơn Trong Kỳ
                </h6>
            </div>
            <div class="card-body d-flex flex-column justify-content-center">
                <?php if (empty($statusCounts)): ?>
                    <div class="text-center text-muted py-5">
                        <i class="bi bi-inbox fs-2 d-block mb-2"></i>
                        Không có đơn đặt bàn trong khoảng thời gian này.
                    </div>
                <?php else: ?>
                    <div style="height: 210px;">
                        <canvas id="statusBreakdownChart"></canvas>
                    </div>
                    <div class="mt-3 d-flex flex-wrap gap-2 justify-content-center">
                        <?php foreach ($statusCounts as $stKey => $stVal):
                            $m = $statusMeta[$stKey] ?? ['label' => $stKey, 'color' => 'secondary'];
                        ?>
                            <span class="badge bg-<?= $m['color'] ?>-subtle text-<?= $m['color'] ?> border border-<?= $m['color'] ?>-subtle">
                                <?= htmlspecialchars($m['label']) ?>: <?= (int)$stVal ?>
                            </span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- ═══ THỐNG KÊ MÓN ĂN & SET TIỆC (SO SÁNH TRONG KỲ LỌC VS TOÀN THỜI GIAN) ═══ -->
<div class="row g-4 mb-4">
    <!-- Bảng Món Ăn -->
    <div class="col-lg-7">
        <div class="card tk-card h-100">
            <div class="card-header bg-white border-0 py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h6 class="mb-0 fw-bold">
                        <i class="bi bi-basket2-fill text-warning me-2"></i>Thống Kê Món Ăn Theo Kỳ Lọc
                    </h6>
                    <small class="text-muted">Chỉ tính các đơn hợp lệ (không gồm đơn hủy / từ chối)</small>
                </div>
                <span class="badge bg-success-subtle text-success border border-success-subtle">
                    <?= $startLabel ?> - <?= $endLabel ?>
                </span>
            </div>
            <div class="table-responsive">
                <table class="table tk-table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th class="ps-3">#</th>
                            <th>Món ăn</th>
                            <th class="text-end">Đơn giá</th>
                            <th class="text-center">Tổng đơn (Tất cả)</th>
                            <th class="text-center text-success">Số đơn (Trong kỳ)</th>
                            <th class="text-center text-success">SL bán (Trong kỳ)</th>
                            <th class="text-end pe-3 text-success">Doanh thu (Trong kỳ)</th>
                        </tr>
                    </thead>
                    <tbody class="small">
                        <?php if (empty($dishStats)): ?>
                            <tr>
                                <td colspan="7" class="text-center py-4 text-muted">Chưa có dữ liệu món ăn.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($dishStats as $idx => $dish): ?>
                                <tr>
                                    <td class="ps-3 text-muted fw-semibold"><?= $idx + 1 ?></td>
                                    <td>
                                        <div class="fw-semibold text-dark"><?= htmlspecialchars($dish['ten']) ?></div>
                                        <span class="text-muted" style="font-size: 0.74rem;"><?= htmlspecialchars($dish['nhom_mon']) ?></span>
                                    </td>
                                    <td class="text-end text-muted"><?= number_format((float)$dish['gia'], 0, ',', '.') ?> đ</td>
                                    <td class="text-center">
                                        <span class="badge bg-light text-secondary border"><?= (int)$dish['all_time_orders'] ?> đơn</span>
                                    </td>
                                    <td class="text-center">
                                        <?php $pOrders = (int)$dish['period_orders']; ?>
                                        <span class="badge <?= $pOrders > 0 ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-light text-muted border' ?>">
                                            <?= $pOrders ?> đơn
                                        </span>
                                    </td>
                                    <td class="text-center fw-bold <?= (int)$dish['period_qty'] > 0 ? 'text-dark' : 'text-muted' ?>">
                                        <?= (int)$dish['period_qty'] ?>
                                    </td>
                                    <td class="text-end pe-3 fw-bold <?= (float)$dish['period_revenue'] > 0 ? 'text-success' : 'text-muted' ?>">
                                        <?= number_format((float)$dish['period_revenue'], 0, ',', '.') ?> đ
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Bảng Set Tiệc -->
    <div class="col-lg-5">
        <div class="card tk-card h-100">
            <div class="card-header bg-white border-0 py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h6 class="mb-0 fw-bold">
                        <i class="bi bi-egg-fried text-primary me-2"></i>Thống Kê Set Tiệc Theo Kỳ Lọc
                    </h6>
                    <small class="text-muted">So sánh toàn thời gian và trong khoảng lọc</small>
                </div>
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                    <?= $startLabel ?> - <?= $endLabel ?>
                </span>
            </div>
            <div class="table-responsive">
                <table class="table tk-table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th class="ps-3">#</th>
                            <th>Set tiệc</th>
                            <th class="text-center">Tổng đơn</th>
                            <th class="text-center text-primary">Trong kỳ</th>
                            <th class="text-end pe-3 text-primary">Doanh thu kỳ</th>
                        </tr>
                    </thead>
                    <tbody class="small">
                        <?php if (empty($setStats)): ?>
                            <tr>
                                <td colspan="5" class="text-center py-4 text-muted">Chưa có dữ liệu Set tiệc.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($setStats as $idx => $set): ?>
                                <tr>
                                    <td class="ps-3 text-muted fw-semibold"><?= $idx + 1 ?></td>
                                    <td>
                                        <div class="fw-semibold text-dark"><?= htmlspecialchars($set['ten']) ?></div>
                                        <span class="text-muted" style="font-size: 0.74rem;">
                                            <?= number_format((float)$set['gia'], 0, ',', '.') ?> đ · <?= (int)$set['so_nguoi_phu_hop'] ?> người
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge bg-light text-secondary border"><?= (int)$set['all_time_orders'] ?></span>
                                    </td>
                                    <td class="text-center">
                                        <?php $sOrders = (int)$set['period_orders']; ?>
                                        <span class="badge <?= $sOrders > 0 ? 'bg-primary-subtle text-primary border border-primary-subtle' : 'bg-light text-muted border' ?>">
                                            <?= $sOrders ?> đơn
                                        </span>
                                    </td>
                                    <td class="text-end pe-3 fw-bold <?= (float)$set['period_revenue'] > 0 ? 'text-primary' : 'text-muted' ?>">
                                        <?= number_format((float)$set['period_revenue'], 0, ',', '.') ?> đ
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- ═══ THỐNG KÊ BÀN/PHÒNG & LOẠI DỊP TRONG KỲ ═══ -->
<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card tk-card h-100">
            <div class="card-header bg-white border-0 py-3">
                <h6 class="mb-0 fw-bold">
                    <i class="bi bi-door-open-fill text-success me-2"></i>Tần Suất Đặt Bàn &amp; Phòng Trong Kỳ
                </h6>
            </div>
            <div class="table-responsive">
                <table class="table tk-table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th class="ps-3">Bàn / Phòng</th>
                            <th>Loại</th>
                            <th class="text-center">Tổng lượt</th>
                            <th class="text-center pe-3 text-success">Trong kỳ</th>
                        </tr>
                    </thead>
                    <tbody class="small">
                        <?php foreach ($tableStats as $t): ?>
                            <tr>
                                <td class="ps-3">
                                    <div class="fw-semibold text-dark"><?= htmlspecialchars($t['ten']) ?></div>
                                    <span class="text-muted" style="font-size: 0.74rem;">Sức chứa <?= (int)$t['suc_chua'] ?> khách</span>
                                </td>
                                <td>
                                    <span class="badge <?= in_array($t['loai'], ['phong_rieng', 'phong_vip']) ? 'bg-primary-subtle text-primary' : 'bg-light text-secondary border' ?>">
                                        <?= in_array($t['loai'], ['phong_rieng', 'phong_vip']) ? 'Phòng VIP' : 'Bàn sảnh' ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-light text-secondary border"><?= (int)$t['all_time_orders'] ?></span>
                                </td>
                                <td class="text-center pe-3">
                                    <span class="badge <?= (int)$t['period_orders'] > 0 ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-light text-muted border' ?>">
                                        <?= (int)$t['period_orders'] ?> lượt
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card tk-card h-100">
            <div class="card-header bg-white border-0 py-3">
                <h6 class="mb-0 fw-bold">
                    <i class="bi bi-balloon-fill text-danger me-2"></i>Thống Kê Theo Loại Dịp Tiệc Trong Kỳ
                </h6>
            </div>
            <div class="table-responsive">
                <table class="table tk-table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th class="ps-3">Loại dịp</th>
                            <th class="text-center">Tổng đơn</th>
                            <th class="text-center pe-3 text-danger">Trong kỳ</th>
                        </tr>
                    </thead>
                    <tbody class="small">
                        <?php foreach ($occasionStats as $occ): ?>
                            <tr>
                                <td class="ps-3 fw-semibold text-dark"><?= htmlspecialchars($occ['ten']) ?></td>
                                <td class="text-center">
                                    <span class="badge bg-light text-secondary border"><?= (int)$occ['all_time_orders'] ?></span>
                                </td>
                                <td class="text-center pe-3">
                                    <span class="badge <?= (int)$occ['period_orders'] > 0 ? 'bg-danger-subtle text-danger border border-danger-subtle' : 'bg-light text-muted border' ?>">
                                        <?= (int)$occ['period_orders'] ?> đơn
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- ═══ CHI TIẾT ĐƠN ĐẶT BÀN TRONG KỲ LỌC ═══ -->
<div class="card tk-card">
    <div class="card-header bg-white border-0 py-3 d-flex justify-content-between align-items-center">
        <h6 class="mb-0 fw-bold">
            <i class="bi bi-list-ul text-primary me-2"></i>Danh Sách Đơn Đặt Bàn Từ <?= $startLabel ?> Đến <?= $endLabel ?>
        </h6>
        <span class="badge bg-light text-dark border"><?= count($periodBookings) ?> đơn</span>
    </div>
    <div class="table-responsive">
        <table class="table tk-table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th class="ps-3">Mã đơn</th>
                    <th>Khách hàng</th>
                    <th>Ngày &amp; Ca</th>
                    <th>Vị trí</th>
                    <th>Set tiệc / Dịp</th>
                    <th class="text-center">Số khách</th>
                    <th class="text-end">Tổng tiền</th>
                    <th class="text-center pe-3">Trạng thái</th>
                </tr>
            </thead>
            <tbody class="small">
                <?php if (empty($periodBookings)): ?>
                    <tr>
                        <td colspan="8" class="text-center py-4 text-muted">
                            <i class="bi bi-inbox fs-2 d-block mb-1"></i>
                            Không có đơn đặt bàn nào trong khoảng thời gian từ <?= $startLabel ?> đến <?= $endLabel ?>.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($periodBookings as $b):
                        $stKey = $b['trang_thai'] !== '' ? $b['trang_thai'] : 'khac';
                        $st    = $statusMeta[$stKey] ?? ['label' => $stKey, 'color' => 'secondary'];
                    ?>
                        <tr>
                            <td class="ps-3 fw-bold">
                                <a href="<?= BASE_URL ?>?action=admin-dat-ban-chi-tiet&id=<?= (int)$b['id'] ?>" class="text-decoration-none text-primary">
                                    #<?= (int)$b['id'] ?>
                                </a>
                            </td>
                            <td>
                                <div class="fw-semibold text-dark"><?= htmlspecialchars($b['khach_hang']) ?></div>
                                <div class="text-muted" style="font-size: 0.74rem;"><?= htmlspecialchars($b['so_dien_thoai']) ?></div>
                            </td>
                            <td>
                                <div><?= date('d/m/Y', strtotime($b['ngay_dat'])) ?></div>
                                <span class="badge bg-secondary-subtle text-secondary" style="font-size: 0.7rem;">
                                    Ca <?= $b['ca'] === 'trua' ? 'Trưa' : 'Tối' ?>
                                </span>
                            </td>
                            <td>
                                <?php if (empty($b['ten_ban'])): ?>
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Chưa xếp bàn</span>
                                <?php else: ?>
                                    <span class="badge bg-light text-dark border"><?= htmlspecialchars($b['ten_ban']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div><?= !empty($b['ten_set']) ? htmlspecialchars($b['ten_set']) : '<span class="text-muted">Chọn món lẻ</span>' ?></div>
                                <?php if (!empty($b['ten_dip'])): ?>
                                    <div class="text-muted" style="font-size: 0.74rem;"><?= htmlspecialchars($b['ten_dip']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-center fw-semibold"><?= (int)$b['so_nguoi'] ?></td>
                            <td class="text-end fw-bold"><?= number_format((float)$b['tong_tien'], 0, ',', '.') ?> đ</td>
                            <td class="text-center pe-3">
                                <span class="badge bg-<?= $st['color'] ?>-subtle text-<?= $st['color'] ?> border border-<?= $st['color'] ?>-subtle">
                                    <?= htmlspecialchars($st['label']) ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Chart.js CDN -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script>
(function () {
    const labels = <?= json_encode($dailyChart['labels'], JSON_UNESCAPED_UNICODE) ?>;
    const orders = <?= json_encode($dailyChart['orders']) ?>;
    const expectedRevs = <?= json_encode($dailyChart['expected_revs']) ?>;
    const paidRevs = <?= json_encode($dailyChart['paid_revs']) ?>;

    const trendCanvas = document.getElementById('dailyTrendChart');
    if (trendCanvas && typeof Chart !== 'undefined') {
        new Chart(trendCanvas, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [
                    {
                        label: 'Giá trị đơn hợp lệ (đ)',
                        data: expectedRevs,
                        backgroundColor: 'rgba(37, 99, 235, 0.25)',
                        borderColor: '#2563eb',
                        borderWidth: 1,
                        borderRadius: 4,
                        yAxisID: 'yRev',
                        order: 2
                    },
                    {
                        label: 'Thực thu thanh toán (đ)',
                        data: paidRevs,
                        backgroundColor: 'rgba(22, 163, 74, 0.55)',
                        borderColor: '#16a34a',
                        borderWidth: 1,
                        borderRadius: 4,
                        yAxisID: 'yRev',
                        order: 2
                    },
                    {
                        label: 'Số đơn hợp lệ',
                        data: orders,
                        type: 'line',
                        borderColor: '#C4603C',
                        backgroundColor: '#C4603C',
                        borderWidth: 2,
                        tension: 0.3,
                        pointRadius: 3,
                        yAxisID: 'yCount',
                        order: 1
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'top' },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) {
                                const val = ctx.parsed.y || 0;
                                if (ctx.dataset.yAxisID === 'yRev') {
                                    return ctx.dataset.label + ': ' + val.toLocaleString('vi-VN') + ' đ';
                                }
                                return ctx.dataset.label + ': ' + val + ' đơn';
                            }
                        }
                    }
                },
                scales: {
                    yRev: {
                        type: 'linear',
                        position: 'left',
                        beginAtZero: true,
                        ticks: {
                            callback: (v) => v.toLocaleString('vi-VN') + ' đ'
                        }
                    },
                    yCount: {
                        type: 'linear',
                        position: 'right',
                        beginAtZero: true,
                        grid: { drawOnChartArea: false },
                        ticks: { stepSize: 1, precision: 0 }
                    }
                }
            }
        });
    }

    const statusCanvas = document.getElementById('statusBreakdownChart');
    const statusLabels = <?= json_encode($chartStatusLabels, JSON_UNESCAPED_UNICODE) ?>;
    const statusData   = <?= json_encode($chartStatusData) ?>;
    const statusColors = <?= json_encode($chartStatusColors) ?>;

    if (statusCanvas && statusData.length > 0 && typeof Chart !== 'undefined') {
        new Chart(statusCanvas, {
            type: 'doughnut',
            data: {
                labels: statusLabels,
                datasets: [{
                    data: statusData,
                    backgroundColor: statusColors,
                    borderWidth: 2,
                    borderColor: '#ffffff'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '62%',
                plugins: {
                    legend: { display: false }
                }
            }
        });
    }
})();
</script>
