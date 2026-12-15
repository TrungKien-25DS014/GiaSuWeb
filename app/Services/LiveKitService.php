<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Tích hợp LiveKit Cloud (mục 6). Không dùng SDK PHP chính thức (không có, xem mục 6.3.2 đặc tả) —
 * tự build JWT (chuẩn access token của LiveKit, HS256) bằng hash_hmac thuần, không cần thêm composer package.
 *
 * QUAN TRỌNG: cấu trúc field JSON của Twirp API (CreateRoom/StartRoomCompositeEgress...) bên dưới
 * là đúng tại thời điểm viết đặc tả, nhưng LiveKit có thể đổi field name (camelCase vs snake_case)
 * giữa các phiên bản — cần tra lại https://docs.livekit.io/home/server/managing-rooms/ và
 * https://docs.livekit.io/home/egress/overview/ lúc triển khai thật, test bằng 1 phòng thử trước.
 */
class LiveKitService
{
    protected string $host;

    protected string $apiKey;

    protected string $apiSecret;

    public function __construct()
    {
        // Twirp API chạy qua HTTP(S). Client trình duyệt dùng wss://, nên nếu .env điền wss:// thì đổi sang https:// cho các call server-to-server.
        $this->host = rtrim((string) preg_replace('#^ws(s?)://#i', 'http$1://', (string) config('services.livekit.host')), '/');
        $this->apiKey = (string) config('services.livekit.api_key');
        $this->apiSecret = (string) config('services.livekit.api_secret');
    }

    /** 503 rõ ràng thay vì cấp JWT ký bằng key rỗng (client sẽ nhận lỗi khó hiểu). */
    public function ensureConfigured(): void
    {
        abort_if(! $this->configured(), 503, 'LiveKit chưa được cấu hình (thiếu LIVEKIT_HOST / LIVEKIT_API_KEY / LIVEKIT_API_SECRET).');
    }

    protected function configured(): bool
    {
        return filled($this->host) && filled($this->apiKey) && filled($this->apiSecret);
    }

    // ---------- JWT (access token) ----------

    protected function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    public function verifyWebhook(string $authorization, string $body): bool
    {
        if ($this->apiKey === '' || $this->apiSecret === '') {
            return false;
        }

        $token = preg_replace('/^Bearer\s+/i', '', trim($authorization));
        if (! preg_match('/^([\w-]+)\.([\w-]+)\.([\w-]+)$/D', $token, $parts)) {
            return false;
        }
        [, $headerPart, $payloadPart, $signature] = $parts;
        $expected = $this->base64UrlEncode(hash_hmac('sha256', "$headerPart.$payloadPart", $this->apiSecret, true));
        if (! hash_equals($expected, $signature)) {
            return false;
        }

        $header = json_decode((string) base64_decode(strtr($headerPart, '-_', '+/'), true), true);
        $claims = json_decode((string) base64_decode(strtr($payloadPart, '-_', '+/'), true), true);
        $now = time();

        return ($header['alg'] ?? null) === 'HS256'
            && ($claims['iss'] ?? null) === $this->apiKey
            && is_int($claims['exp'] ?? null) && $claims['exp'] > $now
            && (! isset($claims['nbf']) || (is_int($claims['nbf']) && $claims['nbf'] <= $now))
            && is_string($claims['sha256'] ?? null)
            && hash_equals(base64_encode(hash('sha256', $body, true)), $claims['sha256']);
    }

    /**
     * Sinh JWT ký HS256 theo đúng claims chuẩn LiveKit access token.
     *
     * @param  array  $videoGrant  vd ['room' => 'xxx', 'roomJoin' => true, 'canPublish' => true, 'canSubscribe' => true]
     */
    protected function signToken(string $identity, array $videoGrant, ?string $name = null, int $ttlSeconds = 21600): string
    {
        $header = ['alg' => 'HS256', 'typ' => 'JWT'];
        $now = time();
        $payload = [
            'iss' => $this->apiKey,
            'sub' => $identity,
            'nbf' => $now - 10,
            'exp' => $now + $ttlSeconds,
            'jti' => (string) Str::uuid(),
            'video' => $videoGrant,
        ];
        if ($name) {
            $payload['name'] = $name;
        }

        $segments = [
            $this->base64UrlEncode(json_encode($header)),
            $this->base64UrlEncode(json_encode($payload)),
        ];
        $signature = hash_hmac('sha256', implode('.', $segments), $this->apiSecret, true);
        $segments[] = $this->base64UrlEncode($signature);

        return implode('.', $segments);
    }

