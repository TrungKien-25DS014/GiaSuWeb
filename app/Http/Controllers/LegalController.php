<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

/**
 * Điều khoản dịch vụ / Chính sách bảo mật. Nội dung nằm MỘT nơi (resources/views/legal/partials/*-content.blade.php),
 * dùng chung cho trang riêng (/terms, /privacy) và modal (nạp qua ?fragment=1).
 */
class LegalController extends Controller
{
    public function terms(Request $request)
    {
        return $this->render($request, 'terms', 'Điều khoản dịch vụ');
    }

    public function privacy(Request $request)
    {
        return $this->render($request, 'privacy', 'Chính sách bảo mật');
    }

    private function render(Request $request, string $doc, string $title)
    {
        if ($request->boolean('fragment')) {
            return response()->view("legal.partials.$doc-content")->header('Cache-Control', 'no-cache');
        }

        return view('legal.page', ['doc' => $doc, 'title' => $title]);
    }
}
