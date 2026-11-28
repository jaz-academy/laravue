<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\AdminStudent;
use App\Models\FormalReport;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use TCPDF;

class FormalReportTest extends TestCase
{
    private function createRealPdf($text, $filename)
    {
        $pdf = new TCPDF();
        $pdf->AddPage();
        $pdf->SetFont('helvetica', '', 12);
        $pdf->Write(0, $text);
        $tempPath = sys_get_temp_dir() . '/' . $filename;
        $pdf->Output($tempPath, 'F');

        return new UploadedFile($tempPath, $filename, 'application/pdf', null, true);
    }

    public function test_formal_report_crud_and_merge()
    {
        Storage::fake('public');
        FormalReport::query()->delete();

        $user = User::first() ?? User::factory()->create();
        $student = AdminStudent::first();

        if (!$student) {
            $student = AdminStudent::create([
                'nis' => 99999,
                'name' => 'Testing Student',
                'nickname' => 'Tester',
                'gender' => 'L',
            ]);
        }

        // 1. Test POST /api/formal-reports with real PDF
        $realPdf1 = $this->createRealPdf('Semester 1 Report', 'sem1.pdf');

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/formal-reports', [
            'admin_student_id' => $student->id,
            'unit' => 'SD',
            'academic_year' => '2024/2025',
            'semester_label' => 'Semester 1',
            'order_number' => 1,
            'title' => 'Rapor Semester 1 SD',
            'notes' => 'Catatan nilai bagus',
            'file' => $realPdf1,
        ]);

        $response->assertStatus(201);
        $reportId = $response->json('data.id');
        $this->assertNotNull($reportId);

        // 2. Test GET /api/formal-reports
        $listResponse = $this->actingAs($user, 'sanctum')->getJson('/api/formal-reports?unit=SD');
        $listResponse->assertStatus(200);
        $this->assertEquals(1, $listResponse->json('count'));

        // 3. Test GET /api/formal-reports-student/{id}
        $summaryResponse = $this->actingAs($user, 'sanctum')->getJson("/api/formal-reports-student/{$student->id}");
        $summaryResponse->assertStatus(200);
        $this->assertEquals(1, $summaryResponse->json('units.SD.count'));

        // 4. Test upload second semester with real PDF
        $realPdf2 = $this->createRealPdf('Semester 2 Report', 'sem2.pdf');
        $this->actingAs($user, 'sanctum')->postJson('/api/formal-reports', [
            'admin_student_id' => $student->id,
            'unit' => 'SD',
            'academic_year' => '2024/2025',
            'semester_label' => 'Semester 2',
            'order_number' => 2,
            'file' => $realPdf2,
        ])->assertStatus(201);

        // 5. Test streaming merged PDF
        $streamResponse = $this->get("/api/formal-reports/stream/{$student->id}/SD");
        $streamResponse->assertStatus(200);
        $this->assertEquals('application/pdf', $streamResponse->headers->get('Content-Type'));
        $this->assertStringContainsString('Rapor_Formal_SD_', $streamResponse->headers->get('Content-Disposition'));
        $this->assertGreaterThan(1000, strlen($streamResponse->getContent()));

        // 6. Test DELETE
        $deleteResponse = $this->actingAs($user, 'sanctum')->deleteJson("/api/formal-reports/{$reportId}");
        $deleteResponse->assertStatus(200);

        echo "\nALL FORMAL REPORT BACKEND TESTS (CRUD + REAL PDF MERGE) PASSED 100%!\n";
    }
}
