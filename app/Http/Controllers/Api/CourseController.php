<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Enrollment;
use App\Services\NotificationService;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class CourseController extends Controller
{
    // FR-2: danh sách khóa học công khai (chỉ khóa published của gia sư đang hoạt động)
    public function index(Request $request)
    {
        $request->validate([
            'sort' => 'nullable|in:newest,rating',
        ]);

        $query = Course::query()
            ->with(['teacher.user'])
            ->withCount(['enrollments as seats_taken' => fn ($q) => $q->whereIn('status', Enrollment::SEAT_STATUSES)])
            ->where('courses.status', 'published')
            ->whereHas('teacher', fn ($q) => $q->where('review_status', 'approved')
                ->whereHas('user', fn ($u) => $u->where('status', 'active')))
            ->when($request->filled('subject'), fn ($q) => $q->where('subject', 'like', '%'.addcslashes($request->subject, '%_\\').'%'))
            ->when($request->filled('teacher_id'), fn ($q) => $q->where('teacher_id', $request->teacher_id));

        match ($request->query('sort', 'newest')) {
            'rating' => $query->orderByDesc(
                DB::table('teacher_profiles')->select('rating_avg_month')->whereColumn('teacher_profiles.id', 'courses.teacher_id')
            )->latest(),
            default => $query->latest(),
        };

        $page = $query->paginate($this->perPage($request, 12));
        $page->getCollection()->transform(fn (Course $c) => $this->withSeats($c));

        return response()->json($page);
    }

    public function show(Request $request, Course $course)
    {
        $viewer = $request->user('sanctum');
        $isOwnerOrAdmin = $viewer && ($viewer->role === 'admin' || $course->teacher()->where('user_id', $viewer->id)->exists());

        // Bản nháp / đã đóng chỉ chủ khóa & admin xem được
        abort_if($course->status !== 'published' && ! $isOwnerOrAdmin, 404);

        // materials: chỉ metadata (file_url/file_path bị ẩn ở model) – nội dung chỉ mở cho học sinh đã được gia sư xác nhận
        $course->load(['teacher.user', 'materials', 'sessions']);
        $course->loadCount(['enrollments as seats_taken' => fn ($q) => $q->whereIn('status', Enrollment::SEAT_STATUSES)]);

        return response()->json($this->withSeats($course));
    }

    /**
     * FR-15: Teacher tạo khóa học và khai báo số buổi live n.
     *
     * Hợp đồng cũ giữ nguyên: chỉ gửi JSON (subject, num_live_sessions...) thì tạo khóa `draft` + các buổi học, trả 201.
     * Hợp đồng mới (modal "Đăng ký môn dạy"): gửi multipart kèm `document_file` / `video_file` / `video_url` và `submit=1`
     * thì KHÓA + BUỔI HỌC + TÀI LIỆU + GỬI DUYỆT là MỘT thao tác nguyên tử: lỗi ở bất kỳ bước nào thì DB rollback,
     * file đã lưu bị xóa, không để lại "bản nháp mồ côi". Bấm hai lần liên tiếp bị chặn bằng khóa theo người dùng.
     */
    public function store(Request $request)
    {
        $teacher = $this->teacherWhoCanTeach($request);
        $data = $this->validated($request);
        $submit = $request->boolean('submit');

        $lock = null;
        $store = Cache::getStore();
        if ($store instanceof LockProvider) {
            $lock = Cache::lock('course-create:'.$request->user()->id, 20);
            abort_if(! $lock->get(), 429, 'Khóa học đang được tạo, vui lòng đợi trong giây lát rồi kiểm tra lại danh sách khóa dạy.');
        }

        $storedPaths = [];
        try {
            $course = DB::transaction(function () use ($request, $teacher, $data, $submit, &$storedPaths) {
                $course = Course::create([
                    'teacher_id' => $teacher->id,
                    'subject' => $data['subject'],
                    'description' => $data['description'] ?? null,
                    'num_live_sessions' => $data['num_live_sessions'],
                    'max_students' => $data['max_students'] ?? null,
                    'status' => 'draft',
                ]);
                $this->buildSessions($course, $data);

                if ($request->hasFile('document_file')) {
                    $this->attachMaterial($course, 'document', $request->file('document_file'), null, $storedPaths);
                }
                if ($request->hasFile('video_file')) {
                    $this->attachMaterial($course, 'video', $request->file('video_file'), null, $storedPaths);
                } elseif (! empty($data['video_url'])) {
                    $this->attachMaterial($course, 'video', null, $data['video_url'], $storedPaths);
                }

                if ($submit) {
                    abort_if($course->hasStarted(), 422, 'Giờ buổi live đầu tiên đã qua, hãy chọn một thời điểm trong tương lai.');
                    $course->update([
                        'approval_status' => Course::APPROVAL_PENDING,
                        'submitted_at' => now(),
                    ]);
                }

                return $course;
            });
        } catch (Throwable $e) {
            // Giao dịch đã rollback; xóa các file đã lưu trước khi lỗi để không có file mồ côi trên disk.
            foreach ($storedPaths as $path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        } finally {
            $lock?->release();
        }

        if ($submit) {
            app(NotificationService::class)->notifyAdmins(
                'admin.course_pending', 'Có khóa học chờ duyệt', 'Khóa "'.$course->subject.'" vừa được gửi duyệt.', route('admin.approvals')
            );
        }

        return response()->json($course->fresh()->load('sessions'), 201);
    }

    /** Lưu 1 tài liệu/video (file hoặc link) vào khóa; ghi lại đường dẫn file để nơi gọi dọn nếu giao dịch lỗi. */
    protected function attachMaterial(Course $course, string $type, ?UploadedFile $file, ?string $url, array &$storedPaths): void
    {
        $attrs = ['type' => $type, 'title' => null, 'downloadable' => $type === 'document'];

        if ($file) {
            $path = $file->store("courses/{$course->id}", 'local');
            $storedPaths[] = $path;
            $attrs += [
                'file_path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
            ];
        } else {
            $attrs['file_url'] = $url;
        }

        $course->materials()->create($attrs);
    }

    public function update(Request $request, Course $course)
    {
        $this->authorizeOwner($request, $course);
        abort_if($course->status === 'draft' && $course->approval_status === Course::APPROVAL_PENDING, 409,
            'Khóa học đang chờ Admin duyệt nên không thể chỉnh sửa. Vui lòng đợi kết quả duyệt.');

        $data = $request->validate([
            'subject' => 'sometimes|required|string|max:255',
            'description' => 'sometimes|nullable|string|max:5000',
            'max_students' => 'sometimes|nullable|integer|min:1|max:10000',
            'num_live_sessions' => 'sometimes|required|integer|min:1|max:100',
            'first_session_at' => 'sometimes|date|after:now',
            'sessions' => 'sometimes|array|min:1|max:100',
            'sessions.*.scheduled_at' => 'required_with:sessions|date|after:now',
            'sessions.*.title' => 'nullable|string|max:255',
        ]);

        $structural = array_intersect_key($data, array_flip(['num_live_sessions', 'first_session_at', 'sessions']));

        DB::transaction(function () use ($course, $data, $structural) {
            $course = Course::whereKey($course->id)->lockForUpdate()->firstOrFail();

            if ($structural) {
                // Đổi số buổi/lịch chỉ khi chưa có ai đăng ký: tránh làm lệch lịch học của học sinh cũ
                abort_if($course->enrollments()->whereNotIn('status', ['cancelled', 'rejected'])->exists(), 409,
                    'Khóa học đã có học sinh, không thể đổi số buổi / lịch. Có thể dùng PATCH /course-sessions/{id} để đổi giờ từng buổi.');

                $n = $data['num_live_sessions'] ?? $course->num_live_sessions;
                $course->fill(['num_live_sessions' => $n]);
                $course->save();

                $course->sessions()->delete();
                $this->buildSessions($course, [...$data, 'num_live_sessions' => $n]);
            }

            $course->update(array_intersect_key($data, array_flip(['subject', 'description', 'max_students'])));
        });

        return response()->json($course->fresh('sessions'));
    }

    /**
     * Gia sư GỬI DUYỆT khóa học (giữ tên route /publish để tương thích client cũ). Gia sư KHÔNG tự công khai được:
     * khóa chỉ chuyển sang published khi Admin duyệt (Api\Admin\CourseApprovalController@approve).
     */
    public function publish(Request $request, Course $course)
    {
        $this->authorizeOwner($request, $course);
        $this->teacherWhoCanTeach($request);

        $course = DB::transaction(function () use ($course) {
            // Khóa dòng để 2 request gửi duyệt đồng thời không tạo trạng thái sai.
            $c = Course::whereKey($course->id)->lockForUpdate()->firstOrFail();

            abort_if($c->approval_status === Course::APPROVAL_PENDING && $c->status === 'draft', 409, 'Khóa học đã được gửi duyệt, đang chờ Admin xử lý');
            abort_if($c->status !== 'draft', 409, 'Chỉ khóa học nháp mới gửi duyệt được');
            abort_if($c->hasStarted(), 409, 'Lịch buổi đầu tiên đã qua, hãy cập nhật lịch trước khi gửi duyệt');

            $c->update([
                'approval_status' => Course::APPROVAL_PENDING,
                'submitted_at' => now(),
                'reviewed_by' => null,
                'reviewed_at' => null,
                'rejection_reason' => null,
            ]);

            return $c;
        });

        app(NotificationService::class)->notifyAdmins(
            'admin.course_pending', 'Có khóa học chờ duyệt', 'Khóa "'.$course->subject.'" vừa được gửi duyệt.', route('admin.approvals')
        );

        return response()->json($course->fresh());
    }

    public function unpublish(Request $request, Course $course)
    {
        $this->authorizeOwner($request, $course);

        abort_if($course->status !== 'published', 409, 'Khóa học chưa được xuất bản');
        abort_if($course->seatsTaken() > 0, 409, 'Khóa học đang có học sinh đăng ký, không thể gỡ');

        $course->update(['status' => 'draft', 'approval_status' => Course::APPROVAL_NONE]);

        return response()->json($course);
    }

    // Ảnh đại diện khóa học — cột MỚI thumbnail_url (mục 5.1). Public disk vì hiển thị trực tiếp trên grid, không cần bảo mật.
    public function uploadThumbnail(Request $request, Course $course)
    {
        $this->authorizeOwner($request, $course);

        $request->validate(['file' => 'required|image|max:5120']); // 5MB

        $oldUrl = $course->thumbnail_url;
        $path = $request->file('file')->store("courses/{$course->id}/thumbnail", 'public');

        try {
            $course->update(['thumbnail_url' => Storage::disk('public')->url($path)]);
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($path);
            throw $e;
        }

        // Dọn ảnh cũ do hệ thống tạo (chỉ trong thư mục thumbnail của chính khóa này) để không tích file mồ côi.
        $prefix = "courses/{$course->id}/thumbnail/";
        $oldPath = $oldUrl ? ltrim((string) parse_url($oldUrl, PHP_URL_PATH), '/') : null;
        if ($oldPath && ($pos = strpos($oldPath, $prefix)) !== false) {
            $oldKey = substr($oldPath, $pos);
            if ($oldKey !== $path) {
                Storage::disk('public')->delete($oldKey);
            }
        }

        return response()->json($course->fresh());
    }

    // Khóa học của chính gia sư (mọi trạng thái) kèm số học sinh
    public function mine(Request $request)
    {
        $teacher = $this->teacherOf($request);

        $courses = $teacher->courses()
            ->withCount([
                'enrollments as pending_count' => fn ($q) => $q->awaitingTeacher(),
                'enrollments as active_count' => fn ($q) => $q->where('status', 'active'),
                'enrollments as abandoned_count' => fn ($q) => $q->where('status', 'abandoned'),
                'sessions as missed_sessions' => fn ($q) => $q->where('status', 'missed'),
                'sessions as completed_sessions' => fn ($q) => $q->where('status', 'completed'),
            ])
            ->latest()
            ->paginate($this->perPage($request));

        return response()->json($courses);
    }

    protected function authorizeOwner(Request $request, Course $course): void
    {
        abort_if($course->teacher->user_id !== $request->user()->id, 403, 'Không phải khóa học của bạn');
    }

    protected function validated(Request $request): array
    {
        return $request->validate([
            'subject' => 'required|string|max:255',
            'description' => 'nullable|string|max:5000',
            'num_live_sessions' => 'required|integer|min:1|max:100',
            'max_students' => 'nullable|integer|min:1|max:10000',
            'first_session_at' => 'nullable|date|after:now',
            'sessions' => 'nullable|array|min:1|max:100',
            'sessions.*.scheduled_at' => 'required_with:sessions|date|after:now',
            'sessions.*.title' => 'nullable|string|max:255',
            // Đăng ký môn dạy một bước (xem store()): các trường này đều không bắt buộc.
            'submit' => 'nullable|boolean',
            'document_file' => ['nullable', 'file', 'mimes:'.CourseMaterialController::DOC_MIMES, 'max:51200'],
            'video_file' => ['nullable', 'file', 'mimes:'.CourseMaterialController::VIDEO_MIMES, 'max:1048576'],
            'video_url' => 'nullable|url:http,https|max:2048',
        ], [
            'first_session_at.after' => 'Giờ buổi live đầu tiên phải ở tương lai.',
            'sessions.*.scheduled_at.after' => 'Giờ của mỗi buổi live phải ở tương lai.',
            'document_file.mimes' => 'File tài liệu phải thuộc một trong các định dạng: pdf, doc, docx, ppt, pptx, xls, xlsx, txt, zip, rar, png, jpg, jpeg.',
            'document_file.max' => 'File tài liệu quá lớn (tối đa 50 MB).',
            'document_file.uploaded' => 'Không tải được file tài liệu lên máy chủ (có thể quá dung lượng cho phép).',
            'video_file.mimes' => 'File video phải là mp4, webm, mov hoặc mkv.',
            'video_file.max' => 'File video quá lớn (tối đa 1 GB).',
            'video_file.uploaded' => 'Không tải được file video lên máy chủ (có thể quá dung lượng cho phép).',
            'video_url.url' => 'Link video phải bắt đầu bằng http:// hoặc https://.',
        ]);
    }

    /**
     * Tạo n buổi live. Lịch lấy từ `sessions[]` (phải đủ n buổi) hoặc mặc định mỗi tuần 1 buổi từ `first_session_at`
     * (mặc định 7 ngày nữa).
     */
    protected function buildSessions(Course $course, array $data): void
    {
        $n = (int) $data['num_live_sessions'];

        if (! empty($data['sessions'])) {
            abort_if(count($data['sessions']) !== $n, 422, "Cần đúng {$n} buổi trong lịch học (sessions).");
            $slots = collect($data['sessions'])->sortBy(fn ($slot) => $this->appTime($slot['scheduled_at'])->getTimestamp())->values()->all();
        } else {
            $start = isset($data['first_session_at']) ? $this->appTime($data['first_session_at']) : now()->addDays(7);
            $slots = collect(range(0, $n - 1))->map(fn ($i) => ['scheduled_at' => $start->copy()->addWeeks($i)])->all();
        }

        foreach ($slots as $i => $slot) {
            $course->sessions()->create([
                'session_no' => $i + 1,
                'title' => $slot['title'] ?? null,
                'scheduled_at' => $this->appTime($slot['scheduled_at']),
                'status' => 'scheduled',
            ]);
        }
    }

    /**
     * Chuỗi thời gian từ trình duyệt thường là ISO UTC ("...Z"). Eloquent lưu đúng "giờ trên tờ lịch" của đối tượng Carbon,
     * nên phải quy đổi về múi giờ ứng dụng trước khi lưu, nếu không giờ buổi học sẽ lệch (VD 19:00 -> 12:00).
     */
    protected function appTime($value): Carbon
    {
        return Carbon::parse($value)->setTimezone(config('app.timezone'));
    }

    protected function withSeats(Course $course): Course
    {
        $taken = $course->seats_taken ?? $course->seatsTaken();
        $course->setAttribute('seats_left', $course->max_students === null ? null : max(0, $course->max_students - $taken));
        $course->makeHidden('seats_taken');

        return $course;
    }
}
