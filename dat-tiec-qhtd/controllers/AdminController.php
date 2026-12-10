<?php

class AdminController extends BaseModel
{
    public function __construct()
    {
        parent::__construct();
        $this->ensureBookingPaymentSchema();
        $this->checkAdminAuth();
    }

    // Middleware kiểm tra quyền admin
    private function checkAdminAuth()
    {
        if (!isset($_SESSION['user'])) {
            $_SESSION['error'] = 'Vui lòng đăng nhập với tài khoản Quản trị viên để tiếp tục.';
            header('Location: ' . BASE_URL . '?action=dang-nhap');
            exit;
        }

        if (($_SESSION['user']['vai_tro'] ?? '') !== 'admin') {
            $_SESSION['error'] = 'Bạn không có quyền truy cập vào trang Quản trị viên.';
            header('Location: ' . BASE_URL);
            exit;
        }
    }

    // 1. Trang chủ Dashboard quản trị
    public function index()
    {
        // Thống kê tổng số
        $totalUsers      = $this->pdo->query("SELECT COUNT(*) FROM nguoidung")->fetchColumn();
        $totalTables     = $this->pdo->query("SELECT COUNT(*) FROM ban_phong")->fetchColumn();
        $totalDishes     = $this->pdo->query("SELECT COUNT(*) FROM mon_an")->fetchColumn();
        $totalSets       = $this->pdo->query("SELECT COUNT(*) FROM set_tiec")->fetchColumn();
        $totalBookings   = $this->pdo->query("SELECT COUNT(*) FROM dat_ban")->fetchColumn();
        $pendingBookings = $this->pdo->query("SELECT COUNT(*) FROM dat_ban WHERE trang_thai = 'cho_duyet'")->fetchColumn();

        // Thống kê thanh toán & doanh thu
        $paymentModel = new PaymentModel();
        $paymentStats = $paymentModel->getPaymentStats();

        // Danh sách đơn đặt bàn gần đây
        $sqlRecentBookings = "
            SELECT db.*, nd.ho_ten AS khach_hang, nd.so_dien_thoai,
                   COALESCE((SELECT GROUP_CONCAT(bp_sub.ten SEPARATOR ' + ') 
                             FROM datban_banphong dbp 
                             JOIN ban_phong bp_sub ON dbp.banphong_id = bp_sub.id 
                             WHERE dbp.datban_id = db.id), bp.ten) AS ten_ban,
                   (SELECT COUNT(*) FROM datban_banphong dbp WHERE dbp.datban_id = db.id) AS so_luong_ban_ghep,
                   ld.ten AS ten_dip, st.ten AS ten_set
            FROM dat_ban db
            JOIN nguoidung nd ON db.nguoidung_id = nd.id
            LEFT JOIN ban_phong bp ON db.banphong_id = bp.id
            LEFT JOIN loai_dip ld ON db.loaidip_id = ld.id
            LEFT JOIN set_tiec st ON db.set_id = st.id
            ORDER BY db.id DESC
            LIMIT 8
        ";
        $recentBookings = $this->pdo->query($sqlRecentBookings)->fetchAll();

        // Danh sách bàn/phòng
        $tables = $this->pdo->query("SELECT * FROM ban_phong ORDER BY id ASC")->fetchAll();

        $stats = [
            'users'            => $totalUsers,
            'tables'           => $totalTables,
            'dishes'           => $totalDishes,
            'sets'             => $totalSets,
            'bookings'         => $totalBookings,
            'pending'          => $pendingBookings,
            'revenue'          => $paymentStats['total_revenue'] ?? 0,
            'today_revenue'    => $paymentStats['today_revenue'] ?? 0,
            'pending_payments' => $paymentStats['pending_confirm'] ?? 0,
        ];

        $title      = 'Bảng điều khiển Quản trị - QHT Banquet';
        $activeMenu = 'dashboard';
        $adminView  = 'dashboard';

        require_once PATH_VIEW . 'admin/layout.php';
    }

    /**
     * 1b. Trang Thống Kê & Báo Cáo theo khoảng thời gian (mặc định 01/11/2026 - 17/12/2026)
     */
    public function statistics()
    {
        $defaultStart = '2026-11-01';
        $defaultEnd   = '2026-12-17';

        $startDate = $this->normalizeDateInput($_GET['start_date'] ?? null, $defaultStart);
        $endDate   = $this->normalizeDateInput($_GET['end_date'] ?? null, $defaultEnd);

        $dateSwapped = false;
        if ($startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
            $dateSwapped = true;
        }

        $totalDays = (int)(new DateTime($startDate))->diff(new DateTime($endDate))->days + 1;

        $summary       = $this->fetchPeriodBookingSummary($startDate, $endDate);
        $paymentStats  = $this->fetchPeriodPaymentSummary($startDate, $endDate);
        $statusCounts  = $this->fetchPeriodStatusBreakdown($startDate, $endDate);
        $dailyChart    = $this->buildDailyChartSeries($startDate, $endDate);
        $dishStats     = $this->fetchDishStatsInPeriod($startDate, $endDate);
        $setStats      = $this->fetchSetStatsInPeriod($startDate, $endDate);
        $tableStats    = $this->fetchTableStatsInPeriod($startDate, $endDate);
        $occasionStats = $this->fetchOccasionStatsInPeriod($startDate, $endDate);
        $periodBookings = $this->fetchBookingsInPeriod($startDate, $endDate);

        $title      = 'Thống Kê Báo Cáo - QHT Banquet';
        $activeMenu = 'thong-ke';
        $adminView  = 'thong_ke';

        require_once PATH_VIEW . 'admin/layout.php';
    }

    /** Chuẩn hóa chuỗi ngày Y-m-d từ query string, fallback về mặc định nếu không hợp lệ */
    private function normalizeDateInput(?string $raw, string $fallback): string
    {
        $value = trim((string)$raw);
        if ($value === '') {
            return $fallback;
        }
        $dt = DateTime::createFromFormat('Y-m-d', $value);
        return ($dt && $dt->format('Y-m-d') === $value) ? $value : $fallback;
    }

