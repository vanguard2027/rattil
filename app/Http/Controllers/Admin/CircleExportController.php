<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CircleExportService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class CircleExportController extends Controller
{
    public function __construct(private readonly CircleExportService $exports)
    {
    }

    /** PDF export of one circle or the whole center (admin only, PDF only). */
    public function export(Request $request): Response
    {
        $data = $request->validate([
            'scope' => ['required', Rule::in(['circle', 'center'])],
            'circle_id' => ['required_if:scope,circle', 'nullable', 'exists:circles,id'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'sections' => ['required', 'array', 'min:1'],
            'sections.*' => [Rule::in(CircleExportService::SECTION_KEYS)],
        ], [
            'sections.required' => 'اختر قسمًا واحدًا على الأقل للتصدير.',
            'sections.min' => 'اختر قسمًا واحدًا على الأقل للتصدير.',
        ]);

        $scope = $data['scope'];
        $dataset = $this->exports->dataset(
            $scope,
            isset($data['circle_id']) ? (int) $data['circle_id'] : null,
            $data['from'] ?? null,
            $data['to'] ?? null,
            $data['sections'],
        );

        $html = view('admin.circles.export-pdf', [
            'title' => $dataset['title'],
            'period' => $dataset['period'],
            'sections' => $dataset['sections'],
            'exportedAt' => now()->format('Y-m-d H:i'),
            'centerName' => 'رَتِّل — منصة إدارة مركز تحفيظ القرآن',
        ])->render();

        $filename = $scope === 'circle' && $dataset['circle']
            ? 'rattil-circle-'.$dataset['circle']->id.'-export'
            : 'rattil-center-export';
        if (! empty($data['from']) || ! empty($data['to'])) {
            $filename .= '-'.preg_replace('/[^0-9A-Za-z-]/', '', ($data['from'] ?? 'start').'-'.($data['to'] ?? 'end'));
        }

        return $this->renderPdf($html, $filename);
    }

    private function renderPdf(string $html, string $filename): Response
    {
        abort_unless(class_exists(\Mpdf\Mpdf::class), 503, 'مكتبة إنشاء PDF (mPDF) غير متوفرة على الخادم. يلزم رفع مجلد vendor أو تنفيذ composer install.');

        $tempDir = $this->pdfTempDir();

        try {
            $mpdf = new \Mpdf\Mpdf([
                'mode' => 'utf-8',
                'format' => 'A4-L',
                'default_font' => 'dejavusans',
                'default_font_size' => 10,
                'tempDir' => $tempDir,
                'margin_left' => 8,
                'margin_right' => 8,
                'margin_top' => 12,
                'margin_bottom' => 14,
                'autoScriptToLang' => true,
                'autoLangToFont' => true,
            ]);
            $mpdf->SetHTMLFooter('<div style="text-align:center;font-size:8pt;color:#5f7268">{PAGENO} / {nbpg}</div>');
            $mpdf->WriteHTML($html);
            $bytes = $mpdf->Output('', 'S');
        } catch (\Throwable $e) {
            Log::error('Circle PDF export failed', ['exception' => $e]);

            abort(503, 'تعذّر إنشاء ملف PDF على الخادم. حاول لاحقًا أو تواصل مع الإدارة.');
        }

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'.pdf"',
            'Content-Length' => strlen($bytes),
        ]);
    }

    private function pdfTempDir(): string
    {
        foreach ([storage_path('app/mpdf'), sys_get_temp_dir().DIRECTORY_SEPARATOR.'rattil-mpdf'] as $dir) {
            if (! is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            if (is_dir($dir) && is_writable($dir)) {
                return $dir;
            }
        }

        return storage_path('app/mpdf');
    }
}
