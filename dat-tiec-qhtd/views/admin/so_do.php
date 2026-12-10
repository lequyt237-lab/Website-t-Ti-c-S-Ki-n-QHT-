<?php
$hallTables = [];
$gardenTables = [];
$vipRooms = [];

foreach ($banPhongList as $bp) {
    $isVip = in_array($bp['loai'] ?? '', ['phong_vip', 'phong_rieng']);
    if ($isVip) {
        $vipRooms[] = $bp;
    } elseif (stripos($bp['ten'], 'Sân Vườn') !== false || stripos($bp['ten'], 'Vườn') !== false) {
        $gardenTables[] = $bp;
    } else {
        $hallTables[] = $bp;
    }
}

$totalAll       = count($banPhongList);
$totalOccupied  = 0;
$totalAvailable = 0;
$availSeats     = 0;

foreach ($banPhongList as $bp) {
    $bks = $bookingsByTable[$bp['id']] ?? [];
    if (empty($bks)) {
        $totalAvailable++;
        $availSeats += (int)$bp['suc_chua'];
    } else {
        $totalOccupied++;
    }
}

function getTableState($bks) {
    if (empty($bks)) return ['key' => 'free', 'label' => 'Trống'];
    foreach ($bks as $bk) {
        if ($bk['trang_thai'] === 'da_duyet') return ['key' => 'approved', 'label' => 'Đã đặt'];
    }
    return ['key' => 'pending', 'label' => 'Chờ duyệt'];
}
?>

