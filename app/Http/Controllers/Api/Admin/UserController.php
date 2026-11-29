<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Enrollment;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Services\UserAdminService;
use App\Services\UserSuspensionService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/** Quản lý tài khoản (học sinh / gia sư / admin): thống kê, tìm kiếm, thêm / sửa / xóa, khóa / mở khóa. */
class UserController extends Controller
{
    private const MAX_SUSPEND_DAYS = 365;

    public function __construct(protected UserAdminService $users) {}

    // GET /admin/users/stats — các thẻ thống kê đầu trang
    public function stats()
    {
        return response()->json($this->users->stats());
    }

    public function index(Request $request)
    {
        $request->validate([
            'role' => 'nullable|in:student,teacher,admin',
            'status' => 'nullable|in:active,suspended,banned',
        ]);

        $users = User::query()
            ->with(['teacherProfile' => fn ($q) => $q->withCount('courses')]) // tránh N+1
            ->when($request->filled('role'), fn ($q) => $q->where('role', $request->role))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.addcslashes($request->q, '%_\\').'%';
                $q->where(fn ($w) => $w->where('full_name', 'like', $term)->orWhere('email', 'like', $term));
            })
            ->latest()
            ->paginate($this->perPage($request));

        $this->users->decorate($users->getCollection());

        return response()->json($users);
    }

    public function show(User $user)
    {
        $user->load(['teacherProfile' => fn ($q) => $q->withCount('courses')]);
        $this->users->decorate([$user]);
        $user->teacherProfile?->makeVisible(TeacherProfile::PRIVATE_FIELDS);
        $user->setAttribute('enrollments_count', Enrollment::where('student_id', $user->id)->count());

        return response()->json($user);
    }

    // PATCH /admin/users/{user}/status
    //   { status: active }                                          — mở khóa thủ công
    //   { status: suspended, reason, duration_days | until }        — khóa có thời hạn (1–365 ngày, hoặc thời điểm cụ thể trong tương lai, tối đa 365 ngày)
    //   { status: banned, reason }                                  — khóa vĩnh viễn
    public function updateStatus(Request $request, User $user, UserSuspensionService $suspensions)
    {
        $data = $request->validate(['status' => 'required|in:active,suspended,banned']);

        abort_if($user->id === $request->user()->id, 422, 'Không thể tự thay đổi trạng thái của chính mình');
        abort_if($user->role === 'admin', 403, 'Không thể thay đổi trạng thái tài khoản admin');

        if ($data['status'] === 'active') {
            $suspensions->lift($user, $request->user());

            return response()->json($this->withSuspension($user->fresh()));
        }

        $rules = ['reason' => ['required', 'string', 'min:5', 'max:1000']];
        if ($data['status'] === 'suspended') {
            $rules['duration_days'] = ['nullable', 'integer', 'between:1,'.self::MAX_SUSPEND_DAYS];
            $rules['until'] = ['nullable', 'date'];
        }
        $extra = $request->validate($rules);

        $reason = trim($extra['reason']);
        if (mb_strlen($reason) < 5) {
            throw ValidationException::withMessages(['reason' => 'Lý do khóa cần tối thiểu 5 ký tự.']);
        }

        $until = null; // banned => vĩnh viễn
        if ($data['status'] === 'suspended') {
            if (! empty($extra['duration_days'])) {
                $until = now()->addDays((int) $extra['duration_days']);
            } elseif (! empty($extra['until'])) {
                $until = Carbon::parse($extra['until'])->timezone(config('app.timezone'));
                if ($until->lessThanOrEqualTo(now())) {
                    throw ValidationException::withMessages(['until' => 'Thời điểm mở khóa phải ở tương lai.']);
                }
                if ($until->greaterThan(now()->addDays(self::MAX_SUSPEND_DAYS)->addMinute())) {
                    throw ValidationException::withMessages(['until' => 'Thời gian khóa tối đa '.self::MAX_SUSPEND_DAYS.' ngày. Muốn lâu hơn hãy chọn khóa vĩnh viễn.']);
                }
            } else {
                throw ValidationException::withMessages(['duration_days' => 'Hãy chọn thời gian khóa hoặc khóa vĩnh viễn.']);
            }
        }

        $suspensions->suspend($user, $request->user(), $reason, $until);

        return response()->json($this->withSuspension($user->fresh()));
    }

    private function withSuspension(User $user): User
    {
        $this->users->decorate([$user]);

        return $user->makeVisible(User::PRIVATE_FIELDS);
    }

    // POST /admin/users — tạo học sinh / gia sư / admin. Chỉ Admin vào được route này (middleware role:admin) và kiểm tra lại tại đây.
    public function store(Request $request)
    {
        abort_unless($request->user()->role === 'admin', 403, 'Chỉ Admin mới được tạo tài khoản');

        $data = $request->validate([
            'full_name' => 'required|string|max:255',
            'email' => 'required|email:rfc|max:255|unique:users,email',
            'phone' => 'nullable|string|max:20',
            'birth_year' => 'nullable|integer|between:1900,'.now()->year,
            'password' => ['required', 'string', Password::min(8)],
            'role' => 'required|in:student,teacher,admin',
            // Hồ sơ gia sư (chỉ dùng khi role = teacher)
            'bio' => 'nullable|string|max:5000',
            'subjects' => 'nullable|string|max:255',
            'experience_years' => 'nullable|integer|between:0,60',
            'review_status' => 'nullable|in:pending,approved',
        ]);

        $profile = $data['role'] === 'teacher'
            ? array_filter(array_intersect_key($data, array_flip(['bio', 'subjects', 'experience_years', 'review_status'])), fn ($v) => $v !== null)
            : [];

        $user = $this->users->create($data, $data['role'], $profile);
        if ($user->teacherProfile) {
            $this->users->notifyReviewChange($user->teacherProfile->load('user'));
        }

        return response()->json($user->load('teacherProfile')->makeVisible(User::PRIVATE_FIELDS), 201);
    }

    // PUT /admin/users/{user} — sửa thông tin (KHÔNG đổi vai trò/trạng thái; mật khẩu để trống = giữ nguyên)
    public function update(Request $request, User $user)
    {
        // Tài khoản admin khác được bảo vệ; admin chỉ sửa được hồ sơ của chính mình.
        abort_if($user->role === 'admin' && $user->id !== $request->user()->id, 403, 'Không thể sửa tài khoản admin khác');

        $data = $request->validate([
            'full_name' => 'sometimes|required|string|max:255',
            'email' => ['sometimes', 'required', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => 'sometimes|nullable|string|max:20',
            'birth_year' => 'sometimes|nullable|integer|between:1900,'.now()->year,
            'password' => ['nullable', 'string', Password::min(8)],
            'bio' => 'sometimes|nullable|string|max:5000',
            'subjects' => 'sometimes|nullable|string|max:255',
            'experience_years' => 'sometimes|nullable|integer|between:0,60',
        ]);

        $updated = DB::transaction(function () use ($user, $data) {
            $updated = $this->users->update($user, $data);
            if ($user->role === 'teacher' && $user->teacherProfile) {
                $user->teacherProfile->update(array_intersect_key($data, array_flip(['bio', 'subjects', 'experience_years'])));
            }

            return $updated;
        });

        return response()->json($updated->load('teacherProfile')->makeVisible(User::PRIVATE_FIELDS));
    }

    // DELETE /admin/users/{user}
    public function destroy(Request $request, User $user)
    {
        $this->users->assertDeletable($user, $request->user());
        $this->users->delete($user);

        return response()->json(['message' => 'Đã xóa tài khoản']);
    }
}