    /** Tổng hợp số liệu đơn đặt bàn trong khoảng [startDate, endDate] */
    private function fetchPeriodBookingSummary(string $startDate, string $endDate): array
    {
        $sql = "
            SELECT
                COUNT(*) AS total_bookings,
                SUM(CASE WHEN trang_thai NOT IN ('da_huy', 'huy', 'tu_choi') THEN 1 ELSE 0 END) AS valid_bookings,
                SUM(CASE WHEN trang_thai IN ('da_duyet', 'hoan_thanh') THEN 1 ELSE 0 END) AS approved_bookings,
                SUM(CASE WHEN trang_thai = 'cho_duyet' THEN 1 ELSE 0 END) AS pending_bookings,
                SUM(CASE WHEN trang_thai = 'hoan_thanh' THEN 1 ELSE 0 END) AS completed_bookings,
                SUM(CASE WHEN trang_thai IN ('da_huy', 'huy', 'tu_choi') THEN 1 ELSE 0 END) AS cancelled_bookings,
                COALESCE(SUM(CASE WHEN trang_thai NOT IN ('da_huy', 'huy', 'tu_choi') THEN so_nguoi ELSE 0 END), 0) AS total_guests,
                COALESCE(SUM(CASE WHEN trang_thai NOT IN ('da_huy', 'huy', 'tu_choi') THEN tong_tien ELSE 0 END), 0) AS expected_revenue,
                COALESCE(SUM(CASE WHEN trang_thai NOT IN ('da_huy', 'huy', 'tu_choi') THEN so_tien_da_tra ELSE 0 END), 0) AS booking_paid_total
            FROM dat_ban
            WHERE ngay_dat BETWEEN ? AND ?
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$startDate, $endDate]);
        $row = $stmt->fetch() ?: [];

        $valid = (int)($row['valid_bookings'] ?? 0);
        $guests = (int)($row['total_guests'] ?? 0);

        return [
            'total_bookings'     => (int)($row['total_bookings'] ?? 0),
            'valid_bookings'     => $valid,
            'approved_bookings'  => (int)($row['approved_bookings'] ?? 0),
            'pending_bookings'   => (int)($row['pending_bookings'] ?? 0),
            'completed_bookings' => (int)($row['completed_bookings'] ?? 0),
            'cancelled_bookings' => (int)($row['cancelled_bookings'] ?? 0),
            'total_guests'       => $guests,
            'avg_guests'         => $valid > 0 ? round($guests / $valid, 1) : 0,
            'expected_revenue'   => (float)($row['expected_revenue'] ?? 0),
            'booking_paid_total' => (float)($row['booking_paid_total'] ?? 0),
        ];
    }

    /** Tổng hợp giao dịch thanh toán trong khoảng [startDate, endDate] */
    private function fetchPeriodPaymentSummary(string $startDate, string $endDate): array
    {
        $sql = "
            SELECT
                COUNT(*) AS total_transactions,
                COALESCE(SUM(CASE WHEN trang_thai = 'thanh_cong' THEN so_tien ELSE 0 END), 0) AS actual_revenue,
                SUM(CASE WHEN trang_thai = 'thanh_cong' THEN 1 ELSE 0 END) AS success_count,
                SUM(CASE WHEN trang_thai = 'cho_xac_nhan' THEN 1 ELSE 0 END) AS pending_confirm
            FROM thanh_toan
            WHERE DATE(ngay_thanh_toan) BETWEEN ? AND ?
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$startDate, $endDate]);
        $row = $stmt->fetch() ?: [];

        return [
            'total_transactions' => (int)($row['total_transactions'] ?? 0),
            'actual_revenue'     => (float)($row['actual_revenue'] ?? 0),
            'success_count'      => (int)($row['success_count'] ?? 0),
            'pending_confirm'    => (int)($row['pending_confirm'] ?? 0),
        ];
    }

    /** Thống kê số lượng đơn theo từng trạng thái trong kỳ */
    private function fetchPeriodStatusBreakdown(string $startDate, string $endDate): array
    {
        $stmt = $this->pdo->prepare("
            SELECT trang_thai, COUNT(*) AS total
            FROM dat_ban
            WHERE ngay_dat BETWEEN ? AND ?
            GROUP BY trang_thai
        ");
        $stmt->execute([$startDate, $endDate]);
        $rows = $stmt->fetchAll();

        $result = [];
        foreach ($rows as $r) {
            $key = $r['trang_thai'] !== '' ? $r['trang_thai'] : 'khac';
            $result[$key] = ($result[$key] ?? 0) + (int)$r['total'];
        }
        return $result;
    }

    /** Tạo chuỗi dữ liệu theo ngày cho biểu đồ đơn hàng & doanh thu */
    private function buildDailyChartSeries(string $startDate, string $endDate): array
    {
        $stmtOrders = $this->pdo->prepare("
            SELECT ngay_dat AS d,
                   COUNT(*) AS total_orders,
                   SUM(CASE WHEN trang_thai NOT IN ('da_huy', 'huy', 'tu_choi') THEN 1 ELSE 0 END) AS valid_orders,
                   COALESCE(SUM(CASE WHEN trang_thai NOT IN ('da_huy', 'huy', 'tu_choi') THEN tong_tien ELSE 0 END), 0) AS expected_rev
            FROM dat_ban
            WHERE ngay_dat BETWEEN ? AND ?
            GROUP BY ngay_dat
            ORDER BY ngay_dat ASC
        ");
        $stmtOrders->execute([$startDate, $endDate]);
        $orderByDay = [];
        foreach ($stmtOrders->fetchAll() as $row) {
            $orderByDay[$row['d']] = $row;
        }

        $stmtPay = $this->pdo->prepare("
            SELECT DATE(ngay_thanh_toan) AS d,
                   COALESCE(SUM(so_tien), 0) AS paid_rev
            FROM thanh_toan
            WHERE trang_thai = 'thanh_cong'
              AND DATE(ngay_thanh_toan) BETWEEN ? AND ?
            GROUP BY DATE(ngay_thanh_toan)
            ORDER BY d ASC
        ");
        $stmtPay->execute([$startDate, $endDate]);
        $payByDay = [];
        foreach ($stmtPay->fetchAll() as $row) {
            $payByDay[$row['d']] = (float)$row['paid_rev'];
        }

        $startDt = new DateTime($startDate);
        $endDt   = new DateTime($endDate);
        $days    = (int)$startDt->diff($endDt)->days + 1;

        $labels = [];
        $orders = [];
        $expectedRevs = [];
        $paidRevs = [];

        if ($days <= 93) {
            $cursor = clone $startDt;
            while ($cursor <= $endDt) {
                $d = $cursor->format('Y-m-d');
                $labels[]       = $cursor->format('d/m');
                $orders[]       = (int)($orderByDay[$d]['valid_orders'] ?? 0);
                $expectedRevs[] = (float)($orderByDay[$d]['expected_rev'] ?? 0);
                $paidRevs[]     = (float)($payByDay[$d] ?? 0);
                $cursor->modify('+1 day');
            }
        } else {
            $allDates = array_unique(array_merge(array_keys($orderByDay), array_keys($payByDay)));
            sort($allDates);
            foreach ($allDates as $d) {
                $labels[]       = date('d/m/Y', strtotime($d));
                $orders[]       = (int)($orderByDay[$d]['valid_orders'] ?? 0);
                $expectedRevs[] = (float)($orderByDay[$d]['expected_rev'] ?? 0);
                $paidRevs[]     = (float)($payByDay[$d] ?? 0);
            }
        }

        return [
            'labels'        => $labels,
            'orders'        => $orders,
            'expected_revs' => $expectedRevs,
            'paid_revs'     => $paidRevs,
        ];
    }

    /** Thống kê từng món ăn: so sánh số đơn toàn thời gian và số đơn/số lượng trong kỳ lọc */
    private function fetchDishStatsInPeriod(string $startDate, string $endDate): array
    {
        $sql = "
            SELECT m.id, m.ten, m.nhom_mon, m.gia,
                   COUNT(DISTINCT CASE WHEN db.id IS NOT NULL AND db.trang_thai NOT IN ('da_huy', 'huy', 'tu_choi') THEN db.id END) AS all_time_orders,
                   COALESCE(SUM(CASE WHEN db.id IS NOT NULL AND db.trang_thai NOT IN ('da_huy', 'huy', 'tu_choi') THEN cm.so_luong ELSE 0 END), 0) AS all_time_qty,
                   COUNT(DISTINCT CASE WHEN db.ngay_dat BETWEEN ? AND ? AND db.trang_thai NOT IN ('da_huy', 'huy', 'tu_choi') THEN db.id END) AS period_orders,
                   COALESCE(SUM(CASE WHEN db.ngay_dat BETWEEN ? AND ? AND db.trang_thai NOT IN ('da_huy', 'huy', 'tu_choi') THEN cm.so_luong ELSE 0 END), 0) AS period_qty,
                   COALESCE(SUM(CASE WHEN db.ngay_dat BETWEEN ? AND ? AND db.trang_thai NOT IN ('da_huy', 'huy', 'tu_choi') THEN cm.so_luong * cm.don_gia ELSE 0 END), 0) AS period_revenue
            FROM mon_an m
            LEFT JOIN chitiet_mon cm ON m.id = cm.mon_id
            LEFT JOIN dat_ban db ON cm.datban_id = db.id
            GROUP BY m.id, m.ten, m.nhom_mon, m.gia
            ORDER BY period_qty DESC, period_orders DESC, all_time_orders DESC, m.id ASC
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$startDate, $endDate, $startDate, $endDate, $startDate, $endDate]);
        return $stmt->fetchAll();
    }

    /** Thống kê từng Set Tiệc: số đơn toàn thời gian và số đơn/doanh thu trong kỳ lọc */
    private function fetchSetStatsInPeriod(string $startDate, string $endDate): array
    {
        $sql = "
            SELECT st.id, st.ten, st.gia, st.so_nguoi_phu_hop,
                   COUNT(CASE WHEN db.id IS NOT NULL AND db.trang_thai NOT IN ('da_huy', 'huy', 'tu_choi') THEN 1 END) AS all_time_orders,
                   COUNT(CASE WHEN db.ngay_dat BETWEEN ? AND ? AND db.trang_thai NOT IN ('da_huy', 'huy', 'tu_choi') THEN 1 END) AS period_orders,
                   COALESCE(SUM(CASE WHEN db.ngay_dat BETWEEN ? AND ? AND db.trang_thai NOT IN ('da_huy', 'huy', 'tu_choi') THEN COALESCE(db.gia_set_luc_dat, st.gia) ELSE 0 END), 0) AS period_revenue
            FROM set_tiec st
            LEFT JOIN dat_ban db ON st.id = db.set_id
            GROUP BY st.id, st.ten, st.gia, st.so_nguoi_phu_hop
            ORDER BY period_orders DESC, all_time_orders DESC, st.id ASC
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$startDate, $endDate, $startDate, $endDate]);
        return $stmt->fetchAll();
    }

    /** Thống kê lượt sử dụng Bàn & Phòng trong kỳ lọc */
    private function fetchTableStatsInPeriod(string $startDate, string $endDate): array
    {
        $sql = "
            SELECT bp.id, bp.ten, bp.loai, bp.suc_chua, bp.phu_phi,
                   COUNT(DISTINCT CASE WHEN db.id IS NOT NULL AND db.trang_thai NOT IN ('da_huy', 'huy', 'tu_choi') THEN db.id END) AS all_time_orders,
                   COUNT(DISTINCT CASE WHEN db.ngay_dat BETWEEN ? AND ? AND db.trang_thai NOT IN ('da_huy', 'huy', 'tu_choi') THEN db.id END) AS period_orders
            FROM ban_phong bp
            LEFT JOIN (
                SELECT datban_id, banphong_id FROM datban_banphong
                UNION
                SELECT id AS datban_id, banphong_id FROM dat_ban WHERE banphong_id IS NOT NULL
            ) rel ON bp.id = rel.banphong_id
            LEFT JOIN dat_ban db ON rel.datban_id = db.id
            GROUP BY bp.id, bp.ten, bp.loai, bp.suc_chua, bp.phu_phi
            ORDER BY period_orders DESC, all_time_orders DESC, bp.id ASC
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$startDate, $endDate]);
        return $stmt->fetchAll();
    }

    /** Thống kê theo Loại Dịp trong kỳ lọc */
    private function fetchOccasionStatsInPeriod(string $startDate, string $endDate): array
    {
        $sql = "
            SELECT ld.id, ld.ten,
                   COUNT(CASE WHEN db.id IS NOT NULL AND db.trang_thai NOT IN ('da_huy', 'huy', 'tu_choi') THEN 1 END) AS all_time_orders,
                   COUNT(CASE WHEN db.ngay_dat BETWEEN ? AND ? AND db.trang_thai NOT IN ('da_huy', 'huy', 'tu_choi') THEN 1 END) AS period_orders
            FROM loai_dip ld
            LEFT JOIN dat_ban db ON ld.id = db.loaidip_id
            GROUP BY ld.id, ld.ten
            ORDER BY period_orders DESC, all_time_orders DESC, ld.id ASC
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$startDate, $endDate]);
        return $stmt->fetchAll();
    }

    /** Danh sách đơn đặt bàn trong khoảng [startDate, endDate] */
    private function fetchBookingsInPeriod(string $startDate, string $endDate): array
    {
        $sql = "
            SELECT db.*,
                   nd.ho_ten AS khach_hang, nd.so_dien_thoai,
                   COALESCE((SELECT GROUP_CONCAT(bp_sub.ten SEPARATOR ' + ')
                             FROM datban_banphong dbp
                             JOIN ban_phong bp_sub ON dbp.banphong_id = bp_sub.id
                             WHERE dbp.datban_id = db.id), bp.ten) AS ten_ban,
                   ld.ten AS ten_dip,
                   st.ten AS ten_set
            FROM dat_ban db
            JOIN nguoidung nd ON db.nguoidung_id = nd.id
            LEFT JOIN ban_phong bp ON db.banphong_id = bp.id
            LEFT JOIN loai_dip ld ON db.loaidip_id = ld.id
            LEFT JOIN set_tiec st ON db.set_id = st.id
            WHERE db.ngay_dat BETWEEN ? AND ?
            ORDER BY db.ngay_dat DESC, db.id DESC
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$startDate, $endDate]);
        return $stmt->fetchAll();
    }

    /* ═══════════════════════════════════════════
       QUẢN LÝ SET TIỆC
    ═══════════════════════════════════════════ */

    // Danh sách Set Tiệc
    public function setTiec()
    {
        $model = new SetTiecModel();
        $sets = $model->getAll();

        $title = 'Quản Lý Thực Đơn Set Tiệc';
        $adminView = 'set_tiec';

        require_once PATH_VIEW . 'admin/layout.php';
    }

    // Form thêm mới Set Tiệc
    public function setTiecCreate()
    {
        $model = new SetTiecModel();
        $allMonAn = $model->getAllMonAn();
        $nhomMon = $model->getNhomMon();

        $title = 'Thêm Set Tiệc Mới';
        $adminView = 'set_tiec_form';
        $formAction = BASE_URL . '?action=admin-set-tiec-store';
        $set = null;
        $selectedMonIds = [];

        require_once PATH_VIEW . 'admin/layout.php';
    }

    // Lưu Set Tiệc mới
    public function setTiecStore()
    {
        $model = new SetTiecModel();

        $data = [
            'ten'             => trim($_POST['ten'] ?? ''),
            'gia'             => floatval($_POST['gia'] ?? 0),
            'so_nguoi_phu_hop'=> intval($_POST['so_nguoi_phu_hop'] ?? 0),
            'mo_ta'           => trim($_POST['mo_ta'] ?? ''),
        ];

        // Validate
        if (empty($data['ten']) || $data['gia'] <= 0 || $data['so_nguoi_phu_hop'] <= 0) {
            $_SESSION['error'] = 'Vui lòng điền đầy đủ thông tin (tên, giá > 0, số người > 0).';
            header('Location: ' . BASE_URL . '?action=admin-set-tiec-create');
            exit;
        }

        $setId = $model->create($data);

        // Thêm món vào set
        $monIds = $_POST['mon_ids'] ?? [];
        if (!empty($monIds)) {
            $model->syncMonForSet($setId, $monIds);
        }

        $_SESSION['success'] = "Đã thêm Set Tiệc \"{$data['ten']}\" thành công!";
        header('Location: ' . BASE_URL . '?action=admin-set-tiec');
        exit;
    }

    // Form chỉnh sửa Set Tiệc
    public function setTiecEdit()
    {
        $id = intval($_GET['id'] ?? 0);
        $model = new SetTiecModel();
        $set = $model->getById($id);

        if (!$set) {
            $_SESSION['error'] = 'Không tìm thấy Set Tiệc này.';
            header('Location: ' . BASE_URL . '?action=admin-set-tiec');
            exit;
        }

        $allMonAn = $model->getAllMonAn();
        $nhomMon = $model->getNhomMon();
        $selectedMonIds = $model->getMonIdsBySetId($id);

        $title = 'Chỉnh Sửa: ' . htmlspecialchars($set['ten']);
        $adminView = 'set_tiec_form';
        $formAction = BASE_URL . '?action=admin-set-tiec-update&id=' . $id;

        require_once PATH_VIEW . 'admin/layout.php';
    }

    // Cập nhật Set Tiệc
    public function setTiecUpdate()
    {
        $id = intval($_GET['id'] ?? 0);
        $model = new SetTiecModel();
        $set = $model->getById($id);

        if (!$set) {
            $_SESSION['error'] = 'Không tìm thấy Set Tiệc này.';
            header('Location: ' . BASE_URL . '?action=admin-set-tiec');
            exit;
        }

        $data = [
            'ten'             => trim($_POST['ten'] ?? ''),
            'gia'             => floatval($_POST['gia'] ?? 0),
            'so_nguoi_phu_hop'=> intval($_POST['so_nguoi_phu_hop'] ?? 0),
            'mo_ta'           => trim($_POST['mo_ta'] ?? ''),
        ];

        if (empty($data['ten']) || $data['gia'] <= 0 || $data['so_nguoi_phu_hop'] <= 0) {
            $_SESSION['error'] = 'Vui lòng điền đầy đủ thông tin.';
            header('Location: ' . BASE_URL . '?action=admin-set-tiec-edit&id=' . $id);
            exit;
        }

        $model->update($id, $data);

        // Đồng bộ danh sách món
        $monIds = $_POST['mon_ids'] ?? [];
        $model->syncMonForSet($id, $monIds);

        $_SESSION['success'] = "Đã cập nhật Set Tiệc \"{$data['ten']}\" thành công!";
        header('Location: ' . BASE_URL . '?action=admin-set-tiec');
        exit;
    }

    // Xóa Set Tiệc
    public function setTiecDelete()
    {
        $id = intval($_GET['id'] ?? 0);
        $model = new SetTiecModel();
        $set = $model->getById($id);

        if (!$set) {
            $_SESSION['error'] = 'Không tìm thấy Set Tiệc.';
            header('Location: ' . BASE_URL . '?action=admin-set-tiec');
            exit;
        }

        // Kiểm tra set có đang được dùng trong đơn đặt bàn không
        if ($model->isSetInUse($id)) {
            $_SESSION['error'] = "Không thể xóa \"{$set['ten']}\" vì đang có đơn đặt bàn sử dụng set này.";
            header('Location: ' . BASE_URL . '?action=admin-set-tiec');
            exit;
        }

        $model->delete($id);
        $_SESSION['success'] = "Đã xóa Set Tiệc \"{$set['ten']}\" thành công!";
        header('Location: ' . BASE_URL . '?action=admin-set-tiec');
        exit;
    }

    // Chi tiết Set Tiệc (xem danh sách món)
    public function setTiecDetail()
    {
        $id = intval($_GET['id'] ?? 0);
        $model = new SetTiecModel();
        $set = $model->getById($id);

        if (!$set) {
            $_SESSION['error'] = 'Không tìm thấy Set Tiệc.';
            header('Location: ' . BASE_URL . '?action=admin-set-tiec');
            exit;
        }

        $monTrongSet = $model->getMonBySetId($id);

        $title = 'Chi Tiết: ' . htmlspecialchars($set['ten']);
        $adminView = 'set_tiec_detail';

        require_once PATH_VIEW . 'admin/layout.php';
    }

    // 2. Quản lý danh sách Đặt Bàn (Bộ lọc trạng thái, tìm kiếm, ngày tháng)
    public function bookings()
    {
        $status    = trim($_GET['status'] ?? 'all');
        $payStatus = trim($_GET['pay_status'] ?? 'all');
        $search    = trim($_GET['q'] ?? '');
        $date      = trim($_GET['date'] ?? '');

        // Đếm số lượng theo từng trạng thái để làm badge tab
        $counts = [
            'all'         => (int)$this->pdo->query("SELECT COUNT(*) FROM dat_ban")->fetchColumn(),
            'cho_duyet'   => (int)$this->pdo->query("SELECT COUNT(*) FROM dat_ban WHERE trang_thai = 'cho_duyet'")->fetchColumn(),
            'da_duyet'    => (int)$this->pdo->query("SELECT COUNT(*) FROM dat_ban WHERE trang_thai = 'da_duyet'")->fetchColumn(),
            'yeu_cau_huy' => (int)$this->pdo->query("SELECT COUNT(*) FROM dat_ban WHERE trang_thai = 'yeu_cau_huy'")->fetchColumn(),
            'hoan_thanh'  => (int)$this->pdo->query("SELECT COUNT(*) FROM dat_ban WHERE trang_thai = 'hoan_thanh'")->fetchColumn(),
            'tu_choi'     => (int)$this->pdo->query("SELECT COUNT(*) FROM dat_ban WHERE trang_thai = 'tu_choi'")->fetchColumn(),
            'huy'         => (int)$this->pdo->query("SELECT COUNT(*) FROM dat_ban WHERE trang_thai = 'huy'")->fetchColumn(),
        ];

        // Xây dựng câu truy vấn có lọc
        $sql = "
            SELECT db.*, 
                   nd.ho_ten AS khach_hang, nd.so_dien_thoai, nd.email,
                   COALESCE((SELECT GROUP_CONCAT(bp_sub.ten SEPARATOR ' + ') 
                             FROM datban_banphong dbp 
                             JOIN ban_phong bp_sub ON dbp.banphong_id = bp_sub.id 
                             WHERE dbp.datban_id = db.id), bp.ten) AS ten_ban,
                   bp.loai AS loai_ban,
                   COALESCE((SELECT SUM(bp_sub.suc_chua) 
                             FROM datban_banphong dbp 
                             JOIN ban_phong bp_sub ON dbp.banphong_id = bp_sub.id 
                             WHERE dbp.datban_id = db.id), bp.suc_chua) AS suc_chua,
                   (SELECT COUNT(*) FROM datban_banphong dbp WHERE dbp.datban_id = db.id) AS so_luong_ban_ghep,
                   bp.phu_phi,
                   ld.ten AS ten_dip,
                   st.ten AS ten_set,
                   (SELECT COUNT(*) FROM chitiet_mon cm WHERE cm.datban_id = db.id) AS so_mon_ngoai
            FROM dat_ban db
            JOIN nguoidung nd ON db.nguoidung_id = nd.id
            LEFT JOIN ban_phong bp ON db.banphong_id = bp.id
            LEFT JOIN loai_dip ld ON db.loaidip_id = ld.id
            LEFT JOIN set_tiec st ON db.set_id = st.id
            WHERE 1=1
        ";
        $params = [];

        if ($status !== 'all' && in_array($status, ['cho_duyet', 'da_duyet', 'yeu_cau_huy', 'hoan_thanh', 'tu_choi', 'huy'])) {
            $sql .= " AND db.trang_thai = :status";
            $params[':status'] = $status;
        }

        if ($payStatus !== 'all' && in_array($payStatus, ['chua_thanh_toan', 'da_dat_coc', 'da_thanh_toan'])) {
            $sql .= " AND db.trang_thai_thanh_toan = :pay_status";
            $params[':pay_status'] = $payStatus;
        }

        if (!empty($date)) {
            $sql .= " AND db.ngay_dat = :date";
            $params[':date'] = $date;
        }

        if (!empty($search)) {
            $sql .= " AND (nd.ho_ten LIKE :q OR nd.so_dien_thoai LIKE :q OR db.id = :exact_id)";
            $params[':q'] = "%$search%";
            $params[':exact_id'] = (int)$search;
        }

        $sql .= " ORDER BY db.id DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $bookings = $stmt->fetchAll();

        $title      = 'Quản lý Duyệt Đặt Bàn - QHT Banquet';
        $activeMenu = 'dat-ban';
        $adminView  = 'bookings/index';

        require_once PATH_VIEW . 'admin/layout.php';
    }

    // 3. Xem chi tiết đơn đặt bàn
    public function bookingDetail()
    {
        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0) {
            $_SESSION['error'] = 'Mã đơn đặt bàn không hợp lệ.';
            header('Location: ' . BASE_URL . '?action=admin-dat-ban');
            exit;
        }

        $sql = "
            SELECT db.*, 
                   nd.ho_ten AS khach_hang, nd.so_dien_thoai, nd.email,
                   COALESCE((SELECT GROUP_CONCAT(bp_sub.ten SEPARATOR ' + ') 
                             FROM datban_banphong dbp 
                             JOIN ban_phong bp_sub ON dbp.banphong_id = bp_sub.id 
                             WHERE dbp.datban_id = db.id), bp.ten) AS ten_ban,
                   bp.loai AS loai_ban,
                   COALESCE((SELECT SUM(bp_sub.suc_chua) 
                             FROM datban_banphong dbp 
                             JOIN ban_phong bp_sub ON dbp.banphong_id = bp_sub.id 
                             WHERE dbp.datban_id = db.id), bp.suc_chua) AS suc_chua,
                   (SELECT COUNT(*) FROM datban_banphong dbp WHERE dbp.datban_id = db.id) AS so_luong_ban_ghep,
                   bp.phu_phi, bp.mo_ta AS mota_ban,
                   ld.ten AS ten_dip, ld.mo_ta AS mota_dip,
                   st.ten AS ten_set, st.gia AS gia_set
            FROM dat_ban db
            JOIN nguoidung nd ON db.nguoidung_id = nd.id
            LEFT JOIN ban_phong bp ON db.banphong_id = bp.id
            LEFT JOIN loai_dip ld ON db.loaidip_id = ld.id
            LEFT JOIN set_tiec st ON db.set_id = st.id
            WHERE db.id = :id
            LIMIT 1
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
        $booking = $stmt->fetch();

        if (!$booking) {
            $_SESSION['error'] = "Không tìm thấy đơn đặt bàn #$id.";
            header('Location: ' . BASE_URL . '?action=admin-dat-ban');
            exit;
        }

        // Lấy danh sách các bàn/phòng đang gán cho đơn này
        $assignedTableIds = [];
        try {
            $stmtAssigned = $this->pdo->prepare("SELECT banphong_id FROM datban_banphong WHERE datban_id = :id");
            $stmtAssigned->execute([':id' => $id]);
            $assignedTableIds = $stmtAssigned->fetchAll(PDO::FETCH_COLUMN);
        } catch (Exception $e) {}
        if (empty($assignedTableIds) && !empty($booking['banphong_id'])) {
            $assignedTableIds = [(int)$booking['banphong_id']];
        }

        // Lấy danh sách tất cả bàn & phòng trong hệ thống
        $allTables = $this->pdo->query("SELECT * FROM ban_phong ORDER BY loai DESC, suc_chua ASC, id ASC")->fetchAll();

        // Tách danh sách: Phòng VIP và Bàn sảnh
        $phongVIPList = array_values(array_filter($allTables, fn($t) => in_array($t['loai'], ['phong_vip', 'phong_rieng'])));
        $banSanhList  = array_values(array_filter($allTables, fn($t) => !in_array($t['loai'], ['phong_vip', 'phong_rieng'])));

        // Lấy danh sách món ăn gọi thêm trong chi tiết nếu có
        $sqlExtraDishes = "
            SELECT cm.*, ma.ten AS ten_mon, ma.nhom_mon, ma.anh AS anh_mon, ma.mo_ta AS mota_mon
            FROM chitiet_mon cm
            JOIN mon_an ma ON cm.mon_id = ma.id
            WHERE cm.datban_id = :datban_id
            ORDER BY ma.nhom_mon ASC, ma.ten ASC
        ";
        $stmtExtra = $this->pdo->prepare($sqlExtraDishes);
        $stmtExtra->execute([':datban_id' => $id]);
        $extraDishes = $stmtExtra->fetchAll();

        // Lấy danh sách các món ăn trong Set Tiệc nếu khách có đặt Set
        $setDishes = [];
        if (!empty($booking['set_id'])) {
            $sqlSetDishes = "
                SELECT ma.*, sm.id AS set_mon_id
                FROM set_mon sm
                JOIN mon_an ma ON sm.mon_id = ma.id
                WHERE sm.set_id = :set_id
                ORDER BY ma.nhom_mon ASC, ma.ten ASC
            ";
            $stmtSet = $this->pdo->prepare($sqlSetDishes);
            $stmtSet->execute([':set_id' => $booking['set_id']]);
            $setDishes = $stmtSet->fetchAll();
        }

        // Tính các khoản tiền chi tiết
        $setPrice = (float)($booking['gia_set_luc_dat'] ?? 0);
        $vipFee   = (!empty($booking['loai_ban']) && $booking['loai_ban'] === 'phong_rieng') ? (float)($booking['phu_phi'] ?? 0) : 0;
        $totalExtraPrice = 0;
        foreach ($extraDishes as $ed) {
            $totalExtraPrice += ((float)$ed['don_gia'] * (int)$ed['so_luong']);
        }

        // Lấy các bàn đã bị đơn khác duyệt vào cùng ngày & ca (Occupied Table Map)
        $occupiedTableMap = [];
        try {
            $sqlOcc = "
                SELECT dbp.banphong_id, db.id AS booking_id
                FROM datban_banphong dbp
                JOIN dat_ban db ON dbp.datban_id = db.id
                WHERE db.ngay_dat = :ngay_dat AND db.ca = :ca AND db.trang_thai = 'da_duyet' AND db.id != :curr_id
                UNION
                SELECT db.banphong_id, db.id AS booking_id
                FROM dat_ban db
                WHERE db.ngay_dat = :ngay_dat AND db.ca = :ca AND db.trang_thai = 'da_duyet' AND db.banphong_id IS NOT NULL AND db.id != :curr_id
            ";
            $stmtOcc = $this->pdo->prepare($sqlOcc);
            $stmtOcc->execute([
                ':ngay_dat' => $booking['ngay_dat'],
                ':ca'       => $booking['ca'],
                ':curr_id'  => $id
            ]);
            foreach ($stmtOcc->fetchAll() as $row) {
                if (!empty($row['banphong_id'])) {
                    $occupiedTableMap[$row['banphong_id']] = $row['booking_id'];
                }
            }
        } catch (Exception $e) {
            $sqlOccFallback = "
                SELECT banphong_id, id AS booking_id
                FROM dat_ban
                WHERE ngay_dat = :ngay_dat AND ca = :ca AND trang_thai = 'da_duyet' AND id != :curr_id AND banphong_id IS NOT NULL
            ";
            $stmtOcc = $this->pdo->prepare($sqlOccFallback);
            $stmtOcc->execute([
                ':ngay_dat' => $booking['ngay_dat'],
                ':ca'       => $booking['ca'],
                ':curr_id'  => $id
            ]);
            foreach ($stmtOcc->fetchAll() as $row) {
                if (!empty($row['banphong_id'])) {
                    $occupiedTableMap[$row['banphong_id']] = $row['booking_id'];
                }
            }
        }

        // Kiểm tra xem vị trí hiện tại có bị xung đột không
        $conflictBooking = null;
        foreach ($assignedTableIds as $tId) {
            if (isset($occupiedTableMap[$tId])) {
                $conflictBooking = ['id' => $occupiedTableMap[$tId], 'banphong_id' => $tId];
                break;
            }
        }

        // Lấy lịch sử giao dịch thanh toán của đơn này
        $paymentModel = new PaymentModel();
        $payments = $paymentModel->getPaymentsByBookingId($id);
        $daTra = (float)($booking['so_tien_da_tra'] ?? 0);
        $conLai = max(0, (float)$booking['tong_tien'] - $daTra);

        $title      = "Chi tiết Đơn Đặt Bàn #$id - QHT Banquet";
        $activeMenu = 'dat-ban';
        $adminView  = 'bookings/detail';

        require_once PATH_VIEW . 'admin/layout.php';
    }

    // 4. Xử lý Cập nhật trạng thái đơn đặt bàn (Duyệt, Xếp bàn, Ghép bàn, Từ chối, Hoàn thành, Hủy)
    public function updateBookingStatus()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . BASE_URL . '?action=admin-dat-ban');
            exit;
        }

        $id        = (int)($_POST['id'] ?? 0);
        $newStatus = trim($_POST['trang_thai'] ?? '');
        $note      = trim($_POST['ghi_chu'] ?? '');
        $banOption = trim($_POST['ban_option'] ?? ''); // 'phong_vip' hoặc 'ghep_ban'

        $validStatuses = ['cho_duyet', 'da_duyet', 'tu_choi', 'hoan_thanh', 'huy'];
        if (!in_array($newStatus, $validStatuses)) {
            $_SESSION['error'] = 'Trạng thái cập nhật không hợp lệ.';
            header("Location: " . BASE_URL . "?action=admin-dat-ban-chi-tiet&id=$id");
            exit;
        }

        // Lấy thông tin đơn hiện tại
        $stmtCurr = $this->pdo->prepare("SELECT * FROM dat_ban WHERE id = :id LIMIT 1");
        $stmtCurr->execute([':id' => $id]);
        $booking = $stmtCurr->fetch();

        if (!$booking) {
            $_SESSION['error'] = 'Đơn đặt bàn không tồn tại.';
            header('Location: ' . BASE_URL . '?action=admin-dat-ban');
            exit;
        }

        // Thu thập danh sách bàn/phòng được chọn
        $selectedTableIds = [];
        $hasSubmittedTables = false;

        if ($banOption === 'phong_vip') {
            $hasSubmittedTables = true;
            if (!empty($_POST['banphong_vip_id'])) {
                $selectedTableIds = [(int)$_POST['banphong_vip_id']];
            }
        } elseif ($banOption === 'ghep_ban') {
            $hasSubmittedTables = true;
            if (!empty($_POST['ban_ids']) && is_array($_POST['ban_ids'])) {
                $selectedTableIds = array_map('intval', $_POST['ban_ids']);
                $selectedTableIds = array_values(array_filter($selectedTableIds, fn($v) => $v > 0));
            }
        } else {
            // Hỗ trợ fallback từ form đơn giản (nếu có)
            if (!empty($_POST['ban_ids']) && is_array($_POST['ban_ids'])) {
                $hasSubmittedTables = true;
                $selectedTableIds = array_map('intval', $_POST['ban_ids']);
                $selectedTableIds = array_values(array_filter($selectedTableIds, fn($v) => $v > 0));
            } elseif (isset($_POST['banphong_id'])) {
                $hasSubmittedTables = true;
                if (!empty($_POST['banphong_id'])) {
                    $selectedTableIds = [(int)$_POST['banphong_id']];
                }
            }
        }

        // Nếu không có submit bàn (ví dụ duyệt nhanh từ danh sách), lấy lại các bàn cũ
        if (!$hasSubmittedTables) {
            try {
                $stmtOldAssigned = $this->pdo->prepare("SELECT banphong_id FROM datban_banphong WHERE datban_id = :id");
                $stmtOldAssigned->execute([':id' => $id]);
                $selectedTableIds = $stmtOldAssigned->fetchAll(PDO::FETCH_COLUMN);
            } catch (Exception $e) {}
            if (empty($selectedTableIds) && !empty($booking['banphong_id'])) {
                $selectedTableIds = [(int)$booking['banphong_id']];
            }
        }

        // Nếu đơn đã hoàn thành / hủy / từ chối thì khóa không cho phép thay đổi bàn/phòng đã xếp
        $isLockedStatus = in_array($booking['trang_thai'], ['hoan_thanh', 'da_huy', 'tu_choi']);
        if ($isLockedStatus) {
            $hasSubmittedTables = false;
            $selectedTableIds = [];
            try {
                $stmtOldAssigned = $this->pdo->prepare("SELECT banphong_id FROM datban_banphong WHERE datban_id = :id");
                $stmtOldAssigned->execute([':id' => $id]);
                $selectedTableIds = $stmtOldAssigned->fetchAll(PDO::FETCH_COLUMN);
            } catch (Exception $e) {}
            if (empty($selectedTableIds) && !empty($booking['banphong_id'])) {
                $selectedTableIds = [(int)$booking['banphong_id']];
            }
        }

        // Chặn xếp bàn nếu tổng sức chứa nhỏ hơn số khách của đơn
        if (!$isLockedStatus && !empty($selectedTableIds) && ($hasSubmittedTables || $newStatus === 'da_duyet')) {
            $inCapPlaceholders = implode(',', array_fill(0, count($selectedTableIds), '?'));
            $stmtCap = $this->pdo->prepare("SELECT COALESCE(SUM(suc_chua), 0) FROM ban_phong WHERE id IN ($inCapPlaceholders)");
            $stmtCap->execute($selectedTableIds);
            $totalCapacity = (int)$stmtCap->fetchColumn();
            $soNguoi = (int)$booking['so_nguoi'];
            if ($totalCapacity < $soNguoi) {
                $_SESSION['error'] = "Không thể xếp bàn thiếu chỗ! Tổng sức chứa đã chọn là {$totalCapacity} người, nhưng đơn yêu cầu {$soNguoi} khách. Vui lòng ghép thêm bàn hoặc chọn phòng lớn hơn.";
                header("Location: " . BASE_URL . "?action=admin-dat-ban-chi-tiet&id=$id");
                exit;
            }
        }

        // Nếu chuyển sang "Đã duyệt" -> BẮT BUỘC phải xếp bàn cho khách!
        if ($newStatus === 'da_duyet') {
            if (empty($selectedTableIds)) {
                $_SESSION['error'] = 'Không thể duyệt đơn này! Bạn vui lòng chọn Phòng VIP hoặc tích chọn ít nhất 1 bàn sảnh (ghép bàn) cho khách trước khi Duyệt.';
                header("Location: " . BASE_URL . "?action=admin-dat-ban-chi-tiet&id=$id");
                exit;
            }

            // Kiểm tra chống trùng bàn/phòng vào cùng ngày và ca cho TẤT CẢ các bàn được chọn
            $inPlaceholders = implode(',', array_fill(0, count($selectedTableIds), '?'));
            $sqlConflict = "
                SELECT dbp.banphong_id, db.id AS booking_id, bp.ten AS ten_ban
                FROM datban_banphong dbp
                JOIN dat_ban db ON dbp.datban_id = db.id
                JOIN ban_phong bp ON dbp.banphong_id = bp.id
                WHERE dbp.banphong_id IN ($inPlaceholders)
                  AND db.ngay_dat = ?
                  AND db.ca = ?
                  AND db.trang_thai = 'da_duyet'
                  AND db.id != ?
                UNION
                SELECT db.banphong_id, db.id AS booking_id, bp.ten AS ten_ban
                FROM dat_ban db
                JOIN ban_phong bp ON db.banphong_id = bp.id
                WHERE db.banphong_id IN ($inPlaceholders)
                  AND db.ngay_dat = ?
                  AND db.ca = ?
                  AND db.trang_thai = 'da_duyet'
                  AND db.id != ?
                LIMIT 1
            ";
            $paramsConflict = array_merge(
                $selectedTableIds,
                [$booking['ngay_dat'], $booking['ca'], $id],
                $selectedTableIds,
                [$booking['ngay_dat'], $booking['ca'], $id]
            );
            $stmtConf = $this->pdo->prepare($sqlConflict);
            $stmtConf->execute($paramsConflict);
            $conflict = $stmtConf->fetch();

            if ($conflict) {
                $_SESSION['error'] = "Không thể duyệt đơn này! Bàn \"{$conflict['ten_ban']}\" đã có một đơn khác (#{$conflict['booking_id']}) được duyệt trong cùng ca và ngày.";
                header("Location: " . BASE_URL . "?action=admin-dat-ban-chi-tiet&id=$id");
                exit;
            }
        }

        // Tính lại tổng tiền nếu có phụ phí phòng VIP khi Admin xếp/đổi bàn
        $tongTien = (float)$booking['tong_tien'];
        if ($hasSubmittedTables) {
            // Lấy phụ phí cũ
            $oldFee = 0;
            try {
                $stmtOldFee = $this->pdo->prepare("
                    SELECT COALESCE(SUM(bp.phu_phi), 0) 
                    FROM datban_banphong dbp 
                    JOIN ban_phong bp ON dbp.banphong_id = bp.id 
                    WHERE dbp.datban_id = :id
                ");
                $stmtOldFee->execute([':id' => $id]);
                $oldFee = (float)$stmtOldFee->fetchColumn();
            } catch (Exception $e) {}
            if ($oldFee == 0 && !empty($booking['banphong_id'])) {
                $stmtOldSingle = $this->pdo->prepare("SELECT phu_phi FROM ban_phong WHERE id = :id");
                $stmtOldSingle->execute([':id' => $booking['banphong_id']]);
                $oldFee = (float)$stmtOldSingle->fetchColumn();
            }

            // Lấy phụ phí mới của các bàn/phòng được chọn
            $newFee = 0;
            if (!empty($selectedTableIds)) {
                $inNewPlaceholders = implode(',', array_fill(0, count($selectedTableIds), '?'));
                $stmtNewFee = $this->pdo->prepare("SELECT COALESCE(SUM(phu_phi), 0) FROM ban_phong WHERE id IN ($inNewPlaceholders)");
                $stmtNewFee->execute($selectedTableIds);
                $newFee = (float)$stmtNewFee->fetchColumn();
            }

            $tongTien = max(0, $tongTien - $oldFee + $newFee);
        }

        $primaryBanphongId = !empty($selectedTableIds) ? reset($selectedTableIds) : null;

        // Cập nhật trạng thái thanh toán & số tiền nếu có trong form
        $trangThaiThanhToan = trim($_POST['trang_thai_thanh_toan'] ?? '');
        $soTienDaTra = isset($_POST['so_tien_da_tra']) && $_POST['so_tien_da_tra'] !== '' ? max(0, (float)$_POST['so_tien_da_tra']) : null;
        $soTienDaCoc = isset($_POST['so_tien_da_coc']) && $_POST['so_tien_da_coc'] !== '' ? max(0, (float)$_POST['so_tien_da_coc']) : null;

        // Tự động tính số tiền theo trạng thái thanh toán (mặc định cọc 30%)
        if ($trangThaiThanhToan === 'da_thanh_toan') {
            if ($soTienDaTra === null || $soTienDaTra == 0) {
                $soTienDaTra = $tongTien;
            }
        } elseif ($trangThaiThanhToan === 'da_dat_coc') {
            $deposit30 = $tongTien > 0
                ? round($tongTien * 0.3)
                : 200000;
            if ($soTienDaCoc === null && (float)($booking['so_tien_da_coc'] ?? 0) <= 0) {
                $soTienDaCoc = $deposit30;
            }
            if ($soTienDaTra === null && (float)($booking['so_tien_da_tra'] ?? 0) <= 0) {
                $soTienDaTra = $deposit30;
            }
        } elseif ($trangThaiThanhToan === 'chua_thanh_toan') {
            if ($soTienDaTra === null) $soTienDaTra = 0;
            if ($soTienDaCoc === null) $soTienDaCoc = 0;
        }

        $fields = [
            ':banphong_id' => $primaryBanphongId,
            ':trang_thai'  => $newStatus,
            ':tong_tien'   => $tongTien,
            ':ghi_chu'     => $note,
            ':id'          => $id,
        ];

        $updateSet = "banphong_id = :banphong_id, trang_thai = :trang_thai, tong_tien = :tong_tien, ghi_chu = :ghi_chu";

        if (!empty($trangThaiThanhToan)) {
            $updateSet .= ", trang_thai_thanh_toan = :trang_thai_thanh_toan";
            $fields[':trang_thai_thanh_toan'] = $trangThaiThanhToan;
        }
        if ($soTienDaTra !== null) {
            $updateSet .= ", so_tien_da_tra = :so_tien_da_tra";
            $fields[':so_tien_da_tra'] = $soTienDaTra;
        }
        if ($soTienDaCoc !== null) {
            $updateSet .= ", so_tien_da_coc = :so_tien_da_coc";
            $fields[':so_tien_da_coc'] = $soTienDaCoc;
        }

        // Cập nhật bảng dat_ban
        $sqlUpdate = "UPDATE dat_ban SET $updateSet WHERE id = :id";
        $stmtUp = $this->pdo->prepare($sqlUpdate);
        $stmtUp->execute($fields);

        // Đồng bộ danh sách bàn ghép vào datban_banphong
        if ($hasSubmittedTables) {
            try {
                $this->pdo->prepare("DELETE FROM datban_banphong WHERE datban_id = :id")->execute([':id' => $id]);
                if (!empty($selectedTableIds)) {
                    $stmtIns = $this->pdo->prepare("INSERT INTO datban_banphong (datban_id, banphong_id) VALUES (:datban_id, :banphong_id)");
                    foreach ($selectedTableIds as $bid) {
                        $stmtIns->execute([':datban_id' => $id, ':banphong_id' => $bid]);
                    }
                }
            } catch (Exception $e) {}
        }

        $statusLabels = [
            'cho_duyet'   => 'Chờ duyệt',
            'da_duyet'    => 'Đã duyệt',
            'yeu_cau_huy' => 'Yêu cầu hủy',
            'tu_choi'     => 'Từ chối',
            'hoan_thanh'  => 'Hoàn thành',
            'huy'         => 'Đã hủy',
        ];

        $_SESSION['success'] = "Cập nhật đơn đặt bàn #$id sang trạng thái [{$statusLabels[$newStatus]}] thành công!";

        // Chuyển hướng
        $redirect = $_POST['redirect'] ?? 'list';
        if ($redirect === 'detail') {
            header("Location: " . BASE_URL . "?action=admin-dat-ban-chi-tiet&id=$id");
        } else {
            header('Location: ' . BASE_URL . '?action=admin-dat-ban');
        }
        exit;
    }

    /* ═══════════════════════════════════════════
       QUẢN LÝ THANH TOÁN & THU TIỀN (ADMIN)
    ═══════════════════════════════════════════ */

    // 5. Trang danh sách quản lý giao dịch thanh toán
    public function payments()
    {
        $status = trim($_GET['status'] ?? 'all');
        $method = trim($_GET['method'] ?? 'all');
        $search = trim($_GET['q'] ?? '');
        $date   = trim($_GET['date'] ?? '');

        $paymentModel = new PaymentModel();
        $filters = [
            'status' => $status,
            'method' => $method,
            'q'      => $search,
            'date'   => $date,
        ];

        $payments = $paymentModel->getAllPayments($filters);
        $stats    = $paymentModel->getPaymentStats();

        $title      = 'Quản Lý Giao Dịch Thanh Toán - QHT Banquet';
        $activeMenu = 'thanh-toan';
        $adminView  = 'payments/index';

        require_once PATH_VIEW . 'admin/layout.php';
    }

    // 6. Cập nhật trạng thái giao dịch thanh toán (Duyệt cọc, Xác nhận chuyển khoản...)
    public function updatePaymentStatus()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . BASE_URL . '?action=admin-thanh-toan');
            exit;
        }

        $id        = (int)($_POST['id'] ?? 0);
        $newStatus = trim($_POST['trang_thai'] ?? '');
        $adminNote = trim($_POST['ghi_chu_admin'] ?? '');
        $redirect  = $_POST['redirect'] ?? 'list';
        $bookingId = (int)($_POST['booking_id'] ?? 0);

        $validStatuses = ['cho_xac_nhan', 'thanh_cong', 'that_bai', 'da_huy'];
        if ($id <= 0 || !in_array($newStatus, $validStatuses)) {
            $_SESSION['error'] = 'Trạng thái giao dịch không hợp lệ.';
            header('Location: ' . BASE_URL . '?action=admin-thanh-toan');
            exit;
        }

        $paymentModel = new PaymentModel();
        $res = $paymentModel->updatePaymentStatus($id, $newStatus, $adminNote);

        if ($res) {
            $_SESSION['success'] = "Cập nhật trạng thái giao dịch #$id thành công!";
        } else {
            $_SESSION['error'] = 'Không thể cập nhật trạng thái giao dịch này.';
        }

        if ($redirect === 'detail' && $bookingId > 0) {
            header("Location: " . BASE_URL . "?action=admin-dat-ban-chi-tiet&id=$bookingId");
        } else {
            header('Location: ' . BASE_URL . '?action=admin-thanh-toan');
        }
        exit;
    }

    // 7. Admin thu tiền trực tiếp tại quầy / ghi nhận tiền cọc cho đơn đặt bàn
    public function adminRecordPayment()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . BASE_URL . '?action=admin-dat-ban');
            exit;
        }

        $bookingId = (int)($_POST['datban_id'] ?? 0);
        $amount    = (float)($_POST['so_tien'] ?? 0);
        $type      = trim($_POST['loai_thanh_toan'] ?? 'dat_coc');
        $method    = trim($_POST['phuong_thuc'] ?? 'tien_mat');
        $note      = trim($_POST['noi_dung'] ?? 'Thu ngân nhận tiền tại quầy');

        if ($bookingId <= 0 || $amount <= 0) {
            $_SESSION['error'] = 'Vui lòng nhập số tiền thu hợp lệ lớn hơn 0.';
            header("Location: " . BASE_URL . "?action=admin-dat-ban-chi-tiet&id=$bookingId");
            exit;
        }

        // Lấy thông tin đơn đặt bàn
        $stmtBooking = $this->pdo->prepare("SELECT * FROM dat_ban WHERE id = :id LIMIT 1");
        $stmtBooking->execute([':id' => $bookingId]);
        $booking = $stmtBooking->fetch();

        if (!$booking) {
            $_SESSION['error'] = 'Đơn đặt bàn không tồn tại.';
            header('Location: ' . BASE_URL . '?action=admin-dat-ban');
            exit;
        }

        $paymentModel = new PaymentModel();
        $maGiaoDich = $paymentModel->generateTransactionCode($bookingId);

        // Trạng thái thanh toán:
        // - Tiền mặt tại quầy (thu tiền trực tiếp tận tay): 'thanh_cong'
        // - Chuyển khoản / Cọc chờ khách nộp: 'cho_xac_nhan' để xuất hiện nút Duyệt, không tự ý biến thành Thành công ngay
        $status = ($method === 'tien_mat' && $type !== 'dat_coc') ? 'thanh_cong' : 'cho_xac_nhan';

        $res = $paymentModel->recordPayment([
            'datban_id'       => $bookingId,
            'nguoidung_id'    => $booking['nguoidung_id'],
            'ma_giao_dich'    => $maGiaoDich,
            'so_tien'         => $amount,
            'loai_thanh_toan' => $type,
            'phuong_thuc'     => $method,
            'trang_thai'      => $status,
            'noi_dung'        => $note,
            'ghi_chu_admin'   => 'Admin ' . ($_SESSION['user']['ho_ten'] ?? 'Quản trị viên') . ' ghi nhận (' . ($status === 'thanh_cong' ? 'Đã thu' : 'Chờ xác nhận') . ')',
        ]);

        if ($res) {
            if ($status === 'thanh_cong') {
                $_SESSION['success'] = "Đã thu thành công " . number_format($amount, 0, ',', '.') . " đ cho đơn #DB$bookingId! (Mã GD: $maGiaoDich)";
            } else {
                $_SESSION['success'] = "Đã tạo bản ghi thu " . number_format($amount, 0, ',', '.') . " đ ở trạng thái Chờ xác nhận. Vui lòng bấm [Duyệt] khi đã nhận được tiền!";
            }
        } else {
            $_SESSION['error'] = 'Lỗi ghi nhận khoản thu. Vui lòng thử lại.';
        }

        header("Location: " . BASE_URL . "?action=admin-dat-ban-chi-tiet&id=$bookingId");
        exit;
    }

    // 8. Thiết lập số tiền cọc yêu cầu cho khách hàng
    public function setDepositRequirement()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . BASE_URL . '?action=admin-dat-ban');
            exit;
        }

        $bookingId = (int)($_POST['datban_id'] ?? 0);
        $amount    = (float)($_POST['tien_coc'] ?? 0);

        if ($bookingId <= 0 || $amount < 0) {
            $_SESSION['error'] = 'Số tiền cọc không hợp lệ.';
            header("Location: " . BASE_URL . "?action=admin-dat-ban-chi-tiet&id=$bookingId");
            exit;
        }

        $paymentModel = new PaymentModel();
        $res = $paymentModel->setDepositRequirement($bookingId, $amount);

        if ($res) {
            $_SESSION['success'] = "Đã thiết lập mức tiền cọc yêu cầu: " . number_format($amount, 0, ',', '.') . " đ cho đơn #DB$bookingId! Khách hàng sẽ thấy mức cọc này khi thanh toán.";
        } else {
            $_SESSION['error'] = 'Không thể lưu mức tiền cọc.';
        }

        header("Location: " . BASE_URL . "?action=admin-dat-ban-chi-tiet&id=$bookingId");
        exit;
    }

    /**
     * Trang riêng trong Admin để thêm / chỉnh sửa món ăn cho đơn đặt bàn của khách
     */
    public function bookingOrderFood()
    {
        $bookingId = (int)($_GET['id'] ?? 0);
        if ($bookingId <= 0) {
            $_SESSION['error'] = 'Mã đơn đặt bàn không hợp lệ.';
            header('Location: ' . BASE_URL . '?action=admin-dat-ban');
            exit;
        }

        $bookingModel = new BookingModel();
        $booking = $bookingModel->getBookingDetail($bookingId);
        if (!$booking) {
            $_SESSION['error'] = "Không tìm thấy đơn đặt bàn #$bookingId.";
            header('Location: ' . BASE_URL . '?action=admin-dat-ban');
            exit;
        }

        if (in_array($booking['trang_thai'], ['da_huy', 'tu_choi'])) {
            $_SESSION['error'] = 'Đơn đặt bàn đã hủy hoặc từ chối, không thể thêm món.';
            header("Location: " . BASE_URL . "?action=admin-dat-ban-chi-tiet&id=$bookingId");
            exit;
        }

        $currentDishes = $bookingModel->getOrderDishes($bookingId);
        $currentDishesMap = [];
        foreach ($currentDishes as $cd) {
            $currentDishesMap[(int)$cd['mon_id']] = [
                'so_luong' => (int)$cd['so_luong'],
                'don_gia'  => (float)$cd['don_gia'],
                'ten_mon'  => $cd['ten_mon'],
            ];
        }

        $menuModel  = new MenuModel();
        $dishes     = $menuModel->getAllDishes();
        $categories = $menuModel->getCategories();

        $setTiecModel = new SetTiecModel();
        $sets         = $setTiecModel->getAll();

        $title      = 'Thêm Món Cho Đơn #DB' . str_pad($bookingId, 4, '0', STR_PAD_LEFT) . ' - QHT Banquet';
        $activeMenu = 'dat-ban';
        $adminView  = 'bookings/order_food';
        require_once PATH_VIEW . 'admin/layout.php';
    }

    /**
     * Lưu món ăn Admin thêm cho bàn khách và quay lại trang chi tiết đơn Admin
     */
    public function saveBookingOrderFood()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . BASE_URL . '?action=admin-dat-ban');
            exit;
        }

        $bookingId = (int)($_POST['booking_id'] ?? 0);
        if ($bookingId <= 0) {
            $_SESSION['error'] = 'Mã đơn đặt bàn không hợp lệ.';
            header('Location: ' . BASE_URL . '?action=admin-dat-ban');
            exit;
        }

        $bookingModel = new BookingModel();
        $booking = $bookingModel->getBookingDetail($bookingId);
        if (!$booking || in_array($booking['trang_thai'], ['da_huy', 'tu_choi'])) {
            $_SESSION['error'] = 'Đơn đặt bàn không hợp lệ hoặc đã bị hủy/từ chối.';
            header("Location: " . BASE_URL . "?action=admin-dat-ban-chi-tiet&id=$bookingId");
            exit;
        }

        $setId     = !empty($_POST['set_id']) ? (int)$_POST['set_id'] : null;
        $rawDishes = $_POST['dishes'] ?? [];
        $dishes    = [];
        if (is_array($rawDishes)) {
            foreach ($rawDishes as $monId => $qty) {
                $qty = (int)$qty;
                if ($qty > 0) {
                    $dishes[(int)$monId] = $qty;
                }
            }
        }

        $ghiChu = trim($_POST['ghi_chu'] ?? '');
        $res = $bookingModel->saveBookingDishes($bookingId, $dishes, $setId, $ghiChu);

        if ($res) {
            $_SESSION['success'] = "Đã cập nhật thực đơn (" . count($dishes) . " món lẻ) cho đơn #DB" . str_pad($bookingId, 4, '0', STR_PAD_LEFT) . "!";
        } else {
            $_SESSION['error'] = 'Không thể lưu danh sách món ăn. Vui lòng thử lại.';
        }

        header("Location: " . BASE_URL . "?action=admin-dat-ban-chi-tiet&id=$bookingId");
        exit;
    }

    /* ═══════════════════════════════════════════
     * QUẢN LÝ MÓN ĂN
     * ═══════════════════════════════════════════ */

    public function monAn()
    {
        $model   = new MenuModel();
        $monList = $model->getAllDishes();
        $nhomList = $model->getCategories();

        // Món đang edit (nếu có ?edit=id)
        $editMon = null;
        if (!empty($_GET['edit'])) {
            $editMon = $model->getById((int)$_GET['edit']);
        }

        $title      = 'Quản lý Món Ăn - QHT Banquet';
        $activeMenu = 'mon-an';
        $adminView  = 'mon_an';
        require_once PATH_VIEW . 'admin/layout.php';
    }

    public function monAnStore()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . BASE_URL . '?action=admin-mon-an'); exit;
        }

        $ten     = trim($_POST['ten'] ?? '');
        $nhom    = trim($_POST['nhom_mon'] ?? '');
        $gia     = (float)($_POST['gia'] ?? 0);
        $moTa    = trim($_POST['mo_ta'] ?? '');

        $errors = [];
        if (empty($ten))   $errors[] = 'Vui lòng nhập tên món.';
        if (empty($nhom))  $errors[] = 'Vui lòng chọn hoặc nhập nhóm món.';
        if ($gia <= 0)     $errors[] = 'Giá món phải lớn hơn 0.';

        if (!empty($errors)) {
            $_SESSION['error'] = implode('<br>', $errors);
            header('Location: ' . BASE_URL . '?action=admin-mon-an'); exit;
        }

        $model = new MenuModel();
        $model->create(['ten' => $ten, 'nhom_mon' => $nhom, 'gia' => $gia, 'mo_ta' => $moTa]);

        $_SESSION['success'] = "Đã thêm món \"$ten\" thành công!";
        header('Location: ' . BASE_URL . '?action=admin-mon-an'); exit;
    }

    public function monAnEdit()
    {
        $id = (int)($_GET['id'] ?? 0);
        header('Location: ' . BASE_URL . '?action=admin-mon-an&edit=' . $id);
        exit;
    }

    public function monAnUpdate()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . BASE_URL . '?action=admin-mon-an'); exit;
        }

        $id   = (int)($_POST['id'] ?? 0);
        $ten  = trim($_POST['ten'] ?? '');
        $nhom = trim($_POST['nhom_mon'] ?? '');
        $gia  = (float)($_POST['gia'] ?? 0);
        $moTa = trim($_POST['mo_ta'] ?? '');

        $errors = [];
        if ($id <= 0)      $errors[] = 'ID không hợp lệ.';
        if (empty($ten))   $errors[] = 'Vui lòng nhập tên món.';
        if (empty($nhom))  $errors[] = 'Vui lòng nhập nhóm món.';
        if ($gia <= 0)     $errors[] = 'Giá món phải lớn hơn 0.';

        if (!empty($errors)) {
            $_SESSION['error'] = implode('<br>', $errors);
            header('Location: ' . BASE_URL . '?action=admin-mon-an&edit=' . $id); exit;
        }

        $model = new MenuModel();
        $model->update($id, ['ten' => $ten, 'nhom_mon' => $nhom, 'gia' => $gia, 'mo_ta' => $moTa]);

        $_SESSION['success'] = "Đã cập nhật món \"$ten\" thành công!";
        header('Location: ' . BASE_URL . '?action=admin-mon-an'); exit;
    }

    public function monAnQuickPrice()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . BASE_URL . '?action=admin-mon-an'); exit;
        }

        $id  = (int)($_POST['id'] ?? 0);
        $gia = (float)($_POST['gia'] ?? 0);

        if ($id <= 0 || $gia <= 0) {
            $_SESSION['error'] = 'Giá món ăn phải lớn hơn 0.';
        } else {
            $stmt = $this->pdo->prepare("UPDATE mon_an SET gia = :gia WHERE id = :id");
            $stmt->execute([':gia' => $gia, ':id' => $id]);
            $_SESSION['success'] = "Cập nhật giá thành công: " . number_format($gia, 0, ',', '.') . "đ!";
        }
        header('Location: ' . BASE_URL . '?action=admin-mon-an'); exit;
    }

    public function monAnDelete()
    {
        $id = (int)($_GET['id'] ?? (int)($_POST['id'] ?? 0));
        if ($id <= 0) {
            $_SESSION['error'] = 'ID không hợp lệ.';
            header('Location: ' . BASE_URL . '?action=admin-mon-an'); exit;
        }

        $model = new MenuModel();
        $mon = $model->getById($id);
        if (!$mon) {
            $_SESSION['error'] = 'Món ăn không tồn tại.';
            header('Location: ' . BASE_URL . '?action=admin-mon-an'); exit;
        }

        if ($model->isInUse($id)) {
            $_SESSION['error'] = "Không thể xóa \"" . htmlspecialchars($mon['ten']) . "\" vì đang được dùng trong set tiệc hoặc đơn đặt.";
            header('Location: ' . BASE_URL . '?action=admin-mon-an'); exit;
        }

        $model->delete($id);
        $_SESSION['success'] = "Đã xóa món \"" . htmlspecialchars($mon['ten']) . "\" thành công!";
        header('Location: ' . BASE_URL . '?action=admin-mon-an'); exit;
    }

    /* ═══════════════════════════════════════════
     * SƠ ĐỒ BÀN & PHÒNG TRỰC QUAN (NHÌN TỔNG QUÁT)
     * ═══════════════════════════════════════════ */

    public function soDo()
    {
        // Tự động bổ sung thêm dữ liệu bàn & phòng mẫu hợp lý nếu hệ thống hiện có ít hơn 10 bàn/phòng
        $totalCount = (int)$this->pdo->query("SELECT COUNT(*) FROM ban_phong")->fetchColumn();
        if ($totalCount < 10) {
            $colInfo = $this->pdo->query("SHOW COLUMNS FROM ban_phong LIKE 'loai'")->fetch();
            $colType = $colInfo['Type'] ?? '';
            $loaiBan = str_contains($colType, "'ban_thuong'") ? 'ban_thuong' : 'ban';
            $loaiVip = str_contains($colType, "'phong_vip'") ? 'phong_vip' : 'phong_rieng';

            $sampleRooms = [
                ['Bàn A3', $loaiBan, 6, 0, 'Bàn gia đình cạnh cửa kính sảnh chính, ánh sáng tự nhiên.'],
                ['Bàn A4', $loaiBan, 6, 0, 'Bàn gia đình góc yên tĩnh, phù hợp nhóm nhỏ.'],
                ['Bàn B2', $loaiBan, 10, 0, 'Bàn lớn khu B trung tâm sảnh tiệc, gần sân khấu.'],
                ['Bàn B3', $loaiBan, 12, 0, 'Bàn đại gia đình khu B, không gian rộng rãi.'],
                ['Bàn Sân Vườn 1', $loaiBan, 8, 100000, 'Khu vườn ngoài trời thoáng đãng, đèn trang trí ấm áp.'],
                ['Bàn Sân Vườn 2', $loaiBan, 8, 100000, 'Khu vườn cạnh tiểu cảnh hồ cá, thích hợp tiệc tối.'],
                ['Phòng VIP Hoàng Gia', $loaiVip, 20, 700000, 'Phòng đại tiệc tầng 2 có màn chiếu, âm thanh & phục vụ riêng.'],
                ['Phòng VIP Ngọc Bích', $loaiVip, 24, 800000, 'Phòng tiệc phong cách cung đình cho công ty & gia tộc.'],
                ['Phòng VIP Kim Cương', $loaiVip, 30, 1000000, 'Phòng hội nghị & đại tiệc sang trọng nhất tầng 2.'],
            ];
            $stmtCheck = $this->pdo->prepare("SELECT COUNT(*) FROM ban_phong WHERE ten = :ten");
            $stmtIns   = $this->pdo->prepare("INSERT INTO ban_phong (ten, loai, suc_chua, phu_phi, mo_ta) VALUES (:ten, :loai, :suc_chua, :phu_phi, :mo_ta)");
            foreach ($sampleRooms as $rm) {
                $stmtCheck->execute([':ten' => $rm[0]]);
                if ((int)$stmtCheck->fetchColumn() === 0) {
                    $stmtIns->execute([
                        ':ten'      => $rm[0],
                        ':loai'     => $rm[1],
                        ':suc_chua' => $rm[2],
                        ':phu_phi'  => $rm[3],
                        ':mo_ta'    => $rm[4],
                    ]);
                }
            }
        }

        $selectedDate = trim($_GET['ngay'] ?? date('Y-m-d'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
            $selectedDate = date('Y-m-d');
        }
        $selectedCa = trim($_GET['ca'] ?? 'all'); // 'all' | 'trua' | 'toi'
        if (!in_array($selectedCa, ['all', 'trua', 'toi'])) {
            $selectedCa = 'all';
        }

        $banPhongList = $this->pdo->query("SELECT * FROM ban_phong ORDER BY loai ASC, suc_chua ASC, id ASC")->fetchAll();

        $caCondition = $selectedCa !== 'all' ? " AND db.ca = :ca " : "";
        $params = [':ngay' => $selectedDate];
        if ($selectedCa !== 'all') {
            $params[':ca'] = $selectedCa;
        }

        $sqlActive = "
            SELECT db.id AS booking_id, dbp.banphong_id, db.ngay_dat, db.ca,
                   db.so_nguoi, db.trang_thai, db.trang_thai_thanh_toan, nd.ho_ten, nd.so_dien_thoai
            FROM dat_ban db
            JOIN datban_banphong dbp ON db.id = dbp.datban_id
            JOIN nguoidung nd ON db.nguoidung_id = nd.id
            WHERE db.trang_thai IN ('da_duyet','cho_duyet','yeu_cau_huy')
              AND db.ngay_dat = :ngay
              $caCondition
            UNION
            SELECT db.id AS booking_id, db.banphong_id, db.ngay_dat, db.ca,
                   db.so_nguoi, db.trang_thai, db.trang_thai_thanh_toan, nd.ho_ten, nd.so_dien_thoai
            FROM dat_ban db
            JOIN nguoidung nd ON db.nguoidung_id = nd.id
            WHERE db.trang_thai IN ('da_duyet','cho_duyet','yeu_cau_huy')
              AND db.banphong_id IS NOT NULL
              AND db.ngay_dat = :ngay
              $caCondition
            ORDER BY ca ASC, booking_id ASC
        ";

        $activeBookings = [];
        try {
            $stmt = $this->pdo->prepare($sqlActive);
            $stmt->execute($params);
            $activeBookings = $stmt->fetchAll();
        } catch (Exception $e) {
            $sqlFallback = "
                SELECT db.id AS booking_id, db.banphong_id, db.ngay_dat, db.ca,
                       db.so_nguoi, db.trang_thai, db.trang_thai_thanh_toan, nd.ho_ten, nd.so_dien_thoai
                FROM dat_ban db
                JOIN nguoidung nd ON db.nguoidung_id = nd.id
                WHERE db.trang_thai IN ('da_duyet','cho_duyet','yeu_cau_huy')
                  AND db.banphong_id IS NOT NULL
                  AND db.ngay_dat = :ngay
                  $caCondition
                ORDER BY db.ca ASC, db.id ASC
            ";
            $stmt = $this->pdo->prepare($sqlFallback);
            $stmt->execute($params);
            $activeBookings = $stmt->fetchAll();
        }

        $bookingsByTable = [];
        foreach ($activeBookings as $ab) {
            $bookingsByTable[$ab['banphong_id']][] = $ab;
        }

        $title      = 'Sơ Đồ Bàn & Phòng - QHT Banquet';
        $activeMenu = 'so-do';
        $adminView  = 'so_do';
        require_once PATH_VIEW . 'admin/layout.php';
    }

    /* ═══════════════════════════════════════════
     * QUẢN LÝ BÀN & PHÒNG
     * ═══════════════════════════════════════════ */

    // Danh sách + form thêm mới
    public function banPhong()
    {
        $banPhongList = $this->pdo->query("SELECT * FROM ban_phong ORDER BY loai DESC, suc_chua ASC, id ASC")->fetchAll();

        // Lấy các đơn đang hoạt động (từ hôm nay trở đi) gắn với từng bàn/phòng (bao gồm cả ghép bàn)
        $sqlActive = "
            SELECT db.id AS booking_id, dbp.banphong_id, db.ngay_dat, db.ca,
                   db.so_nguoi, db.trang_thai, nd.ho_ten, nd.so_dien_thoai
            FROM dat_ban db
            JOIN datban_banphong dbp ON db.id = dbp.datban_id
            JOIN nguoidung nd ON db.nguoidung_id = nd.id
            WHERE db.trang_thai IN ('da_duyet','cho_duyet','yeu_cau_huy')
              AND db.ngay_dat >= CURDATE()
            UNION
            SELECT db.id AS booking_id, db.banphong_id, db.ngay_dat, db.ca,
                   db.so_nguoi, db.trang_thai, nd.ho_ten, nd.so_dien_thoai
            FROM dat_ban db
            JOIN nguoidung nd ON db.nguoidung_id = nd.id
            WHERE db.trang_thai IN ('da_duyet','cho_duyet','yeu_cau_huy')
              AND db.banphong_id IS NOT NULL
              AND db.ngay_dat >= CURDATE()
            ORDER BY ngay_dat ASC, ca ASC
        ";
        $activeBookings = [];
        try {
            $activeBookings = $this->pdo->query($sqlActive)->fetchAll();
        } catch (Exception $e) {
            $sqlFallback = "
                SELECT db.id AS booking_id, db.banphong_id, db.ngay_dat, db.ca,
                       db.so_nguoi, db.trang_thai, nd.ho_ten, nd.so_dien_thoai
                FROM dat_ban db
                JOIN nguoidung nd ON db.nguoidung_id = nd.id
                WHERE db.trang_thai IN ('da_duyet','cho_duyet','yeu_cau_huy')
                  AND db.banphong_id IS NOT NULL
                  AND db.ngay_dat >= CURDATE()
                ORDER BY db.ngay_dat ASC, db.ca ASC
            ";
            $activeBookings = $this->pdo->query($sqlFallback)->fetchAll();
        }

        // Nhóm theo banphong_id để dễ tra cứu trong view
        $bookingsByTable = [];
        foreach ($activeBookings as $ab) {
            $bookingsByTable[$ab['banphong_id']][] = $ab;
        }

        $title      = 'Quản lý Bàn & Phòng - QHT Banquet';
        $activeMenu = 'ban-phong';
        $adminView  = 'ban_phong';

        require_once PATH_VIEW . 'admin/layout.php';
    }

    // Lưu bàn/phòng mới
    public function banPhongStore()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . BASE_URL . '?action=admin-ban-phong');
            exit;
        }

        $ten      = trim($_POST['ten'] ?? '');
        $loai     = $_POST['loai'] ?? 'ban_thuong';
        $sucChua  = (int)($_POST['suc_chua'] ?? 0);
        $phuPhi   = (float)($_POST['phu_phi'] ?? 0);
        $moTa     = trim($_POST['mo_ta'] ?? '');

        // Validate
        $errors = [];
        if (empty($ten)) {
            $errors[] = 'Vui lòng nhập tên bàn/phòng.';
        }
        if (!in_array($loai, ['ban_thuong', 'phong_vip'])) {
            $errors[] = 'Loại không hợp lệ.';
        }
        if ($sucChua <= 0) {
            $errors[] = 'Sức chứa phải lớn hơn 0.';
        }
        if ($phuPhi < 0) {
            $errors[] = 'Phụ phí không được âm.';
        }

        if (!empty($errors)) {
            $_SESSION['error'] = implode('<br>', $errors);
            header('Location: ' . BASE_URL . '?action=admin-ban-phong');
            exit;
        }

        $stmt = $this->pdo->prepare("INSERT INTO ban_phong (ten, loai, suc_chua, phu_phi, mo_ta) VALUES (:ten, :loai, :suc_chua, :phu_phi, :mo_ta)");
        $stmt->execute([
            ':ten'      => $ten,
            ':loai'     => $loai,
            ':suc_chua' => $sucChua,
            ':phu_phi'  => $phuPhi,
            ':mo_ta'    => $moTa ?: null,
        ]);

        $loaiLabel = $loai === 'phong_vip' ? 'Phòng VIP' : 'Bàn thường';
        $_SESSION['success'] = "Đã thêm {$loaiLabel} \"$ten\" thành công!";
        header('Location: ' . BASE_URL . '?action=admin-ban-phong');
        exit;
    }

    // Xóa bàn/phòng
    public function banPhongDelete()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . BASE_URL . '?action=admin-ban-phong');
            exit;
        }

        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            $_SESSION['error'] = 'ID không hợp lệ.';
            header('Location: ' . BASE_URL . '?action=admin-ban-phong');
            exit;
        }

        // Kiểm tra xem bàn/phòng này có đơn đặt đang hoạt động không (kể cả trong các đơn ghép bàn)
        $countActive = 0;
        try {
            $stmtCheck = $this->pdo->prepare("
                SELECT COUNT(*) FROM (
                    SELECT datban_id FROM datban_banphong WHERE banphong_id = :id1
                    UNION
                    SELECT id FROM dat_ban WHERE banphong_id = :id2
                ) active_ids
                JOIN dat_ban db ON active_ids.datban_id = db.id
                WHERE db.trang_thai IN ('cho_duyet','da_duyet','yeu_cau_huy')
            ");
            $stmtCheck->execute([':id1' => $id, ':id2' => $id]);
            $countActive = (int)$stmtCheck->fetchColumn();
        } catch (Exception $e) {
            $stmtCheckFallback = $this->pdo->prepare("
                SELECT COUNT(*) FROM dat_ban
                WHERE banphong_id = :id
                  AND trang_thai IN ('cho_duyet','da_duyet','yeu_cau_huy')
            ");
            $stmtCheckFallback->execute([':id' => $id]);
            $countActive = (int)$stmtCheckFallback->fetchColumn();
        }

        if ($countActive > 0) {
            $_SESSION['error'] = "Không thể xóa vì bàn/phòng này đang có $countActive đơn đặt đang hoạt động.";
            header('Location: ' . BASE_URL . '?action=admin-ban-phong');
            exit;
        }

        // Lấy tên trước khi xóa
        $stmtName = $this->pdo->prepare("SELECT ten FROM ban_phong WHERE id = :id");
        $stmtName->execute([':id' => $id]);
        $row = $stmtName->fetch();

        if (!$row) {
            $_SESSION['error'] = 'Bàn/Phòng không tồn tại.';
            header('Location: ' . BASE_URL . '?action=admin-ban-phong');
            exit;
        }

        $stmtDel = $this->pdo->prepare("DELETE FROM ban_phong WHERE id = :id");
        $stmtDel->execute([':id' => $id]);

        $_SESSION['success'] = "Đã xóa \"" . htmlspecialchars($row['ten']) . "\" khỏi hệ thống.";
        header('Location: ' . BASE_URL . '?action=admin-ban-phong');
        exit;
    }

    /* ═══════════════════════════════════════════
     * QUẢN LÝ ĐÁNH GIÁ & BÌNH LUẬN
     * ═══════════════════════════════════════════ */

    public function reviews()
    {
        $this->checkAdminAuth();
        $reviewModel = new ReviewModel();
        $reviews     = $reviewModel->getAllForAdmin();
        $stats       = $reviewModel->getStats();

        $title      = 'Quản lý Đánh Giá & Bình Luận - QHT Banquet';
        $activeMenu = 'danh-gia';
        $adminView  = 'reviews';
        require_once PATH_VIEW . 'admin/layout.php';
    }

    public function deleteReview()
    {
        $this->checkAdminAuth();
        $id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

        if ($id <= 0) {
            $_SESSION['error'] = 'Mã đánh giá không hợp lệ.';
            header('Location: ' . BASE_URL . '?action=admin-danh-gia');
            exit;
        }

        $reviewModel = new ReviewModel();
        $reviewModel->deleteReview($id, null);

        $_SESSION['success'] = "Đã xóa đánh giá #$id thành công.";
        header('Location: ' . BASE_URL . '?action=admin-danh-gia');
        exit;
    }
}