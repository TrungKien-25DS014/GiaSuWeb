{{-- Hình minh họa nhẹ (SVG nội tuyến) cho banner khóa học theo môn học. Biến truyền vào: $subject (string). --}}
@php $key = \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii((string) ($subject ?? ''))); @endphp
<svg class="sh-art" viewBox="0 0 120 80" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
  @if(str_contains($key, 'toan'))
    <rect x="22" y="12" width="76" height="56" rx="10" opacity=".35"/>
    <path d="M40 30h20M50 20v20M72 30h18M40 54h20M72 48h18M72 58h18"/>
  @elseif(str_contains($key, 'anh'))
    <path d="M24 18h56a8 8 0 0 1 8 8v22a8 8 0 0 1-8 8H52l-14 12V56h-14a8 8 0 0 1-8-8V26a8 8 0 0 1 8-8Z" opacity=".35"/>
    <path d="M40 46l8-20 8 20M43 40h10M68 32h14M75 32v14"/>
  @elseif(str_contains($key, 'lap trinh'))
    <rect x="16" y="14" width="88" height="52" rx="10" opacity=".35"/>
    <path d="M44 30l-12 10 12 10M76 30l12 10-12 10M65 26l-10 28"/>
  @elseif(str_contains($key, 'vat ly'))
    <circle cx="60" cy="40" r="7"/>
    <ellipse cx="60" cy="40" rx="38" ry="14" opacity=".45"/>
    <ellipse cx="60" cy="40" rx="38" ry="14" transform="rotate(60 60 40)" opacity=".45"/>
    <ellipse cx="60" cy="40" rx="38" ry="14" transform="rotate(120 60 40)" opacity=".45"/>
  @else
    <path d="M60 22c-8-6-22-8-34-4v42c12-4 26-2 34 4 8-6 22-8 34-4V18c-12-4-26-2-34 4Z" opacity=".35"/>
    <path d="M60 22v42"/>
  @endif
</svg>
