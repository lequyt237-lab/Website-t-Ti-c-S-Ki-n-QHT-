<?php

class ChatModel extends BaseModel
{
    /**
     * Lấy toàn bộ Set Tiệc kèm danh sách món ăn bên trong
     */
    public function getSetTiecWithDishes()
    {
        $sets = $this->pdo->query("
            SELECT id, ten, gia, so_nguoi_phu_hop, mo_ta
            FROM set_tiec
            ORDER BY so_nguoi_phu_hop ASC, gia ASC
        ")->fetchAll();

        $stmtDishes = $this->pdo->prepare("
            SELECT ma.id, ma.ten, ma.nhom_mon, ma.gia
            FROM set_mon sm
            JOIN mon_an ma ON ma.id = sm.mon_id
            WHERE sm.set_id = :set_id
            ORDER BY ma.nhom_mon ASC, ma.ten ASC
        ");

        foreach ($sets as &$set) {
            $stmtDishes->execute([':set_id' => $set['id']]);
            $set['mon_an'] = $stmtDishes->fetchAll();
        }
        unset($set);

        return $sets;
    }

    /**
     * Lấy toàn bộ thực đơn món ăn lẻ
     */
    public function getAllDishes()
    {
        return $this->pdo->query("
            SELECT id, ten, nhom_mon, gia, mo_ta
            FROM mon_an
            ORDER BY nhom_mon ASC, gia ASC
        ")->fetchAll();
    }

    /**
     * Lấy danh sách bàn & phòng VIP
     */
    public function getAllRoomsAndTables()
    {
        return $this->pdo->query("
            SELECT id, ten, loai, suc_chua, phu_phi, mo_ta
            FROM ban_phong
            ORDER BY loai DESC, suc_chua ASC
        ")->fetchAll();
    }

    /**
     * Lấy danh sách loại dịp tiệc
     */
    public function getAllOccasions()
    {
        return $this->pdo->query("
            SELECT id, ten, mo_ta
            FROM loai_dip
            ORDER BY id ASC
        ")->fetchAll();
    }

    /**
     * Lấy thống kê đánh giá thực tế
     */
    public function getReviewSummary()
    {
        try {
            $row = $this->pdo->query("
                SELECT COUNT(*) AS total, COALESCE(AVG(so_sao), 5.0) AS avg_stars
                FROM danh_gia
            ")->fetch();
            return [
                'total'     => (int)($row['total'] ?? 0),
                'avg_stars' => round((float)($row['avg_stars'] ?? 5.0), 1),
            ];
        } catch (Throwable $e) {
            return ['total' => 0, 'avg_stars' => 5.0];
        }
    }

    /**
     * Lấy đơn đặt bàn gần nhất của khách hàng đang đăng nhập
     */
    public function getUserRecentBookings($userId, $limit = 5)
    {
        $limit = max(1, (int)$limit);
        $sql = "
            SELECT db.id, db.ngay_dat, db.ca, db.so_nguoi, db.tong_tien, db.trang_thai,
                   db.trang_thai_thanh_toan, db.so_tien_da_tra, db.so_tien_da_coc,
                   bp.ten AS ten_ban, st.ten AS ten_set, ld.ten AS ten_dip
            FROM dat_ban db
            LEFT JOIN ban_phong bp ON db.banphong_id = bp.id
            LEFT JOIN set_tiec st ON db.set_id = st.id
            LEFT JOIN loai_dip ld ON db.loaidip_id = ld.id
            WHERE db.nguoidung_id = :user_id
            ORDER BY db.id DESC
            LIMIT {$limit}
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':user_id' => $userId]);
        return $stmt->fetchAll();
    }

    /**
     * Kiểm tra các bàn còn trống vào một ngày & ca cụ thể (nếu khách hỏi trống bàn)
     */
    public function getAvailableTables($ngayDat, $ca)
    {
        $sql = "
            SELECT id, ten, loai, suc_chua, phu_phi
            FROM ban_phong
            WHERE id NOT IN (
                SELECT banphong_id FROM dat_ban
                WHERE banphong_id IS NOT NULL
                  AND ngay_dat = :ngay_dat1
                  AND ca = :ca1
                  AND trang_thai NOT IN ('da_huy', 'huy', 'tu_choi')
            )
            AND id NOT IN (
                SELECT dbp.banphong_id
                FROM datban_banphong dbp
                JOIN dat_ban db ON db.id = dbp.datban_id
                WHERE db.ngay_dat = :ngay_dat2
                  AND db.ca = :ca2
                  AND db.trang_thai NOT IN ('da_huy', 'huy', 'tu_choi')
            )
            ORDER BY loai DESC, suc_chua ASC
        ";
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                ':ngay_dat1' => $ngayDat,
                ':ca1'       => $ca,
                ':ngay_dat2' => $ngayDat,
                ':ca2'       => $ca,
            ]);
            return $stmt->fetchAll();
        } catch (Throwable $e) {
            // Fallback nếu chưa có bảng datban_banphong
            $stmt = $this->pdo->prepare("
                SELECT id, ten, loai, suc_chua, phu_phi
                FROM ban_phong
                WHERE id NOT IN (
                    SELECT banphong_id FROM dat_ban
                    WHERE banphong_id IS NOT NULL
                      AND ngay_dat = :ngay_dat
                      AND ca = :ca
                      AND trang_thai NOT IN ('da_huy', 'huy', 'tu_choi')
                )
                ORDER BY loai DESC, suc_chua ASC
            ");
            $stmt->execute([':ngay_dat' => $ngayDat, ':ca' => $ca]);
            return $stmt->fetchAll();
        }
    }
}
