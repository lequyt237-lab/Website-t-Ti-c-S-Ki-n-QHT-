<?php

class ChatController
{
    private $chatModel;

    public function __construct()
    {
        $this->chatModel = new ChatModel();
    }

    /**
     * Trả về lịch sử chat lưu trong session để giữ hội thoại xuyên suốt khi chuyển trang
     */
    public function history()
    {
        header('Content-Type: application/json; charset=utf-8');
        $history = $_SESSION['ai_chat_history'] ?? [];
        $isLoggedIn = isset($_SESSION['user']);

        echo json_encode([
            'success'     => true,
            'messages'    => $history,
            'suggestions' => $this->getDefaultSuggestions($isLoggedIn),
            'ai_mode'     => $this->hasGeminiKey() ? 'gemini' : 'smart_db',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * Xóa lịch sử hội thoại hiện tại
     */
    public function clear()
    {
        header('Content-Type: application/json; charset=utf-8');
        unset($_SESSION['ai_chat_history'], $_SESSION['ai_chat_context']);
        $isLoggedIn = isset($_SESSION['user']);

        echo json_encode([
            'success'     => true,
            'suggestions' => $this->getDefaultSuggestions($isLoggedIn),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * Xử lý tin nhắn chat gửi lên từ khách hàng
     */
    public function send()
    {
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['success' => false, 'message' => 'Phương thức không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $rawInput = file_get_contents('php://input');
        $json = json_decode($rawInput, true);
        $message = trim($json['message'] ?? $_POST['message'] ?? '');

        if ($message === '') {
            echo json_encode(['success' => false, 'message' => 'Vui lòng nhập nội dung câu hỏi.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if (mb_strlen($message, 'UTF-8') > 800) {
            $message = mb_substr($message, 0, 800, 'UTF-8');
        }

        if (!isset($_SESSION['ai_chat_history']) || !is_array($_SESSION['ai_chat_history'])) {
            $_SESSION['ai_chat_history'] = [];
        }
        if (!isset($_SESSION['ai_chat_context']) || !is_array($_SESSION['ai_chat_context'])) {
            $_SESSION['ai_chat_context'] = [];
        }

        $data = $this->loadLiveRestaurantData();
        $mode = 'smart_db';
        $replyText = '';
        $cards = [];
        $suggestions = [];

        // Thử gọi Google Gemini API nếu đã cấu hình Key
        if ($this->hasGeminiKey()) {
            $geminiReply = $this->callGeminiApi($message, $_SESSION['ai_chat_history'], $data);
            if ($geminiReply !== null && trim($geminiReply) !== '') {
                $mode = 'gemini';
                $replyText = trim($geminiReply);
                $localHint = $this->generateSmartLocalResponse($message, $data);
                $cards = $localHint['cards'] ?? [];
                $suggestions = $localHint['suggestions'] ?? $this->getDefaultSuggestions($data['is_logged_in']);
            }
        }

        // Nếu chưa cấu hình Gemini Key hoặc API lỗi -> dùng AI nội bộ đọc trực tiếp CSDL
        if ($replyText === '') {
            $localResult = $this->generateSmartLocalResponse($message, $data);
            $replyText   = $localResult['reply'];
            $cards       = $localResult['cards'] ?? [];
            $suggestions = $localResult['suggestions'] ?? $this->getDefaultSuggestions($data['is_logged_in']);
        }

        $now = date('H:i');
        $_SESSION['ai_chat_history'][] = [
            'role' => 'user',
            'text' => $message,
            'time' => $now,
        ];
        $_SESSION['ai_chat_history'][] = [
            'role'  => 'assistant',
            'text'  => $replyText,
            'cards' => $cards,
            'time'  => $now,
        ];

        // Giới hạn tối đa 24 tin nhắn gần nhất trong session
        if (count($_SESSION['ai_chat_history']) > 24) {
            $_SESSION['ai_chat_history'] = array_slice($_SESSION['ai_chat_history'], -24);
        }

        echo json_encode([
            'success'     => true,
            'reply'       => $replyText,
            'cards'       => $cards,
            'suggestions' => $suggestions,
            'time'        => $now,
            'mode'        => $mode,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    private function hasGeminiKey(): bool
    {
        return defined('GEMINI_API_KEY') && trim((string)GEMINI_API_KEY) !== '';
    }

    private function getDefaultSuggestions(bool $isLoggedIn): array
    {
        $list = [
            'Tư vấn set tiệc 10 người',
            'Xem thực đơn món nổi bật',
            'Phòng VIP & phụ phí',
            'Chính sách đặt cọc 30%',
        ];
        if ($isLoggedIn) {
            array_unshift($list, 'Kiểm tra đơn đặt bàn của tôi');
        }
        return array_slice($list, 0, 4);
    }

    private function loadLiveRestaurantData(): array
    {
        $isLoggedIn = isset($_SESSION['user']);
        $user = $_SESSION['user'] ?? null;
        $userBookings = [];
        if ($isLoggedIn && !empty($user['id'])) {
            $userBookings = $this->chatModel->getUserRecentBookings($user['id'], 5);
        }

        return [
            'sets'          => $this->chatModel->getSetTiecWithDishes(),
            'dishes'        => $this->chatModel->getAllDishes(),
            'rooms'         => $this->chatModel->getAllRoomsAndTables(),
            'occasions'     => $this->chatModel->getAllOccasions(),
            'review_stats'  => $this->chatModel->getReviewSummary(),
            'is_logged_in'  => $isLoggedIn,
            'user'          => $user,
            'user_bookings' => $userBookings,
        ];
    }

    /**
     * Gọi Google Gemini API kèm System Instruction chứa toàn bộ dữ liệu thực tế từ MySQL
     */
    private function callGeminiApi(string $userMessage, array $history, array $data): ?string
    {
        if (!function_exists('curl_init')) {
            return null;
        }

        $systemPrompt = $this->buildGeminiSystemInstruction($data);
        $contents = [];

        // Đưa tối đa 10 tin nhắn gần nhất làm ngữ cảnh
        $recentHistory = array_slice($history, -10);
        foreach ($recentHistory as $item) {
            $role = ($item['role'] ?? 'user') === 'assistant' ? 'model' : 'user';
            $text = trim((string)($item['text'] ?? ''));
            if ($text !== '') {
                $contents[] = [
                    'role'  => $role,
                    'parts' => [['text' => $text]],
                ];
            }
        }
        $contents[] = [
            'role'  => 'user',
            'parts' => [['text' => $userMessage]],
        ];

        $model = defined('GEMINI_MODEL') && GEMINI_MODEL ? GEMINI_MODEL : 'gemini-2.5-flash';
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . urlencode($model) . ':generateContent?key=' . urlencode(GEMINI_API_KEY);

        $payload = [
            'system_instruction' => [
                'parts' => [['text' => $systemPrompt]],
            ],
            'contents' => $contents,
            'generationConfig' => [
                'temperature'     => 0.65,
                'maxOutputTokens' => 700,
            ],
        ];

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false || $httpCode < 200 || $httpCode >= 300) {
            return null;
        }

        $decoded = json_decode($response, true);
        return $decoded['candidates'][0]['content']['parts'][0]['text'] ?? null;
    }

    private function buildGeminiSystemInstruction(array $data): string
    {
        $lines = [];
        $lines[] = "Bạn là Trợ lý AI chính thức của nhà hàng tiệc gia đình QHT Banquet.";
        $lines[] = "Phong cách trả lời: thân thiện, lịch sự, chuyên nghiệp bằng tiếng Việt, ngắn gọn rõ ràng, dùng gạch đầu dòng và **in đậm** giá tiền/tên món khi cần.";
        $lines[] = "CHỈ tư vấn dựa trên dữ liệu thực tế của nhà hàng bên dưới, KHÔNG bịa đặt món ăn, giá tiền hoặc phòng không có trong danh sách.";
        $lines[] = "";
        $lines[] = "=== THÔNG TIN CHUNG ===";
        $lines[] = "- Tên nhà hàng: QHT Banquet (Đặt Tiệc Gia Đình & Sự Kiện)";
        $lines[] = "- Địa chỉ: 123 Đường ABC, Quận 1, TP.HCM | Hotline: 0123 456 789 | Email: info@qhtbanquet.vn";
        $lines[] = "- Giờ mở cửa: 10:00 – 22:00 hàng ngày (2 ca chính: Ca Trưa 10:30–14:00 và Ca Tối 17:00–21:30).";
        $lines[] = "- Chính sách thanh toán: Yêu cầu đặt cọc 30% tổng giá trị đơn sau khi đặt bàn. Hỗ trợ thanh toán online qua VNPay Sandbox hoặc Chuyển khoản/Tiền mặt. Có xuất hóa đơn điện tử.";
        $lines[] = "- Đặt thêm món: Khách có thể chọn Set Tiệc và gọi thêm món lẻ + số lượng ngay trên trang Chi tiết Set Tiệc để đặt bàn luôn.";
        $lines[] = "- Điểm đánh giá thực tế: {$data['review_stats']['avg_stars']}/5 sao ({$data['review_stats']['total']} lượt nhận xét).";
        $lines[] = "";

        $lines[] = "=== DANH SÁCH SET TIỆC ===";
        foreach ($data['sets'] as $s) {
            $dishNames = array_map(fn($d) => $d['ten'], $s['mon_an'] ?? []);
            $dishStr = !empty($dishNames) ? (' | Món gồm: ' . implode(', ', $dishNames)) : '';
            $lines[] = "- [ID {$s['id']}] {$s['ten']} | Giá: " . number_format((float)$s['gia'], 0, ',', '.') . "đ | Phù hợp: {$s['so_nguoi_phu_hop']} người{$dishStr}";
        }
        $lines[] = "";

        $lines[] = "=== THỰC ĐƠN MÓN LẺ ===";
        foreach ($data['dishes'] as $d) {
            $lines[] = "- {$d['ten']} ({$d['nhom_mon']}): " . number_format((float)$d['gia'], 0, ',', '.') . "đ — {$d['mo_ta']}";
        }
        $lines[] = "";

        $lines[] = "=== BÀN & PHÒNG VIP ===";
        foreach ($data['rooms'] as $r) {
            $loai = $r['loai'] === 'phong_rieng' ? 'Phòng Riêng VIP' : 'Bàn Sảnh/Vườn';
            $phuPhi = (float)$r['phu_phi'] > 0 ? number_format((float)$r['phu_phi'], 0, ',', '.') . 'đ' : 'Miễn phí';
            $lines[] = "- {$r['ten']} ({$loai}) | Sức chứa: {$r['suc_chua']} người | Phụ phí: {$phuPhi} | {$r['mo_ta']}";
        }
        $lines[] = "- Lưu ý: Nếu đoàn đông hơn sức chứa 1 bàn, nhà hàng hỗ trợ ghép nhiều bàn linh hoạt khi Admin duyệt đơn.";
        $lines[] = "";

        $lines[] = "=== CÁC LOẠI DỊP TIỆC ===";
        foreach ($data['occasions'] as $o) {
            $lines[] = "- {$o['ten']}: {$o['mo_ta']}";
        }

        if ($data['is_logged_in'] && !empty($data['user'])) {
            $lines[] = "";
            $lines[] = "=== THÔNG TIN KHÁCH HÀNG HIỆN TẠI ===";
            $lines[] = "- Họ tên: {$data['user']['ho_ten']}";
            if (!empty($data['user_bookings'])) {
                $lines[] = "- Đơn đặt bàn gần nhất:";
                foreach ($data['user_bookings'] as $b) {
                    $lines[] = "  + Đơn #{$b['id']}: Ngày {$b['ngay_dat']} ({$b['ca']}), {$b['so_nguoi']} khách, tổng " . number_format((float)$b['tong_tien'], 0, ',', '.') . "đ, trạng thái đơn: {$b['trang_thai']}, thanh toán: {$b['trang_thai_thanh_toan']}.";
                }
            } else {
                $lines[] = "- Khách chưa có đơn đặt bàn nào.";
            }
        }

        return implode("\n", $lines);
    }

    /**
     * Engine AI nội bộ thông minh: Phân tích ý định tiếng Việt có dấu & không dấu, truy vấn trực tiếp CSDL
     */
    private function generateSmartLocalResponse(string $rawMsg, array $data): array
    {
        $norm = $this->normalizeText($rawMsg);
        $cards = [];
        $suggestions = [];

        // Trích xuất thông tin ngữ cảnh từ câu hỏi (số người, ngân sách, ngày, ca)
        $guestCount = $this->extractGuestCount($norm);
        if ($guestCount !== null) {
            $_SESSION['ai_chat_context']['so_nguoi'] = $guestCount;
        }
        $budget = $this->extractBudget($norm);
        $dateInfo = $this->extractDateAndShift($norm);
        $matchedOccasion = $this->matchOccasion($norm, $data['occasions']);
        if ($matchedOccasion) {
            $_SESSION['ai_chat_context']['dip'] = $matchedOccasion['ten'];
        }

        // 1. Kiểm tra bàn trống theo ngày / ca cụ thể
        if ($dateInfo['date'] !== null || $this->hasAny($norm, ['con ban', 'trong ban', 'con phong', 'trong phong', 'kiem tra ban', 'lich trong'])) {
            return $this->handleAvailabilityIntent($dateInfo, $guestCount, $data);
        }

        // 2. Kiểm tra đơn đặt bàn của khách hàng
        if ($this->hasAny($norm, ['don cua toi', 'lich su', 'don dat ban', 'kiem tra don', 'trang thai don', 'dat ban cua toi', 'hoa don cua toi'])) {
            return $this->handleMyBookingsIntent($data);
        }

        // 3. Chào hỏi
        if ($this->hasAny($norm, ['xin chao', 'chao ban', 'chao shop', 'hello', 'hi ', 'hey', 'alo']) && mb_strlen($norm) < 35) {
            $name = $data['is_logged_in'] ? ' **' . htmlspecialchars($data['user']['ho_ten']) . '**' : '';
            $reply = "Xin chào{$name}! Tôi là **Trợ lý AI của QHT Banquet**.\n\n"
                   . "Tôi có thể giúp bạn ngay lúc này:\n"
                   . "• **Tư vấn Set Tiệc** theo số lượng khách & ngân sách\n"
                   . "• **Tra cứu Thực Đơn** món lẻ & bảng giá chi tiết\n"
                   . "• **Chọn Bàn / Phòng VIP** & kiểm tra bàn trống theo ngày\n"
                   . "• **Hướng dẫn đặt cọc 30%** (VNPay / Chuyển khoản) & kiểm tra đơn của bạn\n\n"
                   . "Bạn đang dự định tổ chức tiệc cho **bao nhiêu người** hoặc vào **dịp gì** ạ?";
            return [
                'reply'       => $reply,
                'cards'       => [],
                'suggestions' => $this->getDefaultSuggestions($data['is_logged_in']),
            ];
        }

        // 4. Hỏi về Thanh toán / Đặt cọc / Hủy đơn / Hóa đơn
        if ($this->hasAny($norm, ['dat coc', 'tien coc', 'thanh toan', 'vnpay', 'chuyen khoan', 'huy don', 'hoan tien', 'hoa don'])) {
            $reply = "**Chính sách Thanh toán & Đặt cọc tại QHT Banquet:**\n"
                   . "• **Tiền đặt cọc:** Khách hàng đặt cọc **30% tổng giá trị đơn** để giữ bàn và nguyên liệu chuẩn bị.\n"
                   . "• **Phương thức hỗ trợ:** Thanh toán nhanh qua cổng **VNPay**, **Chuyển khoản ngân hàng** (đính kèm ảnh biên lai), hoặc **Tiền mặt** tại nhà hàng.\n"
                   . "• **Thanh toán phần còn lại:** Có thể thanh toán nốt sau bữa tiệc hoặc trực tiếp qua mục *Lịch sử đặt bàn*.\n"
                   . "• **Hóa đơn & Hủy đơn:** Hệ thống có xuất hóa đơn chi tiết cho từng đơn; bạn có thể gửi yêu cầu hủy đơn ngay trong phần *Lịch sử đặt bàn*.";

            if ($data['is_logged_in']) {
                $cards[] = [
                    'title'    => 'Xem Lịch Sử & Thanh Toán Đơn',
                    'subtitle' => 'Kiểm tra tiền cọc 30%, thanh toán VNPay và xem hóa đơn',
                    'url'      => BASE_URL . '?action=lich-su-dat-ban',
                    'btn'      => 'Mở Lịch Sử',
                ];
            }

            return [
                'reply'       => $reply,
                'cards'       => $cards,
                'suggestions' => ['Tư vấn set tiệc 10 người', 'Cách đặt bàn & thêm món', 'Kiểm tra đơn đặt bàn của tôi'],
            ];
        }

        // 5. Hỏi về Phòng VIP / Bàn / Sức chứa / Không gian / Phụ phí
        if ($this->hasAny($norm, ['phong vip', 'phong rieng', 'ban phong', 'suc chua', 'phu phi', 'san vuon', 'khong gian', 'ghep ban', 'bao nhieu cho'])) {
            return $this->handleRoomsIntent($guestCount, $norm, $data);
        }

        // 6. Hỏi về Món ăn cụ thể hoặc Thực đơn
        if ($this->hasAny($norm, ['thuc don', 'menu', 'mon an', 'mon gi', 'mon ngon', 'khai vi', 'mon chinh', 'trang mieng', 'lau', 'sup', 'goi', 'tom', 'ca ', 'ga ', 'heo', 'bo ', 'cua', 'bao ngu', 'che ', 'hai san', 'gia mon'])) {
            return $this->handleMenuIntent($norm, $data);
        }

        // 7. Tư vấn Set Tiệc (hoặc khi khách nhắc đến số người / ngân sách / dịp tiệc)
        if ($this->hasAny($norm, ['set tiec', 'set ', 'combo', 'goi tiec', 'tu van', 'goi y', 'sinh nhat', 'mung tho', 'cong ty', 'gia dinh', 'cuoi', 'ky niem', 'lien hoan']) || $guestCount !== null || $budget !== null) {
            return $this->handleSetTiecIntent($guestCount, $budget, $matchedOccasion, $norm, $data);
        }

        // 8. Hỏi về Cách đặt bàn / Thêm món ngoài / Giờ mở cửa / Địa chỉ / Liên hệ
        if ($this->hasAny($norm, ['dat ban', 'dat tiec', 'cach dat', 'them mon', 'goi them', 'gio mo cua', 'dia chi', 'o dau', 'lien he', 'hotline', 'sdt', 'so dien thoai', 'ca trua', 'ca toi'])) {
            $reply = "**Thông tin & Hướng dẫn Đặt Tiệc tại QHT Banquet:**\n"
                   . "• **Địa chỉ:** 123 Đường ABC, Quận 1, TP.HCM\n"
                   . "• **Hotline:** 0123 456 789 | **Giờ phục vụ:** 10:00 – 22:00 hàng ngày\n"
                   . "• **2 khung ca chính:** Ca Trưa (10:30 – 14:00) và Ca Tối (17:00 – 21:30)\n\n"
                   . "**2 cách đặt tiệc nhanh chóng:**\n"
                   . "1. **Đặt bàn trực tiếp tại Trang chủ:** Chọn ngày, ca, số khách, bàn/phòng và loại dịp.\n"
                   . "2. **Chọn Set Tiệc & Gọi thêm món:** Vào mục *Set Tiệc*, chọn gói yêu thích, tích chọn thêm món lẻ + số lượng rồi bấm **Đặt Bàn Ngay**.";

            $cards = [
                [
                    'title'    => 'Đặt Bàn Nhanh Tại Trang Chủ',
                    'subtitle' => 'Chọn ngày giờ, số khách & yêu cầu phòng VIP',
                    'url'      => BASE_URL . '#dat-ban',
                    'btn'      => 'Đặt Bàn Ngay',
                ],
                [
                    'title'    => 'Khám Phá Các Set Tiệc',
                    'subtitle' => 'Chọn set tiệc và gọi thêm món ăn kèm',
                    'url'      => BASE_URL . '?action=set-tiec',
                    'btn'      => 'Xem Set Tiệc',
                ],
            ];

            return [
                'reply'       => $reply,
                'cards'       => $cards,
                'suggestions' => ['Tư vấn set tiệc 6 người', 'Phòng VIP & phụ phí', 'Chính sách đặt cọc 30%'],
            ];
        }

        // 9. Hỏi về Đánh giá / Review
        if ($this->hasAny($norm, ['danh gia', 'review', 'nhan xet', 'chat luong', 'co ngon khong', 'uy tin'])) {
            $stats = $data['review_stats'];
            $reply = "Hiện tại QHT Banquet đang nhận được **{$stats['avg_stars']}/5.0 sao** từ **{$stats['total']} đánh giá thực tế** của các khách hàng đã trải nghiệm tiệc tại nhà hàng.\n\n"
                   . "Bạn có thể xem chi tiết cảm nhận của thực khách hoặc tự gửi đánh giá sau khi dự tiệc tại mục **Đánh Giá**.";
            return [
                'reply' => $reply,
                'cards' => [[
                    'title'    => "Đánh Giá Thực Khách ({$stats['avg_stars']}/5 ★)",
                    'subtitle' => "{$stats['total']} lượt nhận xét xác thực tại QHT Banquet",
                    'url'      => BASE_URL . '?action=danh-gia',
                    'btn'      => 'Xem Đánh Giá',
                ]],
                'suggestions' => ['Tư vấn set tiệc 10 người', 'Xem thực đơn món nổi bật', 'Đặt bàn ngay'],
            ];
        }

        // 10. Mặc định khi chưa rõ ý định
        $reply = "Cảm ơn bạn đã nhắn tin! Tôi chưa nắm rõ hoàn toàn yêu cầu của bạn, nhưng tôi có thể hỗ trợ ngay các chủ đề sau:\n"
               . "• **Gợi ý Set Tiệc**: VD *\"Tư vấn set tiệc sinh nhật 10 người dưới 5 triệu\"*\n"
               . "• **Tìm món trong Thực Đơn**: VD *\"Có món lẩu hay hải sản nào?\"*\n"
               . "• **Kiểm tra Bàn / Phòng VIP**: VD *\"Ngày mai ca tối còn phòng VIP không?\"*\n"
               . "• **Thanh toán & Đặt cọc**: VD *\"Đặt cọc bao nhiêu phần trăm?\"*\n\n"
               . "Hãy chọn nhanh một gợi ý bên dưới hoặc nhập câu hỏi chi tiết hơn nhé!";

        return [
            'reply'       => $reply,
            'cards'       => [],
            'suggestions' => $this->getDefaultSuggestions($data['is_logged_in']),
        ];
    }

    private function handleSetTiecIntent(?int $guestCount, ?int $budget, ?array $occasion, string $norm, array $data): array
    {
        $sets = $data['sets'];
        if (empty($sets)) {
            return [
                'reply'       => 'Hiện tại danh sách Set Tiệc đang được nhà hàng cập nhật. Bạn có thể xem danh sách món lẻ trong Thực Đơn nhé!',
                'cards'       => [['title' => 'Xem Thực Đơn', 'subtitle' => 'Danh sách món ăn hiện có', 'url' => BASE_URL . '?action=thuc-don', 'btn' => 'Mở Thực Đơn']],
                'suggestions' => ['Xem thực đơn món nổi bật', 'Phòng VIP & phụ phí'],
            ];
        }

        // Dùng ngữ cảnh nhớ số người nếu câu này chưa nói rõ nhưng trước đó có nói
        $effectiveGuests = $guestCount ?? ($_SESSION['ai_chat_context']['so_nguoi'] ?? null);

        $filtered = $sets;
        if ($budget !== null) {
            $underBudget = array_filter($sets, fn($s) => (float)$s['gia'] <= $budget);
            if (!empty($underBudget)) {
                $filtered = array_values($underBudget);
            }
        }

        // Sắp xếp theo độ phù hợp: ưu tiên khớp dịp tiệc, gần số lượng khách, và giá hợp lý
        if ($effectiveGuests !== null || $occasion !== null) {
            $occNorm = $occasion ? $this->normalizeText($occasion['ten']) : '';
            usort($filtered, function ($a, $b) use ($effectiveGuests, $occNorm) {
                if ($occNorm !== '') {
                    $aMatch = str_contains($this->normalizeText($a['ten'] . ' ' . ($a['mo_ta'] ?? '')), str_replace('tiec ', '', $occNorm)) ? 1 : 0;
                    $bMatch = str_contains($this->normalizeText($b['ten'] . ' ' . ($b['mo_ta'] ?? '')), str_replace('tiec ', '', $occNorm)) ? 1 : 0;
                    if ($aMatch !== $bMatch) {
                        return $bMatch <=> $aMatch;
                    }
                }
                if ($effectiveGuests !== null) {
                    $diffA = abs((int)$a['so_nguoi_phu_hop'] - $effectiveGuests);
                    $diffB = abs((int)$b['so_nguoi_phu_hop'] - $effectiveGuests);
                    if ($diffA !== $diffB) {
                        return $diffA <=> $diffB;
                    }
                }
                return (float)$a['gia'] <=> (float)$b['gia'];
            });
        }

        $topSets = array_slice($filtered, 0, 3);
        $introParts = [];
        if ($occasion) {
            $introParts[] = "dịp **" . $occasion['ten'] . "**";
        }
        if ($effectiveGuests !== null) {
            $introParts[] = "quy mô **{$effectiveGuests} khách**";
        }
        if ($budget !== null) {
            $introParts[] = "ngân sách dưới **" . number_format($budget, 0, ',', '.') . "đ**";
        }

        $intro = !empty($introParts)
            ? ("Dựa trên nhu cầu " . implode(', ', $introParts) . ", QHT Banquet gợi ý cho bạn các Set Tiệc phù hợp nhất:\n\n")
            : ("Hiện tại QHT Banquet đang có **" . count($sets) . " Set Tiệc** được yêu thích nhất:\n\n");

        $lines = [];
        $cards = [];
        foreach ($topSets as $s) {
            $gia = number_format((float)$s['gia'], 0, ',', '.') . 'đ';
            $perPerson = (int)$s['so_nguoi_phu_hop'] > 0
                ? number_format(round((float)$s['gia'] / (int)$s['so_nguoi_phu_hop']), 0, ',', '.') . 'đ/người'
                : '';
            $dishNames = array_map(fn($d) => $d['ten'], array_slice($s['mon_an'] ?? [], 0, 4));
            $dishPreview = !empty($dishNames) ? ("\n   Món tiêu biểu: " . implode(', ', $dishNames) . (count($s['mon_an'] ?? []) > 4 ? '...' : '')) : '';

            $lines[] = "• **{$s['ten']}** — **{$gia}** (Phù hợp ~{$s['so_nguoi_phu_hop']} người" . ($perPerson ? ", ~{$perPerson}" : "") . "){$dishPreview}";

            $cards[] = [
                'title'    => $s['ten'] . ' — ' . $gia,
                'subtitle' => "Phù hợp {$s['so_nguoi_phu_hop']} người • Có thể gọi thêm món lẻ",
                'url'      => BASE_URL . '?action=chi-tiet-set-tiec&id=' . $s['id'],
                'btn'      => 'Chọn & Đặt Set',
            ];
        }

        // Gợi ý thêm bàn/phòng phù hợp nếu biết số người
        $roomNote = '';
        if ($effectiveGuests !== null) {
            $matchingRooms = array_values(array_filter($data['rooms'], fn($r) => (int)$r['suc_chua'] >= $effectiveGuests));
            if (!empty($matchingRooms)) {
                $r = $matchingRooms[0];
                $phuPhi = (float)$r['phu_phi'] > 0 ? number_format((float)$r['phu_phi'], 0, ',', '.') . 'đ phụ phí' : 'miễn phí phụ phí';
                $roomNote = "\n\n**Gợi ý không gian:** Với {$effectiveGuests} khách, bạn có thể chọn **{$r['ten']}** (sức chứa {$r['suc_chua']} chỗ, {$phuPhi}).";
            } else {
                $roomNote = "\n\n**Gợi ý không gian:** Với đoàn {$effectiveGuests} khách, nhà hàng hỗ trợ **ghép nhiều bàn** liền kề để cả đoàn ngồi chung ấm cúng.";
            }
        }

        $reply = $intro . implode("\n", $lines) . $roomNote . "\n\nBạn có thể nhấn vào thẻ Set Tiệc bên dưới để xem đủ món và **gọi thêm món ngoài + đặt bàn luôn**!";

        return [
            'reply'       => $reply,
            'cards'       => $cards,
            'suggestions' => ['Kiểm tra bàn trống ngày mai ca tối', 'Phòng VIP & phụ phí', 'Chính sách đặt cọc 30%'],
        ];
    }

    private function handleMenuIntent(string $norm, array $data): array
    {
        $dishes = $data['dishes'];
        $matched = [];

        // Tìm theo nhóm món
        $categoryKeywords = [
            'khai vi'     => ['khai vi', 'sup', 'goi', 'salad'],
            'mon chinh'   => ['mon chinh', 'heo', 'ga', 'ca', 'bo', 'tom'],
            'lau'         => ['lau'],
            'trang mieng' => ['trang mieng', 'che', 'banh', 'trai cay'],
        ];

        $searchWords = array_filter(explode(' ', $norm), fn($w) => mb_strlen($w) >= 2 && !in_array($w, ['mon', 'an', 'gia', 'bao', 'nhieu', 'cho', 'xem', 'hoi', 'co', 'nao', 'khong', 'thuc', 'don', 'menu', 'noi', 'bat', 'ngon']));

        foreach ($dishes as $d) {
            $dishNorm = $this->normalizeText($d['ten'] . ' ' . $d['nhom_mon'] . ' ' . ($d['mo_ta'] ?? ''));
            $score = 0;
            foreach ($searchWords as $kw) {
                if (str_contains($dishNorm, $kw)) {
                    $score += 2;
                }
            }
            foreach ($categoryKeywords as $cat => $kws) {
                if (str_contains($norm, $cat)) {
                    foreach ($kws as $k) {
                        if (str_contains($dishNorm, $k)) {
                            $score += 1;
                        }
                    }
                }
            }
            if ($score > 0) {
                $d['_score'] = $score;
                $matched[] = $d;
            }
        }

        usort($matched, fn($a, $b) => $b['_score'] <=> $a['_score']);

        if (!empty($matched)) {
            $show = array_slice($matched, 0, 5);
            $reply = "Dưới đây là các món phù hợp với tìm kiếm của bạn trong **Thực Đơn QHT Banquet**:\n\n";
            foreach ($show as $d) {
                $reply .= "• **{$d['ten']}** ({$d['nhom_mon']}) — **" . number_format((float)$d['gia'], 0, ',', '.') . "đ**\n";
            }
        } else {
            $show = array_slice($dishes, 0, 6);
            $reply = "**Thực Đơn nổi bật tại QHT Banquet** (hiện có **" . count($dishes) . " món** đa dạng Khai vị, Món chính, Lẩu & Tráng miệng):\n\n";
            foreach ($show as $d) {
                $reply .= "• **{$d['ten']}** ({$d['nhom_mon']}) — **" . number_format((float)$d['gia'], 0, ',', '.') . "đ**\n";
            }
        }

        $reply .= "\nBạn có thể đặt các món này kèm theo Set Tiệc hoặc sau khi đặt bàn nhé!";

        return [
            'reply' => $reply,
            'cards' => [[
                'title'    => 'Xem Toàn Bộ Thực Đơn (' . count($dishes) . ' món)',
                'subtitle' => 'Lọc theo Khai vị, Món chính, Lẩu & Tráng miệng',
                'url'      => BASE_URL . '?action=thuc-don',
                'btn'      => 'Mở Thực Đơn',
            ]],
            'suggestions' => ['Tư vấn set tiệc 10 người', 'Có món lẩu nào không?', 'Đặt bàn ngay'],
        ];
    }

    private function handleRoomsIntent(?int $guestCount, string $norm, array $data): array
    {
        $rooms = $data['rooms'];
        $wantVip = $this->hasAny($norm, ['vip', 'rieng']);

        $filtered = $rooms;
        if ($wantVip) {
            $vipRooms = array_values(array_filter($rooms, fn($r) => $r['loai'] === 'phong_rieng'));
            if (!empty($vipRooms)) {
                $filtered = $vipRooms;
            }
        }
        if ($guestCount !== null) {
            $fit = array_values(array_filter($filtered, fn($r) => (int)$r['suc_chua'] >= $guestCount));
            if (!empty($fit)) {
                $filtered = $fit;
            }
        }

        $reply = $wantVip
            ? "**Danh sách Phòng Riêng VIP tại QHT Banquet:**\n\n"
            : "**Hệ thống Bàn & Phòng Tiệc tại QHT Banquet:**\n\n";

        foreach (array_slice($filtered, 0, 6) as $r) {
            $tag = $r['loai'] === 'phong_rieng' ? 'Phòng VIP' : 'Bàn sảnh/vườn';
            $phuPhi = (float)$r['phu_phi'] > 0 ? 'Phụ phí **' . number_format((float)$r['phu_phi'], 0, ',', '.') . 'đ**' : '**Miễn phí phụ phí**';
            $reply .= "• **{$r['ten']}** ({$tag}) — Sức chứa **{$r['suc_chua']} khách** • {$phuPhi}\n";
        }
        $reply .= "\n*Mẹo:* Nếu đi nhóm đông hơn 16 người, bạn cứ đặt bàn và ghi chú — quản trị viên sẽ hỗ trợ **ghép nhiều bàn** liền kề cho bạn.";

        return [
            'reply' => $reply,
            'cards' => [[
                'title'    => 'Chọn Bàn / Phòng & Đặt Lịch',
                'subtitle' => 'Hỗ trợ yêu cầu Phòng VIP ngay trên form đặt bàn',
                'url'      => BASE_URL . '#dat-ban',
                'btn'      => 'Đặt Bàn Ngay',
            ]],
            'suggestions' => ['Kiểm tra bàn trống ngày mai ca tối', 'Tư vấn set tiệc 12 người', 'Chính sách đặt cọc 30%'],
        ];
    }

    private function handleAvailabilityIntent(array $dateInfo, ?int $guestCount, array $data): array
    {
        $ngay = $dateInfo['date'] ?? date('Y-m-d', strtotime('+1 day'));
        $ca   = $dateInfo['shift'] ?? 'toi';
        $caLabel = $ca === 'trua' ? 'Ca Trưa (10:30–14:00)' : 'Ca Tối (17:00–21:30)';
        $ngayDisplay = date('d/m/Y', strtotime($ngay));

        $available = $this->chatModel->getAvailableTables($ngay, $ca);
        if ($guestCount !== null) {
            $fit = array_values(array_filter($available, fn($r) => (int)$r['suc_chua'] >= $guestCount));
            if (!empty($fit)) {
                $available = $fit;
            }
        }

        if (empty($available)) {
            $reply = "Rất tiếc, vào ngày **{$ngayDisplay}** (**{$caLabel}**) hiện các bàn đơn đã kín lịch.\n"
                   . "Bạn có thể thử chuyển sang **ca còn lại** hoặc gọi hotline **0123 456 789** để được sắp xếp ghép bàn hỗ trợ nhé!";
            return [
                'reply'       => $reply,
                'cards'       => [],
                'suggestions' => ["Kiểm tra ngày {$ngayDisplay} ca trưa", 'Xem thực đơn món nổi bật'],
            ];
        }

        $reply = "Vào ngày **{$ngayDisplay}** (**{$caLabel}**), nhà hàng hiện còn **" . count($available) . " bàn/phòng trống**:\n\n";
        foreach (array_slice($available, 0, 5) as $r) {
            $tag = $r['loai'] === 'phong_rieng' ? 'Phòng VIP' : 'Bàn thường';
            $phuPhi = (float)$r['phu_phi'] > 0 ? number_format((float)$r['phu_phi'], 0, ',', '.') . 'đ phụ phí' : 'Miễn phí phụ phí';
            $reply .= "• **{$r['ten']}** ({$tag}) — {$r['suc_chua']} chỗ • {$phuPhi}\n";
        }
        $reply .= "\nBạn muốn giữ bàn nào để mình đưa bạn đến form đặt bàn ngay?";

        return [
            'reply' => $reply,
            'cards' => [[
                'title'    => "Đặt Bàn Ngày {$ngayDisplay}",
                'subtitle' => "{$caLabel} • Còn " . count($available) . " lựa chọn trống",
                'url'      => BASE_URL . '#dat-ban',
                'btn'      => 'Giữ Bàn Ngay',
            ]],
            'suggestions' => ['Tư vấn set tiệc phù hợp', 'Chính sách đặt cọc 30%'],
        ];
    }

    private function handleMyBookingsIntent(array $data): array
    {
        if (!$data['is_logged_in']) {
            return [
                'reply' => "Để xem chi tiết trạng thái đơn đặt bàn và tình trạng thanh toán cọc của riêng bạn, bạn vui lòng **Đăng Nhập** trước nhé!",
                'cards' => [[
                    'title'    => 'Đăng Nhập Tài Khoản',
                    'subtitle' => 'Xem lịch sử đặt bàn, thanh toán VNPay & hóa đơn',
                    'url'      => BASE_URL . '?action=dang-nhap',
                    'btn'      => 'Đăng Nhập',
                ]],
                'suggestions' => ['Tư vấn set tiệc 10 người', 'Chính sách đặt cọc 30%'],
            ];
        }

        $bookings = $data['user_bookings'];
        if (empty($bookings)) {
            return [
                'reply' => "Tài khoản **{$data['user']['ho_ten']}** hiện chưa có đơn đặt bàn nào.\nBạn có muốn mình gợi ý một **Set Tiệc** để đặt ngay hôm nay không?",
                'cards' => [[
                    'title'    => 'Đặt Bàn Tiệc Đầu Tiên',
                    'subtitle' => 'Chọn Set Tiệc hoặc đặt bàn trực tiếp chỉ trong 1 phút',
                    'url'      => BASE_URL . '?action=set-tiec',
                    'btn'      => 'Xem Set Tiệc',
                ]],
                'suggestions' => ['Tư vấn set tiệc 6 người', 'Xem thực đơn món nổi bật'],
            ];
        }

        $statusLabels = [
            'cho_duyet'   => 'Chờ duyệt',
            'da_duyet'    => 'Đã duyệt',
            'hoan_thanh'  => 'Hoàn thành',
            'yeu_cau_huy' => 'Chờ duyệt hủy',
            'tu_choi'     => 'Từ chối',
            'da_huy'      => 'Đã hủy',
            'huy'         => 'Đã hủy',
        ];
        $payLabels = [
            'chua_thanh_toan' => 'Chưa cọc',
            'da_dat_coc'      => 'Đã đặt cọc',
            'da_thanh_toan'   => 'Đã thanh toán đủ',
            'hoan_tien'       => 'Đã hoàn tiền',
        ];

        $reply = "Đây là **" . count($bookings) . " đơn đặt bàn gần nhất** của bạn (**{$data['user']['ho_ten']}**):\n\n";
        foreach (array_slice($bookings, 0, 3) as $b) {
            $ngay = date('d/m/Y', strtotime($b['ngay_dat']));
            $ca   = $b['ca'] === 'trua' ? 'Trưa' : 'Tối';
            $st   = $statusLabels[$b['trang_thai']] ?? $b['trang_thai'];
            $pay  = $payLabels[$b['trang_thai_thanh_toan'] ?? 'chua_thanh_toan'] ?? 'Chưa cọc';
            $tien = number_format((float)$b['tong_tien'], 0, ',', '.') . 'đ';
            $ban  = !empty($b['ten_ban']) ? $b['ten_ban'] : 'Chờ xếp bàn';
            $reply .= "• **Đơn #{$b['id']}** ({$ngay} • Ca {$ca}, {$b['so_nguoi']} khách)\n"
                    . "  {$ban} • Tổng: **{$tien}** • Trạng thái: **{$st}** ({$pay})\n";
        }

        return [
            'reply' => $reply,
            'cards' => [[
                'title'    => 'Quản Lý Lịch Sử Đặt Bàn',
                'subtitle' => 'Thanh toán cọc 30%, xem hóa đơn hoặc đánh giá tiệc',
                'url'      => BASE_URL . '?action=lich-su-dat-ban',
                'btn'      => 'Xem Chi Tiết',
            ]],
            'suggestions' => ['Chính sách đặt cọc 30%', 'Tư vấn set tiệc mới'],
        ];
    }

    private function normalizeText(string $text): string
    {
        $text = mb_strtolower(trim($text), 'UTF-8');
        $map = [
            'à'=>'a','á'=>'a','ạ'=>'a','ả'=>'a','ã'=>'a','â'=>'a','ầ'=>'a','ấ'=>'a','ậ'=>'a','ẩ'=>'a','ẫ'=>'a','ă'=>'a','ằ'=>'a','ắ'=>'a','ặ'=>'a','ẳ'=>'a','ẵ'=>'a',
            'è'=>'e','é'=>'e','ẹ'=>'e','ẻ'=>'e','ẽ'=>'e','ê'=>'e','ề'=>'e','ế'=>'e','ệ'=>'e','ể'=>'e','ễ'=>'e',
            'ì'=>'i','í'=>'i','ị'=>'i','ỉ'=>'i','ĩ'=>'i',
            'ò'=>'o','ó'=>'o','ọ'=>'o','ỏ'=>'o','õ'=>'o','ô'=>'o','ồ'=>'o','ố'=>'o','ộ'=>'o','ổ'=>'o','ỗ'=>'o','ơ'=>'o','ờ'=>'o','ớ'=>'o','ợ'=>'o','ở'=>'o','ỡ'=>'o',
            'ù'=>'u','ú'=>'u','ụ'=>'u','ủ'=>'u','ũ'=>'u','ư'=>'u','ừ'=>'u','ứ'=>'u','ự'=>'u','ử'=>'u','ữ'=>'u',
            'ỳ'=>'y','ý'=>'y','ỵ'=>'y','ỷ'=>'y','ỹ'=>'y',
            'đ'=>'d',
        ];
        $text = strtr($text, $map);
        return preg_replace('/\s+/', ' ', $text);
    }

    private function hasAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $n) {
            if (str_contains($haystack, $n)) {
                return true;
            }
        }
        return false;
    }

    private function extractGuestCount(string $norm): ?int
    {
        if (preg_match('/(\d{1,3})\s*(?:nguoi|khach|cho|ban|pax)/', $norm, $m)) {
            $val = (int)$m[1];
            if ($val > 0 && $val <= 500) {
                return $val;
            }
        }
        return null;
    }

    private function extractBudget(string $norm): ?int
    {
        if (preg_match('/(\d+(?:[.,]\d+)?)\s*(?:trieu|tr\b)/', $norm, $m)) {
            $num = (float)str_replace(',', '.', $m[1]);
            return (int)round($num * 1000000);
        }
        if (preg_match('/(\d{6,9})\s*(?:d|dong|vnd)?/', $norm, $m)) {
            return (int)$m[1];
        }
        return null;
    }

    private function extractDateAndShift(string $norm): array
    {
        $date = null;
        $shift = null;

        if (str_contains($norm, 'trua')) {
            $shift = 'trua';
        } elseif (str_contains($norm, 'toi')) {
            $shift = 'toi';
        }

        if (str_contains($norm, 'hom nay')) {
            $date = date('Y-m-d');
        } elseif (str_contains($norm, 'ngay mai') || str_contains($norm, 'mai ')) {
            $date = date('Y-m-d', strtotime('+1 day'));
        } elseif (str_contains($norm, 'ngay kia')) {
            $date = date('Y-m-d', strtotime('+2 days'));
        } elseif (preg_match('/(\d{4})-(\d{1,2})-(\d{1,2})/', $norm, $m)) {
            if (checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
                $date = sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
            }
        } elseif (preg_match('/(\d{1,2})[\/\-](\d{1,2})(?:[\/\-](\d{2,4}))?/', $norm, $m)) {
            $d = (int)$m[1];
            $mo = (int)$m[2];
            $y = !empty($m[3]) ? (int)$m[3] : (int)date('Y');
            if ($y < 100) $y += 2000;
            if (checkdate($mo, $d, $y)) {
                $date = sprintf('%04d-%02d-%02d', $y, $mo, $d);
            }
        }

        return ['date' => $date, 'shift' => $shift];
    }

    private function matchOccasion(string $norm, array $occasions): ?array
    {
        foreach ($occasions as $o) {
            $oNorm = $this->normalizeText($o['ten']);
            $words = explode(' ', $oNorm);
            foreach ($words as $w) {
                if (mb_strlen($w) >= 4 && !in_array($w, ['tiec']) && str_contains($norm, $w)) {
                    return $o;
                }
            }
        }
        return null;
    }
}
