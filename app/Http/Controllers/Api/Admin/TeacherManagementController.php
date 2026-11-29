<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Services\TeacherApprovalMailer;
use App\Services\UserAdminService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/** Quản lý gia sư: danh sách mọi hồ sơ, thêm / sửa / xóa gia sư. (Duyệt hồ sơ chờ nằm ở TeacherApprovalController.) */
class TeacherManagementController extends Controller
{
    public function __construct(protected UserAdminService $users) {}

    // GET /admin/teachers?status=&q=
    public function index(Request $request)
    {
        $request->validate(['status' => 'nullable|in:pending,approved,rejected']);

        $page = TeacherProfile::with('user')
            ->withCount('courses')
            ->when($request->filled('status'), fn ($q) => $q->where('review_status', $request->status))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.addcslashes($request->q, '%_\\').'%';
                $q->where(fn ($w) => $w->where('subjects', 'like', $term)
                    ->orWhereHas('user', fn ($u) => $u->where('full_name', 'like', $term)->orWhere('email', 'like', $term)));
            })
            ->latest()
            ->paginate($this->perPage($request));

        $page->getCollection()->each(function (TeacherProfile $t) {
            $t->makeVisible(TeacherProfile::PRIVATE_FIELDS);
            $t->user->makeVisible(User::PRIVATE_FIELDS);
        });

        return response()->json($page);
    }

    // POST /admin/teachers — tạo tài khoản gia sư + hồ sơ
    public function store(Request $request)
    {
        $data = $request->validate([
            'full_name' => 'required|string|max:255',
            'email' => 'required|email:rfc|max:255|unique:users,email',
            'phone' => 'nullable|string|max:20',
            'birth_year' => 'nullable|integer|between:1900,'.now()->year,
            'password' => ['required', 'string', Password::min(8)],
            'bio' => 'nullable|string|max:5000',
            'subjects' => 'nullable|string|max:255',
            'experience_years' => 'nullable|integer|between:0,60',
            'review_status' => 'nullable|in:pending,approved,rejected',
        ]);

        $user = $this->users->create($data, 'teacher', array_filter(
            array_intersect_key($data, array_flip(['bio', 'subjects', 'experience_years', 'review_status'])),
            fn ($v) => $v !== null
        ));

        $teacher = $user->teacherProfile->load('user');
        $this->users->notifyReviewChange($teacher);

        return response()->json($teacher->makeVisible(TeacherProfile::PRIVATE_FIELDS), 201);
    }

    // PUT /admin/teachers/{teacher}
    public function update(Request $request, TeacherProfile $teacher)
    {
        $data = $request->validate([
            'full_name' => 'sometimes|required|string|max:255',
            'email' => ['sometimes', 'required', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($teacher->user_id)],
            'phone' => 'sometimes|nullable|string|max:20',
            'birth_year' => 'sometimes|nullable|integer|between:1900,'.now()->year,
            'password' => ['nullable', 'string', Password::min(8)],
            'bio' => 'sometimes|nullable|string|max:5000',
            'subjects' => 'sometimes|nullable|string|max:255',
            'experience_years' => 'sometimes|nullable|integer|between:0,60',
            'review_status' => 'sometimes|in:pending,approved,rejected',
            'review_note' => 'sometimes|nullable|string|max:1000',
        ]);

        // Cùng quy tắc với TeacherApprovalController: khóa dòng, đọc trạng thái trước trong transaction, từ chối phải có lý do.
        [$teacher, $previous] = DB::transaction(function () use ($teacher, $data) {
            $t = TeacherProfile::whereKey($teacher->id)->lockForUpdate()->with('user')->firstOrFail();
            $previous = $t->review_status;
            $target = $data['review_status'] ?? $previous;

            if ($target === 'rejected' && $previous !== 'rejected') {
                $note = trim((string) ($data['review_note'] ?? ''));
                if (mb_strlen($note) < 10 || mb_strlen($note) > 1000) {
                    throw ValidationException::withMessages(['review_note' => 'Từ chối hồ sơ cần nhập lý do từ 10 đến 1000 ký tự.']);
                }
                $data['review_note'] = $note;
            }
            if ($target === 'approved' && $previous !== 'approved' && ! array_key_exists('review_note', $data)) {
                $data['review_note'] = null; // duyệt xong thì xóa ghi chú từ chối cũ (giống đường Duyệt nội dung)
            }

            $this->users->update($t->user, $data);
            $t->update(array_intersect_key($data, array_flip(['bio', 'subjects', 'experience_years', 'review_status', 'review_note'])));

            return [$t, $previous];
        });

        $teacher->refresh()->load('user');
        if ($teacher->review_status !== $previous) {
            $this->users->notifyReviewChange($teacher);
            // Chỉ khi đổi SANG approved / rejected từ trạng thái khác; lưu lại cùng trạng thái không gửi lặp.
            $mailer = app(TeacherApprovalMailer::class);
            if ($teacher->review_status === 'approved') {
                $mailer->sendApproved($teacher);
            } elseif ($teacher->review_status === 'rejected') {
                $mailer->sendRejected($teacher, (string) $teacher->review_note);
            }
        }

        return response()->json($teacher->makeVisible(TeacherProfile::PRIVATE_FIELDS));
    }

    // DELETE /admin/teachers/{teacher}
    public function destroy(Request $request, TeacherProfile $teacher)
    {
        $user = $teacher->user;
        $this->users->assertDeletable($user, $request->user());
        $this->users->delete($user);

        return response()->json(['message' => 'Đã xóa gia sư']);
    }
}
