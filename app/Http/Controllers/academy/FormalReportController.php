<?php

namespace App\Http\Controllers\academy;

use App\Http\Controllers\Controller;
use App\Models\FormalReport;
use App\Models\AdminStudent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use iio\libmergepdf\Merger;
use PdfDecompressor\Normalizer;

class FormalReportController extends Controller
{
    /**
     * Display a listing of formal reports with filtering.
     */
    public function index(Request $request)
    {
        $query = FormalReport::with(['adminStudent:id,name,nickname,nis,image', 'creator:id,name']);

        if ($request->filled('student_id')) {
            $query->where('admin_student_id', $request->student_id);
        }

        if ($request->filled('unit') && in_array($request->unit, ['SD', 'SLTP', 'SLTA'])) {
            $query->where('unit', $request->unit);
        }

        if ($request->filled('academic_year')) {
            $query->where('academic_year', $request->academic_year);
        }

        if ($request->filled('q')) {
            $search = $request->q;
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('semester_label', 'like', "%{$search}%")
                  ->orWhereHas('adminStudent', function ($sq) use ($search) {
                      $sq->where('name', 'like', "%{$search}%")
                         ->orWhere('nis', 'like', "%{$search}%");
                  });
            });
        }

        // Default order: student_id ASC, unit ASC, order_number ASC
        $query->orderBy('admin_student_id', 'asc')
              ->orderBy('unit', 'asc')
              ->orderBy('order_number', 'asc');

        $reports = $query->get();

        return response()->json([
            'count' => $reports->count(),
            'data'  => $reports,
        ]);
    }

    /**
     * Store a newly created formal report.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'admin_student_id' => 'required|exists:admin_students,id',
            'unit'             => 'required|in:SD,SLTP,SLTA',
            'academic_year'    => 'required|string|max:20',
            'semester_label'   => 'required|string|max:100',
            'order_number'     => 'required|integer|min:1',
            'title'            => 'nullable|string|max:255',
            'notes'            => 'nullable|string',
            'file'             => 'required|file|max:25600', // max 25MB
        ]);

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension());
        if ($ext !== 'pdf') {
            return response()->json([
                'message' => 'Berkas harus berupa file PDF (.pdf).',
                'errors'  => ['file' => ['Berkas harus berupa file PDF (.pdf).']]
            ], 422);
        }

        try {
            $file = $request->file('file');
            $originalName = $file->getClientOriginalName();
            $fileSize = $file->getSize();
            $studentId = $validated['admin_student_id'];

            // Prevent accidental double submit within 10 seconds (idempotency protection)
            $existing = FormalReport::where('admin_student_id', $studentId)
                ->where('unit', $validated['unit'])
                ->where('academic_year', $validated['academic_year'])
                ->where('order_number', $validated['order_number'])
                ->where('file_name', $originalName)
                ->where('created_at', '>=', now()->subSeconds(10))
                ->first();

            if ($existing) {
                $existing->load('adminStudent:id,name,nickname,nis,image');
                return response()->json([
                    'message' => 'Dokumen rapor formal berhasil diunggah.',
                    'data'    => $existing,
                ], 200);
            }

            // Store inside storage/app/public/formal_reports/{student_id}
            $path = $file->store("formal_reports/{$studentId}", 'public');

            $report = FormalReport::create([
                'admin_student_id' => $studentId,
                'unit'             => $validated['unit'],
                'academic_year'    => $validated['academic_year'],
                'semester_label'   => $validated['semester_label'],
                'order_number'     => $validated['order_number'],
                'title'            => $validated['title'] ?? null,
                'notes'            => $validated['notes'] ?? null,
                'file_path'        => $path,
                'file_name'        => $originalName,
                'file_size'        => $fileSize,
                'created_by'       => auth()->id(),
            ]);

            $report->load('adminStudent:id,name,nickname,nis,image');

            return response()->json([
                'message' => 'Dokumen rapor formal berhasil diunggah.',
                'data'    => $report,
            ], 201);
        } catch (\Throwable $e) {
            Log::error('FormalReport store error: ' . $e->getMessage());
            return response()->json([
                'message' => 'Gagal menyimpan dokumen rapor: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display the specified formal report.
     */
    public function show($id)
    {
        $report = FormalReport::with(['adminStudent:id,name,nickname,nis,image', 'creator:id,name'])->findOrFail($id);

        return response()->json([
            'data' => $report,
        ]);
    }

    /**
     * Update the specified formal report metadata / file.
     */
    public function update(Request $request, $id)
    {
        $report = FormalReport::findOrFail($id);

        $validated = $request->validate([
            'admin_student_id' => 'required|exists:admin_students,id',
            'unit'             => 'required|in:SD,SLTP,SLTA',
            'academic_year'    => 'required|string|max:20',
            'semester_label'   => 'required|string|max:100',
            'order_number'     => 'required|integer|min:1',
            'title'            => 'nullable|string|max:255',
            'notes'            => 'nullable|string',
            'file'             => 'nullable|file|max:25600',
        ]);

        if ($request->hasFile('file')) {
            $ext = strtolower($request->file('file')->getClientOriginalExtension());
            if ($ext !== 'pdf') {
                return response()->json([
                    'message' => 'Berkas harus berupa file PDF (.pdf).',
                    'errors'  => ['file' => ['Berkas harus berupa file PDF (.pdf).']]
                ], 422);
            }
        }

        try {
            if ($request->hasFile('file')) {
                // Delete old file if exists
                if ($report->file_path && Storage::disk('public')->exists($report->file_path)) {
                    Storage::disk('public')->delete($report->file_path);
                }

                $file = $request->file('file');
                $studentId = $validated['admin_student_id'];
                $path = $file->store("formal_reports/{$studentId}", 'public');

                $report->file_path = $path;
                $report->file_name = $file->getClientOriginalName();
                $report->file_size = $file->getSize();
            }

            $report->admin_student_id = $validated['admin_student_id'];
            $report->unit             = $validated['unit'];
            $report->academic_year    = $validated['academic_year'];
            $report->semester_label   = $validated['semester_label'];
            $report->order_number     = $validated['order_number'];
            $report->title            = $validated['title'] ?? null;
            $report->notes            = $validated['notes'] ?? null;
            $report->save();

            $report->load('adminStudent:id,name,nickname,nis,image');

            return response()->json([
                'message' => 'Data rapor formal berhasil diperbarui.',
                'data'    => $report,
            ]);
        } catch (\Throwable $e) {
            Log::error('FormalReport update error: ' . $e->getMessage());
            return response()->json([
                'message' => 'Gagal memperbarui data rapor: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove the specified formal report.
     */
    public function destroy($id)
    {
        $report = FormalReport::findOrFail($id);

        try {
            if ($report->file_path && Storage::disk('public')->exists($report->file_path)) {
                Storage::disk('public')->delete($report->file_path);
            }

            $report->delete();

            return response()->json([
                'message' => 'Dokumen rapor formal berhasil dihapus.',
            ]);
        } catch (\Throwable $e) {
            Log::error('FormalReport delete error: ' . $e->getMessage());
            return response()->json([
                'message' => 'Gagal menghapus rapor: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Summary grouped by Unit (SD, SLTP, SLTA) for Student UI.
     */
    public function studentSummary($studentId)
    {
        $student = AdminStudent::select('id', 'name', 'nickname', 'nis', 'image')
            ->findOrFail($studentId);

        $reports = FormalReport::where('admin_student_id', $studentId)
            ->orderBy('order_number', 'asc')
            ->get();

        $unitsConfig = [
            'SD' => [
                'code'        => 'SD',
                'name'        => 'Sekolah Dasar/ Madrasah Ibtidaiyah (SD/MI)',
                'level_label' => 'Kelas 1 - 6',
                'color'       => 'error',
                'icon'        => 'tabler-school',
            ],
            'SLTP' => [
                'code'        => 'SLTP',
                'name'        => 'Sekolah Lanjutan Tingkat Pertama (SLTP/SMP)',
                'level_label' => 'Kelas 7 - 9',
                'color'       => 'info',
                'icon'        => 'tabler-building-fortress',
            ],
            'SLTA' => [
                'code'        => 'SLTA',
                'name'        => 'Sekolah Lanjutan Tingkat Atas (SLTA/SMA)',
                'level_label' => 'Kelas 10 - 12',
                'color'       => 'primary',
                'icon'        => 'tabler-certificate',
            ],
        ];

        $grouped = [];
        foreach ($unitsConfig as $code => $meta) {
            $unitReports = $reports->where('unit', $code)->values();
            $grouped[$code] = array_merge($meta, [
                'count'           => $unitReports->count(),
                'has_reports'     => $unitReports->isNotEmpty(),
                'academic_years'  => $unitReports->pluck('academic_year')->unique()->values()->all(),
                'reports'         => $unitReports,
            ]);
        }

        return response()->json([
            'student' => $student,
            'units'   => $grouped,
            'total'   => $reports->count(),
        ]);
    }

    /**
     * Stream merged PDF of all semesters for a specific unit in a new browser tab.
     */
    public function streamMergedPdf(Request $request, $studentId, $unit)
    {
        if (!in_array($unit, ['SD', 'SLTP', 'SLTA'])) {
            return response()->json(['error' => 'Unit tidak valid.'], 400);
        }

        $student = AdminStudent::findOrFail($studentId);

        $reports = FormalReport::where('admin_student_id', $studentId)
            ->where('unit', $unit)
            ->orderBy('order_number', 'asc')
            ->get();

        if ($reports->isEmpty()) {
            return response("Belum ada dokumen rapor formal untuk unit {$unit} siswa ini.", 404, [
                'Content-Type' => 'text/plain',
            ]);
        }

        $cleanStudentName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $student->name);
        $downloadFileName = "Rapor_Formal_{$unit}_{$cleanStudentName}.pdf";

        // If only 1 file exists, stream it directly
        if ($reports->count() === 1) {
            $filePath = Storage::disk('public')->path($reports->first()->file_path);
            if (!file_exists($filePath)) {
                return response('Berkas PDF tidak ditemukan pada server.', 404);
            }

            return response()->file($filePath, [
                'Content-Type'        => 'application/pdf',
                'Content-Disposition' => "inline; filename=\"{$downloadFileName}\"",
            ]);
        }

        // If multiple files, merge them using iio/libmergepdf + pure-PHP Normalizer for PDF 1.5+ compression
        try {
            $merger = new Merger;
            $normalizer = new Normalizer;
            $validFileCount = 0;

            foreach ($reports as $report) {
                $path = Storage::disk('public')->path($report->file_path);
                if (file_exists($path)) {
                    $bytes = file_get_contents($path);
                    if ($bytes === false) {
                        continue;
                    }

                    // Check if file uses PDF 1.5+ compression (/ObjStm or /XRef) which FPDI cannot parse natively
                    if (Normalizer::isCompressed($bytes)) {
                        try {
                            $bytes = $normalizer->normalize($bytes);
                        } catch (\Throwable $normEx) {
                            Log::warning("PdfDecompressor normalizer error for {$report->file_path}: {$normEx->getMessage()}");
                            $cliBytes = $this->decompressWithCliFallback($path);
                            if ($cliBytes !== null) {
                                $bytes = $cliBytes;
                            }
                        }
                    }

                    $merger->addRaw($bytes);
                    $validFileCount++;
                }
            }

            if ($validFileCount === 0) {
                return response('Semua berkas fisik PDF tidak ditemukan pada server.', 404);
            }

            $mergedContent = $merger->merge();

            return response($mergedContent, 200, [
                'Content-Type'        => 'application/pdf',
                'Content-Disposition' => "inline; filename=\"{$downloadFileName}\"",
                'Cache-Control'       => 'public, max-age=3600',
            ]);
        } catch (\Throwable $e) {
            Log::error("Merge PDF Error: {$e->getMessage()}");
            return response("Gagal menggabungkan dokumen PDF: {$e->getMessage()}", 500);
        }
    }

    /**
     * Fallback decompressor using qpdf or Ghostscript if installed on system.
     */
    protected function decompressWithCliFallback(string $path): ?string
    {
        $tempOut = tempnam(sys_get_temp_dir(), 'pdf_norm_');
        if (!$tempOut) {
            return null;
        }

        // Try qpdf
        $qpdfCmd = 'qpdf --decrypt --stream-data=uncompress ' . escapeshellarg($path) . ' ' . escapeshellarg($tempOut);
        @exec($qpdfCmd, $out, $code);
        if ($code === 0 && file_exists($tempOut) && filesize($tempOut) > 0) {
            $content = file_get_contents($tempOut);
            @unlink($tempOut);
            return $content;
        }

        // Try Ghostscript
        $gsCmd = 'gs -sDEVICE=pdfwrite -dCompatibilityLevel=1.4 -dNOPAUSE -dQUIET -dBATCH -sOutputFile=' . escapeshellarg($tempOut) . ' ' . escapeshellarg($path);
        @exec($gsCmd, $out, $code);
        if ($code === 0 && file_exists($tempOut) && filesize($tempOut) > 0) {
            $content = file_get_contents($tempOut);
            @unlink($tempOut);
            return $content;
        }

        @unlink($tempOut);
        return null;
    }
}
