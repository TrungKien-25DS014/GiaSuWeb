<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\UserSuspensionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    // FR-1: Đăng ký (học sinh / gia sư). Admin chỉ được tạo bằng `php artisan admin:create`.
    public function register(Request $request)
    {
        $data = $request->validate([
            'full_name' => 'required|string|max:255',
            'email' => 'required|email:rfc|max:255|unique:users,email',
            'phone' => 'nullable|string|max:20',
            'password' => ['required', 'string', PasswordRule::min(8), 'confirmed'],
            'role' => 'required|in:student,teacher',
            'birth_year' => 'nullable|integer|between:1900,'.now()->year,
        ]);

        // User + hồ sơ gia sư trong 1 transaction (không để lại tài khoản gia sư thiếu hồ sơ).
        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'full_name' => $data['full_name'],
                'email' => strtolower($data['email']),
                'phone' => $data['phone'] ?? null,
                'password_hash' => Hash::make($data['password']),
                'role' => $data['role'],
                'birth_year' => $data['birth_year'] ?? null,
                'status' => 'active',
            ]);

            // FR-14: đăng ký gia sư -> tạo hồ sơ chờ Admin duyệt
            if ($user->role === 'teacher') {
                $user->teacherProfile()->create(['review_status' => 'pending']);
            }

            return $user;
        });

        if ($user->role === 'teacher') {
            app(\App\Services\NotificationService::class)->notifyAdmins(
                'admin.teacher_pending', 'Có hồ sơ gia sư mới chờ duyệt', $user->full_name.' vừa đăng ký làm gia sư.', null
            );

            return response()->json(['user' => $user->toOwnerArray(), 'message' => $user->teacherApprovalMessage()], 201);
        }

        return response()->json([
            'user' => $user->toOwnerArray(),
            'token' => $user->createToken('api-token')->plainTextToken,
        ], 201);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::where('email', strtolower($data['email']))->first();

        if (! $user || ! Hash::check($data['password'], $user->password_hash)) {
            return response()->json(['message' => 'Email hoặc mật khẩu không đúng'], 401);
        }

        if (in_array($user->status, ['suspended', 'banned'], true)) {
            return response()->json(['message' => app(UserSuspensionService::class)->noticeFor($user)], 403);
        }
        if ($message = $user->teacherApprovalMessage()) {
            return response()->json(['message' => $message], 403);
        }

        return response()->json([
            'user' => $user->toOwnerArray(),
            'token' => $user->createToken('api-token')->plainTextToken,
        ]);
    }

    public function logout(Request $request)
    {
        $token = $request->user()->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->json(['message' => 'Đã đăng xuất']);
    }

    public function me(Request $request)
    {
        return response()->json($request->user()->toOwnerArray());
    }

    public function updateMe(Request $request)
    {
        $data = $request->validate([
            'full_name' => 'sometimes|required|string|max:255',
            'phone' => 'sometimes|nullable|string|max:20',
            'avatar_url' => 'sometimes|nullable|url|max:2048',
            'birth_year' => 'sometimes|nullable|integer|between:1900,'.now()->year,
        ]);

        $request->user()->update($data);

        return response()->json($request->user()->fresh()->toOwnerArray());
    }

    public function changePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => 'required|string',
            'password' => ['required', 'string', PasswordRule::min(8), 'confirmed', 'different:current_password'],
        ]);

        $user = $request->user();

        if (! Hash::check($data['current_password'], $user->password_hash)) {
            return response()->json(['message' => 'Mật khẩu hiện tại không đúng'], 422);
        }

        $user->update(['password_hash' => Hash::make($data['password'])]);
        // Đăng xuất mọi thiết bị khác
        $current = $user->currentAccessToken();
        $user->tokens()->when($current instanceof PersonalAccessToken, fn ($q) => $q->where('id', '!=', $current->id))->delete();

        return response()->json(['message' => 'Đã đổi mật khẩu']);
    }

    // Luôn trả cùng 1 thông điệp để không lộ email nào đã đăng ký
    public function forgotPassword(Request $request)
    {
        $request->validate(['email' => 'required|email']);

        try {
            Password::sendResetLink(['email' => strtolower($request->email)]);
        } catch (\Throwable $e) {
            Log::error('Gửi mail đặt lại mật khẩu thất bại: '.get_class($e).' - '.$e->getMessage()); // không lộ qua mã lỗi
        }

        return response()->json(['message' => 'Nếu email tồn tại, chúng tôi đã gửi hướng dẫn đặt lại mật khẩu.']);
    }

    public function resetPassword(Request $request)
    {
        $data = $request->validate([
            'token' => 'required|string',
            'email' => 'required|email',
            'password' => ['required', 'string', PasswordRule::min(8), 'confirmed'],
        ]);

        $status = Password::reset(
            [...$data, 'email' => strtolower($data['email']), 'password_confirmation' => $request->password_confirmation],
            function (User $user, string $password) {
                $user->forceFill([
                    'password_hash' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();
                $user->tokens()->delete();
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json(['message' => 'Token không hợp lệ hoặc đã hết hạn'], 422);
        }

        return response()->json(['message' => 'Đã đặt lại mật khẩu. Vui lòng đăng nhập.']);
    }
}
