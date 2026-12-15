<?php

namespace App\Http\Controllers;

use App\Http\Middleware\RoleMiddleware;
use App\Models\User;
use App\Services\TeacherRegistrationService;
use App\Services\UserSuspensionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

/**
 * Đăng nhập / đăng ký / đăng xuất bằng SESSION của Laravel (guard "web").
 * Logic nghiệp vụ giữ nguyên như Api\AuthController; khác biệt: dùng session + redirect thay vì token + JSON.
 */
class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::where('email', strtolower($data['email']))->first();

        if (! $user || ! Hash::check($data['password'], $user->password_hash)) {
            throw ValidationException::withMessages(['email' => 'Email hoặc mật khẩu không đúng']);
        }
        if (in_array($user->status, ['suspended', 'banned'], true)) {
            // Nội dung đúng với nguyên nhân khóa do admin hoặc cấm — xem UserSuspensionService::noticeFor.
            throw ValidationException::withMessages(['email' => app(UserSuspensionService::class)->noticeFor($user)]);
        }
        if ($message = $user->teacherApprovalMessage()) {
            throw ValidationException::withMessages(['email' => $message]);
        }

        // Không dùng remember-me: đóng trình duyệt phải bắt đăng nhập lại,
        // tránh cookie phiêm cũ làm trộn tài khoản/role.
        Auth::login($user, false);
        $user->tokens()->delete();
        $request->session()->regenerate();

        return redirect()->intended(route(RoleMiddleware::homeRouteFor($user->role)));
    }

    public function showRegister(Request $request)
    {
        return view('auth.register', ['presetRole' => in_array($request->query('role'), ['student', 'teacher'], true) ? $request->query('role') : 'student']);
    }

    // FR-1: Đăng ký (học sinh / gia sư). Admin chỉ được tạo bằng `php artisan admin:create`.
    // Gia sư (R3) nộp thêm: giới thiệu, kinh nghiệm, (môn dạy), ảnh CV, (bằng cấp/chứng chỉ). Học sinh: các trường này bị bỏ qua.
    public function register(Request $request)
    {
        $imageRules = ['file', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:5120']; // kiểm tra cả MIME thật theo nội dung file
        $forTeacher = ['exclude_unless:role,teacher'];

        $data = $request->validate([
            'full_name' => 'required|string|max:255',
            'email' => 'required|email:rfc|max:255|unique:users,email',
            'phone' => 'nullable|string|max:20',
            'password' => ['required', 'string', PasswordRule::min(8), 'confirmed'],
            'role' => 'required|in:student,teacher',
            'terms' => 'accepted',
            'bio' => [...$forTeacher, 'required', 'string', 'min:50', 'max:1000'],
            'experience' => [...$forTeacher, 'required', 'string', 'min:20', 'max:1000'],
            'subjects' => [...$forTeacher, 'nullable', 'string', 'max:255'],
            'cv' => [...$forTeacher, 'required', ...$imageRules],
            'credentials' => [...$forTeacher, 'nullable', 'array', 'max:5'],
            'credentials.*' => [...$forTeacher, ...$imageRules],
        ], [
            'terms.accepted' => 'Cần đồng ý Điều khoản dịch vụ trước khi tạo tài khoản',
            'bio.required' => 'Vui lòng nhập giới thiệu bản thân.',
            'bio.min' => 'Giới thiệu cần ít nhất :min ký tự.',
            'bio.max' => 'Giới thiệu tối đa :max ký tự.',
            'experience.required' => 'Vui lòng nhập kinh nghiệm của bạn.',
            'experience.min' => 'Kinh nghiệm cần ít nhất :min ký tự.',
            'experience.max' => 'Kinh nghiệm tối đa :max ký tự.',
            'subjects.max' => 'Môn dạy tối đa :max ký tự.',
            'cv.required' => 'Vui lòng tải lên ảnh CV.',
            'cv.file' => 'Ảnh CV không hợp lệ.',
            'cv.uploaded' => 'Tải ảnh CV thất bại. Ảnh có thể vượt giới hạn dung lượng của máy chủ.',
            'cv.mimes' => 'Ảnh CV chỉ chấp nhận JPG, PNG hoặc WebP.',
            'cv.mimetypes' => 'Ảnh CV chỉ chấp nhận JPG, PNG hoặc WebP.',
            'cv.max' => 'Ảnh CV tối đa 5 MB.',
            'credentials.max' => 'Tối đa 5 ảnh bằng cấp, chứng chỉ.',
            'credentials.array' => 'Dữ liệu bằng cấp, chứng chỉ không hợp lệ.',
            'credentials.*.file' => 'Ảnh bằng cấp, chứng chỉ không hợp lệ.',
            'credentials.*.uploaded' => 'Tải ảnh bằng cấp, chứng chỉ thất bại. Ảnh có thể vượt giới hạn dung lượng của máy chủ.',
            'credentials.*.mimes' => 'Ảnh bằng cấp, chứng chỉ chỉ chấp nhận JPG, PNG hoặc WebP.',
            'credentials.*.mimetypes' => 'Ảnh bằng cấp, chứng chỉ chỉ chấp nhận JPG, PNG hoặc WebP.',
            'credentials.*.max' => 'Mỗi ảnh bằng cấp, chứng chỉ tối đa 5 MB.',
        ]);

        // User + hồ sơ gia sư + giấy tờ trong 1 transaction: không để lại tài khoản gia sư "mồ côi" thiếu hồ sơ nếu lỗi giữa chừng.
        // File đã ghi lên disk được dọn nếu transaction thất bại.
        $storedFiles = [];
        try {
            $user = DB::transaction(function () use ($data, $request, &$storedFiles) {
                $user = User::create([
                    'full_name' => $data['full_name'],
                    'email' => strtolower($data['email']),
                    'phone' => $data['phone'] ?? null,
                    'password_hash' => Hash::make($data['password']),
                    'role' => $data['role'],
                    'status' => 'active',
                ]);

                // FR-14: đăng ký gia sư -> tạo hồ sơ chờ Admin duyệt (kèm thông tin + giấy tờ đã nộp)
                if ($user->role === 'teacher') {
                    $profile = $user->teacherProfile()->create([
                        'review_status' => 'pending',
                        'bio' => $data['bio'],
                        'experience' => $data['experience'],
                        'subjects' => $data['subjects'] ?? null,
                    ]);
                    app(TeacherRegistrationService::class)->storeDocuments(
                        $profile, $request->file('cv'), array_values($request->file('credentials', [])), $storedFiles
                    );
                }

                return $user;
            });
        } catch (\Throwable $e) {
            foreach ($storedFiles as $path) {
                Storage::disk(TeacherRegistrationService::DISK)->delete($path);
            }
            throw $e;
        }

        if ($user->role === 'teacher') {
            // Cùng hành vi với API: báo Admin có hồ sơ gia sư mới.
            $ns = app(\App\Services\NotificationService::class);
            $ns->notifyAdmins('admin.teacher_pending', 'Có hồ sơ gia sư mới chờ duyệt', $user->full_name.' vừa đăng ký làm gia sư.', null);
            // Thông báo bền trong web cho chính gia sư (chuông thông báo), ngoài thông báo hiện ngay sau khi gửi.
            $ns->notify($user, 'teacher.profile_submitted', 'Hồ sơ của bạn đang chờ admin xem xét',
                'Chúng tôi đã nhận hồ sơ. Kết quả sẽ được thông báo trong web và gửi về email bạn đăng ký.', null);
            app(TeacherRegistrationService::class)->dispatchOcr($user->teacherProfile);
            $notice = 'Hồ sơ của bạn đang chờ admin xem xét. Bạn sẽ nhận email khi hồ sơ được duyệt.';
            $request->session()->flash('success', $notice);

            return $request->expectsJson()
                ? response()->json(['redirect' => route('login')], 201)
                : redirect()->route('login');
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route(RoleMiddleware::homeRouteFor($user->role));
    }

    public function logout(Request $request)
    {
        $user = $request->user();
        if ($user) {
            $user->tokens()->delete();
        }
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')
            ->withHeaders([
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                'Pragma' => 'no-cache',
                'Expires' => '0',
            ]);
    }

    // ------------------------------------------------------------------ Quên / đặt lại mật khẩu
    public function showForgotPassword()
    {
        return view('auth.forgot-password');
    }

    // Luôn trả cùng 1 kết quả (kể cả email không tồn tại, bị giới hạn tần suất hay gửi mail lỗi) để không lộ email nào đã đăng ký.
    public function sendResetLink(Request $request)
    {
        $request->validate(['email' => 'required|email'], [
            'email.required' => 'Vui lòng nhập email đã đăng ký.',
            'email.email' => 'Email chưa đúng định dạng, ví dụ: ban@email.com.',
        ]);

        $email = strtolower($request->input('email'));

        try {
            Password::sendResetLink(['email' => $email]);
        } catch (\Throwable $e) {
            // Lỗi SMTP chỉ ghi log: nếu trả lỗi riêng thì kẻ dò sẽ biết email nào tồn tại.
            Log::error('Gửi mail đặt lại mật khẩu thất bại: '.get_class($e).' - '.$e->getMessage());
        }

        return back()->with('reset_sent', $email);
    }

    public function showResetPassword(Request $request, string $token)
    {
        return view('auth.reset-password', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function resetPassword(Request $request)
    {
        $data = $request->validate([
            'token' => 'required|string',
            'email' => 'required|email',
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'email.required' => 'Vui lòng nhập email.',
            'email.email' => 'Email chưa đúng định dạng.',
            'password.required' => 'Vui lòng nhập mật khẩu mới.',
            'password.min' => 'Mật khẩu mới phải có ít nhất 8 ký tự.',
            'password.confirmed' => 'Mật khẩu nhập lại chưa khớp.',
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
            // Cùng một thông điệp cho token sai / hết hạn / email không khớp (không lộ email nào tồn tại).
            throw ValidationException::withMessages(['token' => 'Liên kết đặt lại mật khẩu không hợp lệ hoặc đã hết hạn.']);
        }

        return redirect()->route('login')->with('success', 'Đặt lại mật khẩu thành công. Hãy đăng nhập bằng mật khẩu mới.');
    }
}
