<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * OCR chứng chỉ gia sư bằng Gemini API (gói free, mục 2.5). Gemini là model đa năng nên gộp được
 * "đọc ảnh" + "tách topic/score" trong 1 lần gọi duy nhất — không cần logic tách chuỗi OCR truyền thống.
 * Kết quả chỉ là GỢI Ý cho Admin xem khi duyệt, KHÔNG tự động public (xem TeacherApprovalController::reviewDocument).
 */
class GeminiOcrService
{
    /**
     * @return string|null  raw JSON string trả về từ Gemini (lưu vào teacher_documents.ocr_text), null nếu lỗi/chưa cấu hình.
     */
    public function extractCertificateInfo(string $absoluteImagePath, string $mimeType): ?string
    {
        $apiKey = config('services.gemini.api_key');
        if (! filled($apiKey)) {
            Log::warning('Gemini OCR bỏ qua: chưa cấu hình GEMINI_API_KEY trong .env.');

            return null;
        }

        if (! is_file($absoluteImagePath)) {
            return null;
        }

        // gemini-1.5-* đã bị Google ngừng hoạt động; model đặt qua GEMINI_MODEL trong .env (xem config/services.php).
        $model = preg_replace('/[^A-Za-z0-9._-]/', '', (string) config('services.gemini.model', 'gemini-3.5-flash'));
        // API key đi qua HEADER, không nằm trong URL: URL có key sẽ bị lộ vào log/exception khi lỗi kết nối.
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";

        $prompt = 'Đây là ảnh chụp một chứng chỉ/bằng cấp của gia sư. Hãy đọc nội dung và trả về DUY NHẤT '
            .'1 object JSON (không kèm markdown, không giải thích thêm) dạng: '
            .'{"topic": "<tên chứng chỉ/kỳ thi, vd TOEIC, IELTS, Chứng chỉ Sư phạm...>", '
            .'"score": "<điểm số hoặc xếp loại nếu có, vd 800, 7.5, Giỏi>", '
            .'"issuer": "<đơn vị cấp nếu đọc được>", "issued_year": "<năm cấp nếu đọc được>"}. '
            .'Nếu không đọc được trường nào thì để giá trị rỗng "".';

        try {
            $response = Http::withHeaders(['x-goog-api-key' => $apiKey])->connectTimeout(5)->timeout(25)->post($url, [
                'contents' => [[
                    'parts' => [
                        ['text' => $prompt],
                        ['inline_data' => [
                            'mime_type' => $mimeType,
                            'data' => base64_encode(file_get_contents($absoluteImagePath)),
                        ]],
                    ],
                ]],
                'generationConfig' => ['response_mime_type' => 'application/json'],
            ]);

            if (! $response->successful()) {
                Log::error('Gemini OCR thất bại', ['status' => $response->status(), 'body' => $response->body()]);

                return null;
            }

            $text = data_get($response->json(), 'candidates.0.content.parts.0.text');

            return $this->normalizeJson($text);
        } catch (\Throwable $e) {
            // Che API key phòng khi thông điệp lỗi có chứa nó.
            Log::error('Gemini OCR lỗi kết nối: '.str_replace((string) $apiKey, '***', $e->getMessage()));

            return null;
        }
    }

    /**
     * Gemini đôi khi bọc JSON trong ```json ... ``` hoặc trả text thừa. Chỉ nhận kết quả là JSON object hợp lệ
     * (chuẩn hóa gọn lại); nếu không parse được thì trả null để Admin không thấy "gợi ý" rác.
     */
    private function normalizeJson(?string $text): ?string
    {
        $text = trim((string) $text);
        if ($text === '') {
            return null;
        }

        $text = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $text);
        $data = json_decode((string) $text, true);

        if (! is_array($data)) {
            return null;
        }

        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: null;
    }
}
