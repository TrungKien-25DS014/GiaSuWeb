<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LiveSession;
use App\Services\LiveKitService;
use App\Services\LiveSessionService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class LiveKitWebhookController extends Controller
{
    public function __invoke(Request $request, LiveKitService $liveKit, LiveSessionService $sessions)
    {
        $body = $request->getContent();
        abort_unless($liveKit->verifyWebhook((string) $request->header('Authorization'), $body), 401);

        $event = json_decode($body, true);
        abort_unless(is_array($event) && is_string($event['event'] ?? null), 400);

        if ($event['event'] === 'room_finished') {
            $room = data_get($event, 'room.name');
            $createdAt = filter_var($event['createdAt'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (is_string($room) && $room !== '' && $createdAt !== false) {
                $live = LiveSession::where('room_id', $room)->first();
                if ($live?->started_at) {
                    $sessions->end($live->courseSession, Carbon::createFromTimestamp($createdAt, config('app.timezone')), roomFinished: true);
                }
            }
        }

        if ($event['event'] === 'egress_ended' && in_array(data_get($event, 'egressInfo.status'), ['EGRESS_COMPLETE', 3], true)) {
            $room = data_get($event, 'egressInfo.roomName');
            $egressId = data_get($event, 'egressInfo.egressId');
            $file = data_get($event, 'egressInfo.fileResults.0') ?? data_get($event, 'egressInfo.file');
            $location = data_get($file, 'location') ?: data_get($file, 'filename');

            if (is_string($room) && $room !== '' && is_string($egressId) && $egressId !== '' && is_string($location) && $location !== '') {
                $sessions->storeRecording($room, $egressId, $location);
            }
        }

        return response()->noContent();
    }
}
