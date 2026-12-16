<?php

namespace App\Services\IdCard;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use ZipArchive;

class StudentPhotoService
{
    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png'];

    public function __construct(
        private readonly StudentIdCardDataService $dataService
    ) {
    }

    /**
     * Upload or replace a photograph for an individual existing student.
     * Stores centrally in storage/app/public/student_photos and updates student_registration.student_image_url.
     *
     * @return array<string, mixed>
     */
    public function uploadIndividualPhoto(int $studentId, UploadedFile $file, ?string $sessionName = null): array
    {
        $ctx = $this->dataService->resolveSessionConnection($sessionName);
        $conn = $ctx['connection'];

        $student = $this->findActiveStudentById($conn, $studentId);
        if (!$student) {
            throw new \RuntimeException('Selected student record was not found.');
        }

        $ext = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'jpg');
        if (!in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            throw new \InvalidArgumentException('Unsupported file format. Only JPG, JPEG, and PNG images are allowed.');
        }

        $scholarIdentifier = $this->sanitizeIdentifier((string) ($student->scholar_no ?: $student->id));
        $newFileName = $scholarIdentifier . '.' . $ext;
        $targetDir = $this->photoStorageDirectory();
        $this->ensureDirectory($targetDir);
        $this->removeExistingVariantFiles($targetDir, $scholarIdentifier, $newFileName);

        $file->move($targetDir, $newFileName);
        $relativePath = 'storage/student_photos/' . $newFileName;

        $this->updateStudentImageUrl($conn, (int) $student->id, $relativePath);

