<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemConfig;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * FR-25: Admin chỉnh tham số hệ thống (ngưỡng nghỉ ngang, thời lượng buổi live hợp lệ, khóa tài khoản theo rating...).
 * Mọi key ngoài whitelist bị từ chối.
 */
class ConfigController extends Controller
{
    /** key => rule validate */
    protected const RULES = [
        'abandon_threshold' => 'integer|between:0,50',
        'min_session_minutes' => 'integer|between:30,480',
        'suspension_min_days' => 'integer|between:1,365',
        'suspension_max_days' => 'integer|between:1,365',
        'material_access_grace_months' => 'integer|between:0,24',
    ];

    // GET /admin/config
    public function index()
    {
        $stored = SystemConfig::pluck('value', 'key');

        $items = collect(config('giasu.defaults'))->map(fn ($def, $key) => [
            'key' => $key,
            'value' => (int) ($stored[$key] ?? $def[0]),
            'default' => $def[0],
            'description' => $def[1],
        ])->values();

        return response()->json(['configs' => $items]);
    }

    // PUT /admin/config   { "configs": { "abandon_threshold": 3, ... } }  hoặc { "key": "...", "value": ... }
    public function update(Request $request)
    {
        $configs = $request->input('configs');
        if (! is_array($configs) && $request->filled('key')) {
            $configs = [$request->input('key') => $request->input('value')];
        }
        if (! is_array($configs) || $configs === []) {
            throw ValidationException::withMessages(['configs' => 'Thiếu tham số cần cập nhật']);
        }

        $unknown = array_diff(array_keys($configs), array_keys(self::RULES));
        if ($unknown) {
            throw ValidationException::withMessages(['configs' => 'Tham số không được phép chỉnh: '.implode(', ', $unknown)]);
        }

        $validated = validator($configs, collect(self::RULES)->only(array_keys($configs))->map(fn ($r) => 'required|'.$r)->all())->validate();

        $min = (int) ($validated['suspension_min_days'] ?? SystemConfig::getValue('suspension_min_days'));
        $max = (int) ($validated['suspension_max_days'] ?? SystemConfig::getValue('suspension_max_days'));
        if ($min > $max) {
            throw ValidationException::withMessages(['suspension_min_days' => 'suspension_min_days không được lớn hơn suspension_max_days']);
        }

        foreach ($validated as $key => $value) {
            SystemConfig::setValue($key, (string) $value);
        }

        return $this->index();
    }
}
