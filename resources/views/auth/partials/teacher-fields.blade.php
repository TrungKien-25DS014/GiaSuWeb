{{--
  Phần mở rộng khi chọn vai trò Gia sư. Dùng chung cho trang /register và modal đăng ký (Q3).
  Biến: $p = tiền tố id ('reg' hoặc 'am-reg'). Ẩn + vô hiệu hóa khi chọn Học sinh (nên không gửi lên server) — xem public/js/teacher-register-fields.js.
  Lỗi: vị trí [data-error-for] dùng chung cho lỗi server (trang) và lỗi client/JSON (modal).
--}}
@php
  $errIcon = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>';
  $credErr = $errors->first('credentials') ?: $errors->first('credentials.*');
@endphp
<fieldset class="teacher-fields" data-teacher-fields hidden>
  <legend class="form-label">Hồ sơ gia sư</legend>

  <div class="form-group">
    <label class="form-label" for="{{ $p }}-bio">Giới thiệu bản thân</label>
    <textarea id="{{ $p }}-bio" name="bio" rows="4" class="form-input{{ $errors->has('bio') ? ' form-input--error' : '' }}" maxlength="1200" aria-required="true" placeholder="Bạn là ai, phương pháp dạy, thế mạnh... (50 đến 1000 ký tự)">{{ old('bio') }}</textarea>
    <span class="form-hint" data-count-for="bio" data-min="50" data-max="1000" aria-live="polite"></span>
    <span class="form-error" data-error-for="bio" @unless($errors->has('bio')) hidden @endunless>@if($errors->has('bio')){!! $errIcon !!} {{ $errors->first('bio') }}@endif</span>
  </div>

  <div class="form-group">
    <label class="form-label" for="{{ $p }}-experience">Kinh nghiệm</label>
    <textarea id="{{ $p }}-experience" name="experience" rows="3" class="form-input{{ $errors->has('experience') ? ' form-input--error' : '' }}" maxlength="1200" aria-required="true" placeholder="Nơi từng dạy, thời gian, thành tích... (20 đến 1000 ký tự)">{{ old('experience') }}</textarea>
    <span class="form-hint" data-count-for="experience" data-min="20" data-max="1000" aria-live="polite"></span>
    <span class="form-error" data-error-for="experience" @unless($errors->has('experience')) hidden @endunless>@if($errors->has('experience')){!! $errIcon !!} {{ $errors->first('experience') }}@endif</span>
  </div>

  <div class="form-group">
    <label class="form-label" for="{{ $p }}-subjects">Môn dạy <span class="form-label__optional">(không bắt buộc)</span></label>
    <input id="{{ $p }}-subjects" name="subjects" type="text" maxlength="255" class="form-input{{ $errors->has('subjects') ? ' form-input--error' : '' }}" value="{{ old('subjects') }}" placeholder="Ví dụ: Toán, Vật lý, IELTS">
    <span class="form-error" data-error-for="subjects" @unless($errors->has('subjects')) hidden @endunless>@if($errors->has('subjects')){!! $errIcon !!} {{ $errors->first('subjects') }}@endif</span>
  </div>

  <div class="form-group">
    <label class="form-label" for="{{ $p }}-cv">Ảnh CV</label>
    <input id="{{ $p }}-cv" name="cv" type="file" accept="image/jpeg,image/png,image/webp" class="form-input{{ $errors->has('cv') ? ' form-input--error' : '' }}" aria-required="true" aria-describedby="{{ $p }}-cv-hint">
    <span class="form-hint" id="{{ $p }}-cv-hint">1 ảnh JPG, PNG hoặc WebP, tối đa 5 MB.</span>
    <span class="form-error" data-error-for="cv" @unless($errors->has('cv')) hidden @endunless>@if($errors->has('cv')){!! $errIcon !!} {{ $errors->first('cv') }}@endif</span>
  </div>

  <div class="form-group">
    <label class="form-label" for="{{ $p }}-credentials">Bằng cấp, chứng chỉ <span class="form-label__optional">(nếu có)</span></label>
    <input id="{{ $p }}-credentials" name="credentials[]" type="file" multiple accept="image/jpeg,image/png,image/webp" class="form-input{{ $credErr ? ' form-input--error' : '' }}" aria-describedby="{{ $p }}-cred-hint">
    <span class="form-hint" id="{{ $p }}-cred-hint">Tối đa 5 ảnh JPG, PNG hoặc WebP, mỗi ảnh tối đa 5 MB.</span>
    <span class="form-error" data-error-for="credentials" @unless($credErr) hidden @endunless>@if($credErr){!! $errIcon !!} {{ $credErr }}@endif</span>
  </div>

  <p class="form-hint">Hồ sơ được gửi tới quản trị viên xem xét; kết quả sẽ được gửi về email bạn đăng ký. Nếu biểu mẫu báo lỗi, bạn cần chọn lại các ảnh đã tải.</p>
</fieldset>