        return [
            'student_id' => (int) $student->id,
            'scholar_no' => (string) ($student->scholar_no ?: $student->id),
            'student_name' => trim((string) $student->student_name),
            'student_image_url' => $relativePath,
            'photo_url' => asset($relativePath) . '?v=' . time(),
        ];
    }

    /**
     * Bulk import student photos from a ZIP archive using Scholar Number filenames (e.g., 7879.jpg).
     * Never creates new student records; only updates existing matching students.
     *
     * @return array<string, mixed>
     */
    public function bulkUploadFromZip(UploadedFile $zipFile, ?string $sessionName = null): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new \RuntimeException('ZIP extension (ZipArchive) is not enabled on the server.');
        }

        $ctx = $this->dataService->resolveSessionConnection($sessionName);
        $conn = $ctx['connection'];

        $tempRoot = storage_path('app/temp_student_photos_' . Str::random(10));
        $this->ensureDirectory($tempRoot);
        $zipPath = $tempRoot . DIRECTORY_SEPARATOR . 'upload.zip';

        $uploaded = [];
        $unmatched = [];
        $duplicates = [];
        $failed = [];
        $seenIdentifiers = [];

        try {
            $zipFile->move($tempRoot, 'upload.zip');

            $zip = new ZipArchive();
            if ($zip->open($zipPath) !== true) {
                throw new \RuntimeException('Unable to open the uploaded ZIP archive.');
            }

            $extractPath = $tempRoot . DIRECTORY_SEPARATOR . 'extracted';
            $this->ensureDirectory($extractPath);
            $zip->extractTo($extractPath);
            $zip->close();

            $allFiles = File::allFiles($extractPath);
            $targetDir = $this->photoStorageDirectory();
            $this->ensureDirectory($targetDir);

            foreach ($allFiles as $fileInfo) {
                $fullPathname = $fileInfo->getPathname();
                $basename = $fileInfo->getFilename();

                // Skip OS metadata folders/files
                if (str_contains($fullPathname, '__MACOSX') || str_starts_with($basename, '._') || $basename === '.DS_Store') {
                    continue;
                }

                $ext = strtolower($fileInfo->getExtension());
                if (!in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
                    $failed[] = [
                        'filename' => $basename,
                        'scholar_no' => pathinfo($basename, PATHINFO_FILENAME),
                        'reason' => 'Unsupported file format (allowed: JPG, JPEG, PNG).',
                    ];
                    continue;
                }

                $rawScholarNo = trim((string) pathinfo($basename, PATHINFO_FILENAME));
                if ($rawScholarNo === '') {
                    $failed[] = [
                        'filename' => $basename,
                        'scholar_no' => '',
                        'reason' => 'Missing Scholar Number in filename.',
                    ];
                    continue;
                }

                $normalizedKey = strtolower($rawScholarNo);
                if (isset($seenIdentifiers[$normalizedKey])) {
                    $duplicates[] = [
                        'filename' => $basename,
                        'scholar_no' => $rawScholarNo,
                        'reason' => 'Duplicate file for Scholar Number ' . $rawScholarNo . ' (already processed ' . $seenIdentifiers[$normalizedKey] . ').',
                    ];
                    continue;
                }
                $seenIdentifiers[$normalizedKey] = $basename;

                if (!@getimagesize($fullPathname)) {
                    $failed[] = [
                        'filename' => $basename,
                        'scholar_no' => $rawScholarNo,
                        'reason' => 'Corrupted or unreadable image file.',
                    ];
                    continue;
                }

                $student = $this->findActiveStudentByScholarNo($conn, $rawScholarNo);
                if (!$student) {
                    $unmatched[] = [
                        'filename' => $basename,
                        'scholar_no' => $rawScholarNo,
                        'reason' => 'No existing student found with Scholar Number ' . $rawScholarNo . '.',
                    ];
                    continue;
                }

                $safeScholar = $this->sanitizeIdentifier((string) $student->scholar_no);
                $newFileName = $safeScholar . '.' . $ext;
                $this->removeExistingVariantFiles($targetDir, $safeScholar, $newFileName);

                if (!File::copy($fullPathname, $targetDir . DIRECTORY_SEPARATOR . $newFileName)) {
                    $failed[] = [
                        'filename' => $basename,
                        'scholar_no' => $rawScholarNo,
                        'reason' => 'Failed to save photo file to central storage.',
                    ];
                    continue;
                }

                $relativePath = 'storage/student_photos/' . $newFileName;
                $this->updateStudentImageUrl($conn, (int) $student->id, $relativePath);

                $uploaded[] = [
                    'student_id' => (int) $student->id,
                    'scholar_no' => (string) $student->scholar_no,
                    'student_name' => trim((string) $student->student_name),
                    'filename' => $basename,
                    'student_image_url' => $relativePath,
                    'photo_url' => asset($relativePath) . '?v=' . time(),
                ];
            }
        } finally {
            File::deleteDirectory($tempRoot);
        }

        return [
            'total_processed' => count($uploaded) + count($unmatched) + count($duplicates) + count($failed),
            'uploaded_count' => count($uploaded),
            'unmatched_count' => count($unmatched),
            'duplicate_count' => count($duplicates),
            'failed_count' => count($failed),
            'uploaded' => $uploaded,
            'unmatched' => $unmatched,
            'duplicates' => $duplicates,
            'failed' => $failed,
        ];
    }

    private function photoStorageDirectory(): string
    {
        return storage_path('app/public/student_photos');
    }

    private function ensureDirectory(string $path): void
    {
        if (!is_dir($path)) {
            @mkdir($path, 0775, true);
        }
    }

    private function sanitizeIdentifier(string $raw): string
    {
        $clean = preg_replace('/[^A-Za-z0-9_-]/', '_', trim($raw));

        return $clean !== '' ? $clean : 'student';
    }

    private function removeExistingVariantFiles(string $dir, string $baseName, string $keepFilename): void
    {
        foreach (self::ALLOWED_EXTENSIONS as $ext) {
            $candidateName = $baseName . '.' . $ext;
            if ($candidateName !== $keepFilename) {
                $candidatePath = $dir . DIRECTORY_SEPARATOR . $candidateName;
                if (is_file($candidatePath)) {
                    @unlink($candidatePath);
                }
            }
        }
    }

    private function findActiveStudentById(string $conn, int $studentId): ?object
    {
        return $this->activeStudentQuery($conn)
            ->where('id', $studentId)
            ->first();
    }

    private function findActiveStudentByScholarNo(string $conn, string $scholarNo): ?object
    {
        return $this->activeStudentQuery($conn)
            ->whereRaw('TRIM(scholar_no) = ?', [trim($scholarNo)])
            ->first();
    }

    private function activeStudentQuery(string $conn)
    {
        $schema = Schema::connection($conn);
        $query = DB::connection($conn)->table('student_registration')
            ->where('id', '!=', 9999)
            ->where(function ($q) {
                $q->whereNull('type')->orWhere('type', '!=', 't');
            });

        if ($schema->hasColumn('student_registration', 'is_archived')) {
            $query->where(function ($q) {
                $q->where('is_archived', 0)->orWhereNull('is_archived');
            });
        }

        if ($schema->hasColumn('student_registration', 'next_year')) {
            $query->where(function ($q) {
                $q->where('next_year', 0)->orWhereNull('next_year');
            });
        }

        if ($schema->hasColumn('student_registration', 'status')) {
            $query->where(function ($q) {
                $q->whereNull('status')->orWhere('status', '!=', 't');
            });
        }

        if ($schema->hasColumn('student_registration', 'transfer_status')) {
            $query->where(function ($q) {
                $q->whereNull('transfer_status')->orWhere('transfer_status', '!=', 'transferred');
            });
        }

        return $query;
    }

    private function updateStudentImageUrl(string $conn, int $studentId, string $relativePath): void
    {
        $payload = ['student_image_url' => $relativePath];
        if (Schema::connection($conn)->hasColumn('student_registration', 'updated_at')) {
            $payload['updated_at'] = now();
        }

        DB::connection($conn)->table('student_registration')
            ->where('id', $studentId)
            ->update($payload);
    }
}