    /** Token cho gia sư/học sinh vào phòng — 2 chiều thật (publish + subscribe), identity = email tài khoản. */
    public function participantToken(string $identity, string $roomName, ?string $displayName = null): string
    {
        $this->ensureConfigured();

        return $this->signToken($identity, [
            'room' => $roomName,
            'roomJoin' => true,
            'canPublish' => true,
            'canSubscribe' => true,
            'canPublishData' => true,
        ], $displayName, ttlSeconds: 6 * 3600);
    }

    /** Token admin (server-to-server) dùng để gọi Twirp RoomService/EgressService. */
    protected function adminToken(): string
    {
        return $this->signToken('gsw-backend', [
            'roomCreate' => true,
            'roomList' => true,
            'roomAdmin' => true,
            'roomRecord' => true,
        ], ttlSeconds: 600);
    }

    protected function twirp(string $service, string $method, array $body): ?array
    {
        if (! $this->configured()) {
            Log::warning("LiveKit chưa cấu hình (.env thiếu LIVEKIT_HOST/KEY/SECRET) — bỏ qua gọi {$service}.{$method}");

            return null;
        }

        try {
            $response = Http::withToken($this->adminToken())
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(15)
                ->post("{$this->host}/twirp/livekit.{$service}/{$method}", $body);
        } catch (\Throwable $e) {
            // Lỗi mạng/timeout phía LiveKit không được làm hỏng luồng nghiệp vụ (vd kết thúc buổi live, scheduler).
            Log::error("LiveKit {$service}.{$method} lỗi kết nối: ".$e->getMessage());

            return null;
        }

        if (! $response->successful()) {
            Log::error("LiveKit {$service}.{$method} thất bại", ['status' => $response->status(), 'body' => $response->body()]);

            return null;
        }

        return $response->json();
    }

    // ---------- Room ----------

    /** Idempotent: gọi lại với room đã tồn tại vẫn trả về room đó (không lỗi), đúng như hành vi bấm "Live" lại (mục 6.4.4). */
    public function createRoom(string $roomName): ?array
    {
        return $this->twirp('RoomService', 'CreateRoom', [
            'name' => $roomName,
            'empty_timeout' => 300, // tự đóng nếu không ai vào trong 5 phút
            'max_participants' => 0, // 0 = không giới hạn
        ]);
    }

    public function deleteRoom(string $roomName): void
    {
        $this->twirp('RoomService', 'DeleteRoom', ['room' => $roomName]);
    }

    // ---------- Egress (ghi hình, mục 6.3.6) ----------

    /** Bắt đầu ghi cả phòng (room composite), xuất thẳng vào bucket S3 đã cấu hình. */
    public function startRoomCompositeEgress(string $roomName): ?string
    {
        if (! filled(config('services.livekit.s3_bucket'))) {
            Log::warning('LiveKit Egress bỏ qua: chưa cấu hình bucket S3 (.env AWS_BUCKET/AWS_ACCESS_KEY_ID...).');

            return null;
        }

        $result = $this->twirp('EgressService', 'StartRoomCompositeEgress', [
            'room_name' => $roomName,
            'layout' => 'grid',
            'file_outputs' => [[
                'file_type' => 'MP4',
                'filepath' => "recordings/{$roomName}-{now}.mp4",
                's3' => [
                    'access_key' => config('services.livekit.s3_access_key'),
                    'secret' => config('services.livekit.s3_secret'),
                    'bucket' => config('services.livekit.s3_bucket'),
                    'region' => config('services.livekit.s3_region'),
                ],
            ]],
        ]);

        return $result['egress_id'] ?? $result['egressId'] ?? null;
    }

    /** Dừng ghi hình; trả về đường dẫn file nếu LiveKit trả về ngay (thường có độ trễ vài giây để đóng file). */
    public function stopEgress(string $egressId): ?string
    {
        $result = $this->twirp('EgressService', 'StopEgress', ['egress_id' => $egressId]);

        $fileResult = $result['file_results'][0] ?? $result['fileResults'][0] ?? null;

        return $fileResult['location'] ?? $fileResult['filename'] ?? null;
    }
}
