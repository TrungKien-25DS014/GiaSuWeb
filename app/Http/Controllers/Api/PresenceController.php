<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;

/** Heartbeat "đang online": middleware `presence` đã ghi users.last_seen_at, ở đây chỉ trả 204. */
class PresenceController extends Controller
{
    public function ping()
    {
        return response()->noContent();
    }
}
