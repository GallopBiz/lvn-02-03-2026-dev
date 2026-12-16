<?php

namespace App\Http\Controllers\backend;

use App\Http\Controllers\Controller;
use App\Services\IdCard\IdCardFormatRegistry;
use App\Services\IdCard\StudentIdCardDataService;
use App\Services\IdCard\StudentPhotoService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class StudentIdCardController extends Controller
{
    public function __construct(
        private readonly IdCardFormatRegistry $registry,
        private readonly StudentIdCardDataService $dataService,
        private readonly StudentPhotoService $photoService
    ) {
    }

    public function index(Request $request)
    {
        $formats = $this->registry->all();
        $format = $this->registry->get($request->query('format'));
        $cardConfig = $this->registry->resolveConfig($format, $request->all());

        $sessions = $this->dataService->availableSessions();
        $academicSession = trim((string) $request->query('academic_session', ''));
        if ($academicSession === '') {
            $academicSession = $this->dataService->activeSessionName();
        }

        $className = trim((string) $request->query('class_name', ''));
        $sectionName = trim((string) $request->query('section_name', ''));
        $studentId = $request->query('student_id') ? (int) $request->query('student_id') : null;
        $scholarNo = trim((string) $request->query('scholar_no', ''));
        $search = trim((string) $request->query('search', ''));

        $excludedIds = $this->dataService->getExcludedStudentIds($academicSession);
        $excludedCount = count($excludedIds);

        $classes = $this->dataService->getClasses($academicSession);
        $sections = $this->dataService->getSections($className ?: null, $academicSession);
        $studentDropdownOptions = $this->dataService->getStudentDropdownOptions(
            $className ?: null,
            $sectionName ?: null,
            $academicSession
        )->reject(fn ($opt) => in_array((int) $opt['id'], $excludedIds, true))->values();

        $hasFilter = ($className !== '' || $sectionName !== '' || $studentId !== null || $scholarNo !== '' || $search !== '' || $request->boolean('show_all'));

        $students = $hasFilter
            ? $this->dataService->searchStudents([
                'academic_session' => $academicSession,
                'class_name' => $className,
                'section_name' => $sectionName,
                'student_id' => $studentId,
                'scholar_no' => $scholarNo,
                'search' => $search,
            ])->reject(fn ($stu) => in_array((int) $stu['id'], $excludedIds, true))->values()
            : collect();

        $availableLogos = $this->dataService->availableLogos();
        $availableSignatures = $this->dataService->availableSignatures();
        $schoolAssets = $this->dataService->resolveSchoolAssets(
            false,
            $cardConfig['logo_path'] ?? null,
            $cardConfig['signature_path'] ?? null
        );

        return view('backend.id_cards.index', compact(
            'formats',
            'format',
            'cardConfig',
            'sessions',
            'academicSession',
            'classes',
            'sections',
            'studentDropdownOptions',
            'students',
            'excludedCount',
            'hasFilter',
            'className',
            'sectionName',
            'studentId',
            'scholarNo',
            'search',
            'availableLogos',
            'availableSignatures',
            'schoolAssets'
        ));
    }

    public function uploadLogo(Request $request)
    {
        $request->validate([
            'logo_file' => 'required|image|mimes:png,jpg,jpeg,webp|max:2048',
        ]);

        $file = $request->file('logo_file');
        $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
        $fileName = 'id_logo_' . date('YmdHis') . '_' . substr(bin2hex(random_bytes(4)), 0, 8) . '.' . $ext;
        $dir = storage_path('app/public/id_card_logos');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $file->move($dir, $fileName);

        $relativePath = 'storage/id_card_logos/' . $fileName;
        $format = $this->registry->get($request->input('format'));
        $this->registry->saveConfig($format, ['logo_path' => $relativePath]);
        $assets = $this->dataService->resolveSchoolAssets(false, $relativePath);

        return response()->json([
            'logo_path' => $relativePath,
            'logo_url' => $assets['logo_src'],
            'label' => 'Uploaded: ' . $fileName,
        ]);
    }

    public function uploadSignature(Request $request)
    {
        $request->validate([
            'signature_file' => 'required|image|mimes:png,jpg,jpeg,webp|max:2048',
        ]);

        $file = $request->file('signature_file');
        $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
        $fileName = 'id_sig_' . date('YmdHis') . '_' . substr(bin2hex(random_bytes(4)), 0, 8) . '.' . $ext;
        $dir = storage_path('app/public/id_card_signatures');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $file->move($dir, $fileName);

        $relativePath = 'storage/id_card_signatures/' . $fileName;
        $format = $this->registry->get($request->input('format'));
        $this->registry->saveConfig($format, ['signature_path' => $relativePath]);
        $assets = $this->dataService->resolveSchoolAssets(false, null, $relativePath);

        return response()->json([
            'signature_path' => $relativePath,
            'signature_url' => $assets['signature_src'],
            'label' => 'Uploaded: ' . $fileName,
        ]);
    }

    public function uploadStudentPhoto(Request $request)
    {
        $request->validate([
            'student_id' => 'required|integer|min:1',
            'photo' => 'required|image|mimes:jpg,jpeg,png|max:5120',
            'academic_session' => 'nullable|string|max:30',
        ]);

        try {
            $result = $this->photoService->uploadIndividualPhoto(
                (int) $request->input('student_id'),
                $request->file('photo'),
                $request->input('academic_session')
            );

            return response()->json([
                'success' => true,
                'message' => 'Student photograph updated successfully.',
                'data' => $result,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage() ?: 'Failed to upload student photograph.',
            ], 422);
        }
    }

    public function bulkUploadStudentPhotos(Request $request)
    {
        $request->validate([
            'photos_zip' => 'required|file|mimes:zip|max:51200',
            'academic_session' => 'nullable|string|max:30',
        ]);

        try {
            $summary = $this->photoService->bulkUploadFromZip(
                $request->file('photos_zip'),
                $request->input('academic_session')
            );

            return response()->json([
                'success' => true,
                'message' => "{$summary['uploaded_count']} photo(s) uploaded successfully.",
                'summary' => $summary,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage() ?: 'Bulk photo upload failed.',
            ], 422);
        }
    }

    public function saveSettings(Request $request)
    {
        $format = $this->registry->get($request->input('format'));
        $saved = $this->registry->saveConfig($format, $request->all());

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'ID Card settings & logo saved successfully for future use.',
                'config' => $saved,
            ]);
        }

        return redirect()->route('student-id-cards.index', [
            'format' => $format->key(),
            'academic_session' => $request->input('academic_session', $this->dataService->activeSessionName()),
        ])->with('success', 'ID Card settings & logo saved successfully for future use.');
    }

    public function resetSettings(Request $request)
    {
        $format = $this->registry->get($request->input('format'));
        $defaults = $this->registry->resetConfig($format);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'ID Card settings reset to defaults.',
                'config' => $defaults,
            ]);
        }

        return redirect()->route('student-id-cards.index', [
            'format' => $format->key(),
            'academic_session' => $request->input('academic_session', $this->dataService->activeSessionName()),
        ])->with('success', 'ID Card settings reset to defaults.');
    }

    public function sectionsByClass(Request $request)
    {
        $academicSession = trim((string) $request->query('academic_session', '')) ?: $this->dataService->activeSessionName();
        $className = trim((string) $request->query('class_name', ''));
        $excludedIds = $this->dataService->getExcludedStudentIds($academicSession);

        $sections = $this->dataService->getSections($className ?: null, $academicSession);
        $studentOptions = $this->dataService->getStudentDropdownOptions($className ?: null, null, $academicSession)
            ->reject(fn ($opt) => in_array((int) $opt['id'], $excludedIds, true))
            ->values();

        return response()->json([
            'sections' => $sections->values(),
            'students' => $studentOptions->values(),
        ]);
    }

    public function deleteStudents(Request $request)
    {
        $academicSession = trim((string) $request->input('academic_session', '')) ?: $this->dataService->activeSessionName();
        $studentIds = $this->extractStudentIds($request);

        if (empty($studentIds)) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Please select at least one student to delete.',
                ], 422);
            }

            return back()->with('error', 'Please select at least one student to delete.');
        }

        $allExcluded = $this->dataService->excludeStudentIds($academicSession, $studentIds);
        $removedCount = count($studentIds);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'removed_ids' => $studentIds,
                'removed_count' => $removedCount,
                'excluded_count' => count($allExcluded),
                'message' => "{$removedCount} student(s) removed from the ID Card list.",
            ]);
        }

        return back()->with('success', "{$removedCount} student(s) removed from the ID Card list.");
    }

    public function restoreStudents(Request $request)
    {
        $academicSession = trim((string) $request->input('academic_session', '')) ?: $this->dataService->activeSessionName();
        $this->dataService->restoreExcludedStudents($academicSession);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'All removed students restored to the ID Card list.',
            ]);
        }

        return back()->with('success', 'All removed students restored to the ID Card list.');
    }

    public function preview(Request $request)
    {
        $format = $this->registry->get($request->input('format'));
        $cardConfig = $this->registry->resolveConfig($format, $request->all());
        $academicSession = trim((string) $request->input('academic_session', '')) ?: $this->dataService->activeSessionName();

        $studentIds = $this->extractStudentIds($request);
        if (empty($studentIds)) {
            return redirect()->route('student-id-cards.index', [
                'academic_session' => $academicSession,
                'format' => $format->key(),
            ])->with('error', 'Please select at least one student to preview or generate ID cards.');
        }

        $students = $this->dataService->getStudentsByIds($studentIds, $academicSession, false);
        if ($students->isEmpty()) {
            return redirect()->route('student-id-cards.index', [
                'academic_session' => $academicSession,
                'format' => $format->key(),
            ])->with('error', 'No matching student records were found for the selected academic session.');
        }

        $layoutMode = $request->input('layout_mode');
        if (!in_array($layoutMode, ['a4', 'card'], true)) {
            $layoutMode = $students->count() === 1 ? 'card' : 'a4';
        }

        $dimensions = $format->dimensions();
        $schoolAssets = $this->dataService->resolveSchoolAssets(
            false,
            $cardConfig['logo_path'] ?? null,
            $cardConfig['signature_path'] ?? null
        );
        $isPdf = false;

        return view('backend.id_cards.preview', compact(
            'format',
            'cardConfig',
            'dimensions',
            'students',
            'studentIds',
            'academicSession',
            'layoutMode',
            'schoolAssets',
            'isPdf'
        ));
    }

    public function previewSingleFragment(Request $request)
    {
        $format = $this->registry->get($request->input('format'));
        $cardConfig = $this->registry->resolveConfig($format, $request->all());
        $academicSession = trim((string) $request->input('academic_session', '')) ?: $this->dataService->activeSessionName();
        $studentIds = $this->extractStudentIds($request);

        if (empty($studentIds)) {
            return response('<div class="alert alert-warning mb-0">No student selected.</div>', 422);
        }

        $students = $this->dataService->getStudentsByIds([$studentIds[0]], $academicSession, false);
        if ($students->isEmpty()) {
            return response('<div class="alert alert-warning mb-0">Student record not found.</div>', 404);
        }

        $student = $students->first();
        $dimensions = $format->dimensions();
        $schoolAssets = $this->dataService->resolveSchoolAssets(
            false,
            $cardConfig['logo_path'] ?? null,
            $cardConfig['signature_path'] ?? null
        );
        $isPdf = false;

        return view($format->cardView(), compact(
            'format',
            'cardConfig',
            'dimensions',
            'student',
            'schoolAssets',
            'isPdf'
        ));
    }

    public function downloadPdf(Request $request)
    {
        $format = $this->registry->get($request->input('format'));
        $cardConfig = $this->registry->resolveConfig($format, $request->all());
        $academicSession = trim((string) $request->input('academic_session', '')) ?: $this->dataService->activeSessionName();

        $studentIds = $this->extractStudentIds($request);
        if (empty($studentIds)) {
            return redirect()->route('student-id-cards.index', [
                'academic_session' => $academicSession,
                'format' => $format->key(),
            ])->with('error', 'Please select at least one student to download ID cards PDF.');
        }

        $students = $this->dataService->getStudentsByIds($studentIds, $academicSession, true);
        if ($students->isEmpty()) {
            return redirect()->route('student-id-cards.index', [
                'academic_session' => $academicSession,
                'format' => $format->key(),
            ])->with('error', 'No matching student records were found.');
        }

        $layoutMode = $request->input('layout_mode');
        if (!in_array($layoutMode, ['a4', 'card'], true)) {
            $layoutMode = $students->count() === 1 ? 'card' : 'a4';
        }

        $dimensions = $format->dimensions();
        $schoolAssets = $this->dataService->resolveSchoolAssets(
            true,
            $cardConfig['logo_path'] ?? null,
            $cardConfig['signature_path'] ?? null
        );
        $isPdf = true;

        $pdf = Pdf::loadView('backend.id_cards.pdf', compact(
            'format',
            'cardConfig',
            'dimensions',
            'students',
            'academicSession',
            'layoutMode',
            'schoolAssets',
            'isPdf'
        ));

        if ($layoutMode === 'card') {
            $ptPerMm = 72 / 25.4;
            $widthPt = round($dimensions['width_mm'] * $ptPerMm, 4);
            $heightPt = round($dimensions['height_mm'] * $ptPerMm, 4);
            $pdf->setPaper([0, 0, $widthPt, $heightPt], 'portrait');
        } else {
            $pdf->setPaper('a4', 'portrait');
        }

        $filename = $students->count() === 1
            ? 'id-card-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', $students->first()['scholar_no']) . '.pdf'
            : 'student-id-cards-' . str_replace('_', '-', $academicSession) . '.pdf';

        return $pdf->download($filename);
    }

    /**
     * @return array<int, int>
     */
    private function extractStudentIds(Request $request): array
    {
        $ids = [];

        $single = $request->input('student_id');
        if (!empty($single)) {
            $ids[] = (int) $single;
        }

        $rawList = $request->input('student_ids');
        if (is_string($rawList)) {
            $rawList = array_filter(explode(',', $rawList));
        }

        if (is_array($rawList)) {
            foreach ($rawList as $item) {
                if ((int) $item > 0) {
                    $ids[] = (int) $item;
                }
            }
        }

        return array_values(array_unique(array_filter($ids, fn ($id) => $id > 0)));
    }
}