<style>
.bp-shell {
    background: #f8fafc;
}
.blueprint-board {
    background-color: #f8fafc;
    background-image:
        linear-gradient(to right, rgba(148, 163, 184, 0.14) 1px, transparent 1px),
        linear-gradient(to bottom, rgba(148, 163, 184, 0.14) 1px, transparent 1px);
    background-size: 24px 24px;
    border: 4px solid #334155;
    border-radius: 16px;
    padding: 20px;
    position: relative;
    box-shadow: 0 10px 30px rgba(15, 23, 42, 0.08);
}
.arch-wall-label {
    background: #1e293b;
    color: #f8fafc;
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.8px;
    text-transform: uppercase;
    padding: 5px 14px;
    border-radius: 6px;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.arch-stage {
    background: linear-gradient(135deg, #1e293b, #334155);
    color: #fde68a;
    border: 2px solid #f59e0b;
    border-radius: 10px;
    padding: 10px 16px;
    text-align: center;
    font-weight: 700;
    font-size: 0.85rem;
    letter-spacing: 1px;
    box-shadow: 0 4px 12px rgba(245, 158, 11, 0.18);
}
.arch-aisle {
    background: repeating-linear-gradient(
        45deg,
        rgba(226, 232, 240, 0.65),
        rgba(226, 232, 240, 0.65) 10px,
        rgba(241, 245, 249, 0.9) 10px,
        rgba(241, 245, 249, 0.9) 20px
    );
    border: 1.5px dashed #94a3b8;
    border-radius: 10px;
    color: #475569;
    font-size: 0.75rem;
    font-weight: 700;
    letter-spacing: 1px;
    text-transform: uppercase;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 10px;
}
.arch-door {
    background: #ffffff;
    border: 2px solid #0f172a;
    border-bottom: 4px solid #16a34a;
    border-radius: 8px;
    padding: 8px 16px;
    font-size: 0.78rem;
    font-weight: 800;
    color: #0f172a;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    box-shadow: 0 3px 10px rgba(0,0,0,0.08);
}
.arch-counter {
    background: linear-gradient(135deg, #fffbeb, #fef3c7);
    border: 2px solid #d97706;
    border-radius: 10px;
    padding: 8px 14px;
    font-size: 0.78rem;
    font-weight: 700;
    color: #92400e;
    text-align: center;
}
.arch-stairs {
    background: repeating-linear-gradient(
        to bottom,
        #e2e8f0,
        #e2e8f0 6px,
        #cbd5e1 6px,
        #cbd5e1 12px
    );
    border: 2px solid #475569;
    border-radius: 8px;
    padding: 8px 12px;
    font-size: 0.74rem;
    font-weight: 800;
    color: #1e293b;
    text-align: center;
}
.arch-garden-zone {
    background: linear-gradient(180deg, rgba(220, 252, 231, 0.45), rgba(187, 247, 208, 0.35));
    border: 2.5px dashed #16a34a;
    border-radius: 14px;
    padding: 16px;
    position: relative;
}
.arch-pond {
    background: linear-gradient(135deg, #bae6fd, #7dd3fc);
    border: 2px solid #0284c7;
    border-radius: 999px;
    padding: 6px 14px;
    font-size: 0.72rem;
    font-weight: 700;
    color: #0369a1;
    text-align: center;
    margin-bottom: 12px;
}

/* ═══ BÀN TRÒN TOP-DOWN CÓ GHẾ XUNG QUANH ═══ */
.table-spot {
    cursor: pointer;
    padding: 12px 8px;
    border-radius: 14px;
    transition: all 0.2s ease;
    text-align: center;
    position: relative;
    background: rgba(255, 255, 255, 0.75);
    border: 1.5px solid #e2e8f0;
}
.table-spot:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 22px rgba(15, 23, 42, 0.12);
    background: #ffffff;
}
.table-visual {
    width: 112px;
    height: 112px;
    margin: 0 auto 8px;
    position: relative;
    display: flex;
    align-items: center;
    justify-content: center;
}
.table-circle {
    width: 74px;
    height: 74px;
    border-radius: 50%;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    font-weight: 800;
    font-size: 0.76rem;
    line-height: 1.15;
    padding: 4px;
    z-index: 2;
    box-shadow: 0 4px 10px rgba(0,0,0,0.1);
    border: 3px solid #fff;
}
.chair-dot {
    position: absolute;
    width: 15px;
    height: 15px;
    border-radius: 4px;
    z-index: 1;
    border: 1.5px solid #fff;
}
/* 6 ghế quanh bàn tròn */
.c-top    { top: 4px; left: 50%; transform: translateX(-50%); }
.c-bottom { bottom: 4px; left: 50%; transform: translateX(-50%); }
.c-left   { left: 4px; top: 50%; transform: translateY(-50%); }
.c-right  { right: 4px; top: 50%; transform: translateY(-50%); }
.c-tl     { top: 16px; left: 16px; transform: rotate(45deg); }
.c-tr     { top: 16px; right: 16px; transform: rotate(-45deg); }
.c-bl     { bottom: 16px; left: 16px; transform: rotate(-45deg); }
.c-br     { bottom: 16px; right: 16px; transform: rotate(45deg); }

.state-free .table-circle, .state-free .chair-dot { background: #16a34a; color: #fff; }
.state-free .chair-dot { background: #4ade80; }
.state-approved .table-circle { background: #dc2626; color: #fff; }
.state-approved .chair-dot { background: #f87171; }
.state-pending .table-circle { background: #d97706; color: #fff; }
.state-pending .chair-dot { background: #fbbf24; }

/* ═══ PHÒNG VIP KIẾN TRÚC TẦNG 2 ═══ */
.vip-arch-room {
    border: 3.5px solid #334155;
    border-radius: 12px;
    padding: 16px;
    position: relative;
    cursor: pointer;
    transition: all 0.2s ease;
    min-height: 185px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
}
.vip-arch-room:hover {
    transform: translateY(-3px);
    box-shadow: 0 12px 24px rgba(15, 23, 42, 0.14);
}
.vip-arch-room.state-free {
    background: linear-gradient(145deg, #f0fdf4, #dcfce7);
    border-color: #15803d;
}
.vip-arch-room.state-approved {
    background: linear-gradient(145deg, #fef2f2, #fee2e2);
    border-color: #b91c1c;
}
.vip-arch-room.state-pending {
    background: linear-gradient(145deg, #fffbeb, #fef3c7);
    border-color: #b45309;
}
.vip-door-cut {
    position: absolute;
    bottom: -4px;
    left: 24px;
    width: 44px;
    height: 8px;
    background: #fff;
    border-left: 3px solid #334155;
    border-right: 3px solid #334155;
}
.vip-banquet-table {
    height: 44px;
    border-radius: 22px;
    margin: 10px auto;
    width: 78%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.72rem;
    font-weight: 700;
    color: #fff;
    box-shadow: inset 0 2px 6px rgba(0,0,0,0.18);
}
.state-free .vip-banquet-table { background: #16a34a; }
.state-approved .vip-banquet-table { background: #dc2626; }
.state-pending .vip-banquet-table { background: #d97706; }

.highlight-match {
    box-shadow: 0 0 0 3px #2563eb, 0 10px 25px rgba(37, 99, 235, 0.28) !important;
}
.dimmed-node {
    opacity: 0.32;
}
</style>

<div class="container-fluid px-3 py-2 bp-shell">

    <!-- HEADER & BỘ LỌC -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
        <div>
            <h4 class="fw-bold text-dark mb-1">
                <i class="bi bi-compass-fill text-primary me-2"></i>Sơ Đồ Kiến Trúc Nhà Hàng (Tầng 1 &amp; Tầng 2)
            </h4>
            <p class="text-muted small mb-0">
                Bấm trực tiếp vào từng bàn hoặc phòng trên sơ đồ để xem khách đang đặt hoặc kiểm tra bàn trống đón khách tại quầy.
            </p>
        </div>

        <form method="GET" action="<?= BASE_URL ?>" class="d-flex flex-wrap align-items-center gap-2 bg-white p-2 rounded-3 border shadow-sm">
            <input type="hidden" name="action" value="admin-so-do">
            <div class="d-flex align-items-center gap-1">
                <label class="small fw-semibold text-muted ms-1">Ngày:</label>
                <input type="date" name="ngay" value="<?= htmlspecialchars($selectedDate) ?>" class="form-control form-control-sm" onchange="this.form.submit()">
            </div>
            <div class="d-flex align-items-center gap-1">
                <label class="small fw-semibold text-muted ms-1">Ca:</label>
                <select name="ca" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="all" <?= $selectedCa === 'all' ? 'selected' : '' ?>>Cả ngày (Trưa &amp; Tối)</option>
                    <option value="trua" <?= $selectedCa === 'trua' ? 'selected' : '' ?>>☀️ Ca Trưa</option>
                    <option value="toi" <?= $selectedCa === 'toi' ? 'selected' : '' ?>>🌙 Ca Tối</option>
                </select>
            </div>
            <a href="<?= BASE_URL ?>?action=admin-so-do" class="btn btn-sm btn-outline-primary fw-semibold">Hôm nay</a>
        </form>
    </div>

    <!-- THANH TRẠNG THÁI + TÌM BÀN NHANH -->
    <div class="bg-white p-3 rounded-3 border shadow-sm mb-4 d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div class="d-flex flex-wrap align-items-center gap-3 small">
            <span class="badge bg-success px-3 py-2">🟢 Trống: <?= $totalAvailable ?>/<?= $totalAll ?> (<?= $availSeats ?> chỗ)</span>
            <span class="badge bg-danger px-3 py-2">🔴 Đã đặt / Có khách: <?= $totalOccupied ?></span>
            <span class="text-muted"><i class="bi bi-hand-index-thumb me-1"></i>Click vào bàn/phòng để xem chi tiết</span>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
            <select id="filterMapStatus" class="form-select form-select-sm" style="width: 170px;" onchange="applyFloorFilter()">
                <option value="all">Hiện tất cả</option>
                <option value="free">Chỉ hiện bàn/phòng trống</option>
                <option value="occupied">Chỉ hiện đã có khách</option>
            </select>
            <div class="input-group input-group-sm" style="width: 230px;">
                <span class="input-group-text bg-light"><i class="bi bi-people-fill"></i></span>
                <input type="number" id="filterGuestCount" class="form-control" placeholder="Tìm bàn trống cho ... khách" min="1" oninput="applyFloorFilter()">
            </div>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════ -->
    <!-- TẦNG 1: BẢN VẼ SẢNH TIỆC CHÍNH & KHU SÂN VƯỜN -->
    <!-- ══════════════════════════════════════════════════ -->
    <div class="blueprint-board mb-5">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <span class="arch-wall-label"><i class="bi bi-layers-fill text-warning"></i>Mặt Bằng Tầng 1 • Sảnh Tiệc Chính &amp; Sân Vườn</span>
            <span class="small text-muted fw-semibold">Hướng nhìn từ Cửa Chính vào Sân Khấu</span>
        </div>

        <div class="row g-3">
            <!-- SẢNH TIỆC CHÍNH (TRÁI - 8 CỘT) -->
            <div class="col-lg-8">
                <!-- SÂN KHẤU -->
                <div class="arch-stage mb-3">
                    <i class="bi bi-mic-fill me-2"></i>SÂN KHẤU SỰ KIỆN &amp; MÀN HÌNH LED TRUNG TÂM
                </div>

                <!-- LƯỚI BÀN SẢNH + LỐI ĐI CHÍNH Ở GIỮA -->
                <div class="row g-3 align-items-stretch">
                    <?php
                    $half = (int)ceil(count($hallTables) / 2);
                    $leftTables = array_slice($hallTables, 0, $half);
                    $rightTables = array_slice($hallTables, $half);
                    ?>
                    <!-- Dãy bàn bên trái (Gần cửa kính) -->
                    <div class="col-md-5">
                        <div class="text-center small fw-bold text-secondary mb-2 text-uppercase" style="font-size:0.7rem;">Dãy Cửa Kính (Khu A)</div>
                        <div class="row g-2">
                            <?php foreach ($leftTables as $bp):
                                $bks = $bookingsByTable[$bp['id']] ?? [];
                                $st = getTableState($bks);
                                $isFree = empty($bks) ? '1' : '0';
                            ?>
                                <div class="col-6 floor-item" data-free="<?= $isFree ?>" data-capacity="<?= (int)$bp['suc_chua'] ?>">
                                    <div class="table-spot state-<?= $st['key'] ?>"
                                         onclick='openRoomDetailModal(<?= json_encode($bp, JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= json_encode($bks, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                                        <div class="table-visual">
                                            <span class="chair-dot c-top"></span>
                                            <span class="chair-dot c-bottom"></span>
                                            <span class="chair-dot c-left"></span>
                                            <span class="chair-dot c-right"></span>
                                            <span class="chair-dot c-tl"></span>
                                            <span class="chair-dot c-br"></span>
                                            <div class="table-circle">
                                                <span><?= htmlspecialchars($bp['ten']) ?></span>
                                                <small style="font-size:0.65rem; opacity:0.9;"><?= (int)$bp['suc_chua'] ?> chỗ</small>
                                            </div>
                                        </div>
                                        <span class="badge <?= $st['key'] === 'free' ? 'bg-success' : ($st['key'] === 'approved' ? 'bg-danger' : 'bg-warning text-dark') ?>" style="font-size:0.68rem;">
                                            <?= $st['label'] ?>
                                        </span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Lối đi chính ở giữa -->
                    <div class="col-md-2 d-flex">
                        <div class="arch-aisle w-100 flex-column text-center">
                            <i class="bi bi-arrows-vertical fs-5"></i>
                            <span>Lối Đi Chính</span>
                            <i class="bi bi-arrow-up fs-6"></i>
                        </div>
                    </div>

                    <!-- Dãy bàn bên phải (Trung tâm sảnh) -->
                    <div class="col-md-5">
                        <div class="text-center small fw-bold text-secondary mb-2 text-uppercase" style="font-size:0.7rem;">Trung Tâm Sảnh (Khu B)</div>
                        <div class="row g-2">
                            <?php foreach ($rightTables as $bp):
                                $bks = $bookingsByTable[$bp['id']] ?? [];
                                $st = getTableState($bks);
                                $isFree = empty($bks) ? '1' : '0';
                            ?>
                                <div class="col-6 floor-item" data-free="<?= $isFree ?>" data-capacity="<?= (int)$bp['suc_chua'] ?>">
                                    <div class="table-spot state-<?= $st['key'] ?>"
                                         onclick='openRoomDetailModal(<?= json_encode($bp, JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= json_encode($bks, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                                        <div class="table-visual">
                                            <span class="chair-dot c-top"></span>
                                            <span class="chair-dot c-bottom"></span>
                                            <span class="chair-dot c-left"></span>
                                            <span class="chair-dot c-right"></span>
                                            <span class="chair-dot c-tr"></span>
                                            <span class="chair-dot c-bl"></span>
                                            <div class="table-circle">
                                                <span><?= htmlspecialchars($bp['ten']) ?></span>
                                                <small style="font-size:0.65rem; opacity:0.9;"><?= (int)$bp['suc_chua'] ?> chỗ</small>
                                            </div>
                                        </div>
                                        <span class="badge <?= $st['key'] === 'free' ? 'bg-success' : ($st['key'] === 'approved' ? 'bg-danger' : 'bg-warning text-dark') ?>" style="font-size:0.68rem;">
                                            <?= $st['label'] ?>
                                        </span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- KHU CỬA CHÍNH, QUẦY LỄ TÂN & CẦU THANG -->
                <div class="row g-2 align-items-center mt-3 pt-3 border-top border-2 border-secondary-subtle">
                    <div class="col-sm-4">
                        <div class="arch-counter">
                            <i class="bi bi-pc-display me-1"></i>QUẦY LỄ TÂN &amp; THU NGÂN
                        </div>
                    </div>
                    <div class="col-sm-4 text-center">
                        <div class="arch-door">
                            <i class="bi bi-door-open-fill text-success fs-5"></i>CỬA CHÍNH RA VÀO
                        </div>
                    </div>
                    <div class="col-sm-4">
                        <div class="arch-stairs">
                            <i class="bi bi-ladder me-1"></i>CẦU THANG LÊN TẦNG 2 ▲
                        </div>
                    </div>
                </div>
            </div>

            <!-- KHU SÂN VƯỜN NGOÀI TRỜI (PHẢI - 4 CỘT) -->
            <div class="col-lg-4">
                <div class="arch-garden-zone h-100 d-flex flex-column justify-content-between">
                    <div>
                        <div class="text-center fw-bold text-success small text-uppercase mb-2" style="letter-spacing:0.6px;">
                            <i class="bi bi-tree-fill me-1"></i>Khu Sân Vườn Ngoài Trời
                        </div>
                        <div class="arch-pond">
                            <i class="bi bi-water me-1"></i>Hồ Cá Koi &amp; Tiểu Cảnh Sân Vườn
                        </div>

                        <div class="row g-2">
                            <?php if (empty($gardenTables)): ?>
                                <div class="col-12 text-center text-muted small py-4">Không gian cây xanh thư giãn</div>
                            <?php else: ?>
                                <?php foreach ($gardenTables as $bp):
                                    $bks = $bookingsByTable[$bp['id']] ?? [];
                                    $st = getTableState($bks);
                                    $isFree = empty($bks) ? '1' : '0';
                                ?>
                                    <div class="col-6 col-lg-12 floor-item" data-free="<?= $isFree ?>" data-capacity="<?= (int)$bp['suc_chua'] ?>">
                                        <div class="table-spot state-<?= $st['key'] ?>"
                                             onclick='openRoomDetailModal(<?= json_encode($bp, JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= json_encode($bks, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                                            <div class="table-visual">
                                                <span class="chair-dot c-top"></span>
                                                <span class="chair-dot c-bottom"></span>
                                                <span class="chair-dot c-left"></span>
                                                <span class="chair-dot c-right"></span>
                                                <div class="table-circle">
                                                    <span><?= htmlspecialchars($bp['ten']) ?></span>
                                                    <small style="font-size:0.65rem; opacity:0.9;"><?= (int)$bp['suc_chua'] ?> chỗ</small>
                                                </div>
                                            </div>
                                            <span class="badge <?= $st['key'] === 'free' ? 'bg-success' : ($st['key'] === 'approved' ? 'bg-danger' : 'bg-warning text-dark') ?>" style="font-size:0.68rem;">
                                                <?= $st['label'] ?> • +<?= number_format($bp['phu_phi']/1000, 0) ?>k
                                            </span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="text-center mt-3 pt-2 border-top border-success-subtle small fw-semibold text-success">
                        <i class="bi bi-arrow-left-right me-1"></i>Cửa Kính Thông Ra Sảnh Chính
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════ -->
    <!-- TẦNG 2: BẢN VẼ KIẾN TRÚC PHÒNG VIP RIÊNG TƯ -->
    <!-- ══════════════════════════════════════════════════ -->
    <div class="blueprint-board">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <span class="arch-wall-label"><i class="bi bi-star-fill text-warning"></i>Mặt Bằng Tầng 2 • Khu Phòng Tiệc VIP Riêng Tư</span>
            <span class="small text-muted fw-semibold">Các phòng cách âm, có cửa riêng hướng ra hành lang chung</span>
        </div>

        <?php
        $vipHalf = (int)ceil(count($vipRooms) / 2);
        $vipTopRow = array_slice($vipRooms, 0, $vipHalf);
        $vipBottomRow = array_slice($vipRooms, $vipHalf);
        ?>

        <!-- DÃY PHÒNG VIP PHÍA TRÊN -->
        <div class="row g-3 mb-3">
            <?php foreach ($vipTopRow as $bp):
                $bks = $bookingsByTable[$bp['id']] ?? [];
                $st = getTableState($bks);
                $isFree = empty($bks) ? '1' : '0';
            ?>
                <div class="col-md-4 floor-item" data-free="<?= $isFree ?>" data-capacity="<?= (int)$bp['suc_chua'] ?>">
                    <div class="vip-arch-room state-<?= $st['key'] ?>"
                         onclick='openRoomDetailModal(<?= json_encode($bp, JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= json_encode($bks, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="fw-bold text-dark"><i class="bi bi-star-fill text-warning me-1"></i><?= htmlspecialchars($bp['ten']) ?></div>
                                <div class="small text-secondary"><?= (int)$bp['suc_chua'] ?> khách • Phụ phí <?= number_format($bp['phu_phi'], 0, ',', '.') ?>đ</div>
                            </div>
                            <span class="badge <?= $st['key'] === 'free' ? 'bg-success' : ($st['key'] === 'approved' ? 'bg-danger' : 'bg-warning text-dark') ?>">
                                <?= $st['label'] ?>
                            </span>
                        </div>

                        <div class="vip-banquet-table">
                            <?= empty($bks) ? 'Bàn Tiệc VIP (' . (int)$bp['suc_chua'] . ' ghế)' : htmlspecialchars($bks[0]['ho_ten']) ?>
                        </div>

                        <div class="small text-muted text-truncate">
                            <?= empty($bks) ? 'Phòng trống — Bấm để xem chi tiết' : 'Đơn #DB' . str_pad($bks[0]['booking_id'], 4, '0', STR_PAD_LEFT) . ' • ' . ($bks[0]['ca'] === 'trua' ? 'Ca Trưa' : 'Ca Tối') ?>
                        </div>
                        <div class="vip-door-cut" title="Cửa ra hành lang"></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- HÀNH LANG CHUNG & CẦU THANG TẦNG 2 -->
        <div class="row g-2 align-items-center my-3">
            <div class="col-md-3">
                <div class="arch-stairs">
                    <i class="bi bi-ladder me-1"></i>SẢNH THANG MÁY &amp; CẦU THANG TẦNG 2
                </div>
            </div>
            <div class="col-md-9">
                <div class="arch-aisle">
                    <i class="bi bi-arrows-horizontal fs-5"></i>
                    <span>HÀNH LANG CHUNG KHU VIP TẦNG 2</span>
                    <i class="bi bi-arrows-horizontal fs-5"></i>
                </div>
            </div>
        </div>

        <!-- DÃY PHÒNG VIP PHÍA DƯỚI -->
        <div class="row g-3 mt-1">
            <?php foreach ($vipBottomRow as $bp):
                $bks = $bookingsByTable[$bp['id']] ?? [];
                $st = getTableState($bks);
                $isFree = empty($bks) ? '1' : '0';
            ?>
                <div class="col-md-6 floor-item" data-free="<?= $isFree ?>" data-capacity="<?= (int)$bp['suc_chua'] ?>">
                    <div class="vip-arch-room state-<?= $st['key'] ?>"
                         onclick='openRoomDetailModal(<?= json_encode($bp, JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= json_encode($bks, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                        <div class="vip-door-cut" style="top:-4px; bottom:auto;" title="Cửa ra hành lang"></div>
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="fw-bold text-dark"><i class="bi bi-star-fill text-warning me-1"></i><?= htmlspecialchars($bp['ten']) ?></div>
                                <div class="small text-secondary"><?= (int)$bp['suc_chua'] ?> khách • Phụ phí <?= number_format($bp['phu_phi'], 0, ',', '.') ?>đ</div>
                            </div>
                            <span class="badge <?= $st['key'] === 'free' ? 'bg-success' : ($st['key'] === 'approved' ? 'bg-danger' : 'bg-warning text-dark') ?>">
                                <?= $st['label'] ?>
                            </span>
                        </div>

                        <div class="vip-banquet-table">
                            <?= empty($bks) ? 'Bàn Đại Tiệc VIP (' . (int)$bp['suc_chua'] . ' ghế)' : htmlspecialchars($bks[0]['ho_ten']) ?>
                        </div>

                        <div class="small text-muted text-truncate">
                            <?= empty($bks) ? 'Phòng trống — Bấm để xem chi tiết' : 'Đơn #DB' . str_pad($bks[0]['booking_id'], 4, '0', STR_PAD_LEFT) . ' • ' . ($bks[0]['ca'] === 'trua' ? 'Ca Trưa' : 'Ca Tối') ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

</div>

<!-- MODAL CHI TIẾT KHI CLICK VÀO BÀN / PHÒNG TRÊN SƠ ĐỒ -->
<div class="modal fade" id="roomDetailModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold" id="modalRoomTitle">Thông Tin Bàn / Phòng</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="modalRoomBody"></div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Đóng</button>
                <a href="<?= BASE_URL ?>?action=admin-dat-ban" class="btn btn-sm btn-primary fw-semibold">
                    <i class="bi bi-calendar2-check me-1"></i>Mở Danh Sách Đặt Bàn
                </a>
            </div>
        </div>
    </div>
</div>

<script>
function applyFloorFilter() {
    const statusFilter = document.getElementById('filterMapStatus')?.value || 'all';
    const guestCount = parseInt(document.getElementById('filterGuestCount')?.value || '0', 10) || 0;

    document.querySelectorAll('.floor-item').forEach(item => {
        const isFree = item.dataset.free === '1';
        const cap = parseInt(item.dataset.capacity || '0', 10);
        const card = item.querySelector('.table-spot, .vip-arch-room');

        let visible = true;
        if (statusFilter === 'free' && !isFree) visible = false;
        if (statusFilter === 'occupied' && isFree) visible = false;
        item.style.display = visible ? '' : 'none';

        if (card) {
            card.classList.remove('highlight-match', 'dimmed-node');
            if (guestCount > 0) {
                if (isFree && cap >= guestCount) {
                    card.classList.add('highlight-match');
                } else {
                    card.classList.add('dimmed-node');
                }
            }
        }
    });
}

function openRoomDetailModal(bp, bookings) {
    document.getElementById('modalRoomTitle').innerText = bp.ten + ' (' + bp.suc_chua + ' khách)';
    const feeText = Number(bp.phu_phi) > 0
        ? new Intl.NumberFormat('vi-VN').format(bp.phu_phi) + ' đ'
        : 'Miễn phí';

    let html = `
        <div class="p-3 rounded-3 bg-light border mb-3 small">
            <div><strong>Sức chứa:</strong> ${bp.suc_chua} người</div>
            <div><strong>Phụ phí:</strong> ${feeText}</div>
            ${bp.mo_ta ? `<div class="mt-1 text-muted">${bp.mo_ta}</div>` : ''}
        </div>
    `;

    if (!bookings || bookings.length === 0) {
        html += `
            <div class="alert alert-success mb-0 small">
                <i class="bi bi-check-circle-fill me-1"></i>
                <strong>Bàn / Phòng đang TRỐNG</strong> trong ngày/ca đang xem. Bạn có thể xếp khách vãng lai hoặc đơn chờ duyệt vào vị trí này!
            </div>
        `;
    } else {
        html += `<div class="fw-bold small text-uppercase text-secondary mb-2">Đơn đang giữ vị trí này:</div>`;
        bookings.forEach(bk => {
            const caTxt = bk.ca === 'trua' ? '☀️ Ca Trưa' : '🌙 Ca Tối';
            const stTxt = bk.trang_thai === 'da_duyet' ? 'Đã duyệt' : (bk.trang_thai === 'cho_duyet' ? 'Chờ duyệt' : bk.trang_thai);
            html += `
                <a href="<?= BASE_URL ?>?action=admin-dat-ban-chi-tiet&id=${bk.booking_id}"
                   class="d-block p-2 rounded border mb-2 text-decoration-none text-dark bg-white shadow-sm">
                    <div class="d-flex justify-content-between fw-bold small">
                        <span class="text-primary">#DB${String(bk.booking_id).padStart(4, '0')}</span>
                        <span>${caTxt} • ${stTxt}</span>
                    </div>
                    <div class="small mt-1">Khách: <strong>${bk.ho_ten}</strong> (${bk.so_dien_thoai || ''}) • ${bk.so_nguoi} người</div>
                </a>
            `;
        });
    }

    document.getElementById('modalRoomBody').innerHTML = html;
    new bootstrap.Modal(document.getElementById('roomDetailModal')).show();
}
</script>
