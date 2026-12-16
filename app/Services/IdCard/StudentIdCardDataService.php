<?php

namespace App\Services\IdCard;

use App\Academic\AcademicHelper;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class StudentIdCardDataService
{
    private const EXCLUSIONS_FILE = 'id_card_exclusions.json';
    /**
     * Resolve currently active academic session database name.
     */
    public function activeSessionName(): string
    {
        $session = $_COOKIE['selectedYear']
            ?? (app()->bound('session') && session()->isStarted() ? session('db_names') : null)
            ?? Config::get('database.connections.dynamic.database');

        if (!empty($session) && $session !== ':memory:') {
            return (string) $session;
        }

        return '2026_2027';
    }

    /**
     * Return list of available academic sessions formatted for dropdowns.
     *
     * @return array<int, array{value: string, label: string}>
     */
    public function availableSessions(): array
    {
        $conn = $this->baseConnectionName();
        $driver = Config::get("database.connections.{$conn}.driver");
        $dbs = [];

        if ($driver === 'mysql') {
            try {
                $rows = DB::connection($conn)->select('SHOW DATABASES');
                foreach ($rows as $row) {
                    $name = (string) array_values((array) $row)[0];
                    if (preg_match('/^\d{4}_\d{4}$/', $name)) {
                        $dbs[$name] = $name;
                    }
                }
            } catch (\Throwable $e) {
                // Fallback below
            }
        }

        $active = $this->activeSessionName();
        if (preg_match('/^\d{4}_\d{4}$/', $active)) {
            $dbs[$active] = $active;
        }

        if (Schema::connection($conn)->hasTable('student_registration')) {
            try {
                $sessionRows = DB::connection($conn)
                    ->table('student_registration')
                    ->whereNotNull('session_name')
                    ->where('session_name', '!=', '')
                    ->distinct()
                    ->pluck('session_name');

                foreach ($sessionRows as $rawSession) {
                    $normalized = str_replace('-', '_', trim((string) $rawSession));
                    if (preg_match('/^\d{4}_\d{4}$/', $normalized)) {
                        $dbs[$normalized] = $normalized;
                    }
                }
            } catch (\Throwable $e) {
                // Ignore fallback errors
            }
        }

        if (empty($dbs)) {
            $dbs = ['2025_2026' => '2025_2026', '2026_2027' => '2026_2027'];
        }

        krsort($dbs);

        return array_values(array_map(fn (string $db) => [
            'value' => $db,
            'label' => str_replace('_', '-', $db),
        ], $dbs));
    }

    /**
     * Resolve connection name and whether a distinct physical session database was used.
     *
     * @return array{connection: string, db_switched: bool, session_value: string}
     */
    public function resolveSessionConnection(?string $requestedSession = null): array
    {
        $active = $this->activeSessionName();
        $normalized = $requestedSession ? str_replace('-', '_', trim($requestedSession)) : $active;
        $baseConn = $this->baseConnectionName();
        $driver = Config::get("database.connections.{$baseConn}.driver");

        if (
            $driver === 'mysql'
            && preg_match('/^\d{4}_\d{4}$/', $normalized)
            && $normalized !== Config::get("database.connections.{$baseConn}.database")
        ) {
            try {
                $exists = DB::connection($baseConn)->select(
                    'SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = ? LIMIT 1',
                    [$normalized]
                );

                if (!empty($exists)) {
                    $connConfig = Config::get("database.connections.{$baseConn}");
                    $connConfig['database'] = $normalized;
                    Config::set('database.connections.id_card_session', $connConfig);
                    DB::purge('id_card_session');
                    DB::reconnect('id_card_session');

                    if (Schema::connection('id_card_session')->hasTable('student_registration')) {
                        return [
                            'connection' => 'id_card_session',
                            'db_switched' => true,
                            'session_value' => $normalized,
                        ];
                    }
                }
            } catch (\Throwable $e) {
                // Fall back to base dynamic connection
            }
        }

        return [
            'connection' => $baseConn,
            'db_switched' => false,
            'session_value' => $normalized ?: $active,
        ];
    }

    /**
     * Get distinct class names for filter dropdown.
     */
    public function getClasses(?string $requestedSession = null): Collection
    {
        $ctx = $this->resolveSessionConnection($requestedSession);
        $conn = $ctx['connection'];

        if (Schema::connection($conn)->hasTable('class_name')) {
            $classes = DB::connection($conn)->table('class_name')
                ->whereNotNull('class_name')
                ->where('class_name', '!=', '')
                ->select('class_name')
                ->distinct()
                ->orderBy('class_name')
                ->pluck('class_name');

            if ($classes->isNotEmpty()) {
                return $classes->values();
            }
        }

        if (!Schema::connection($conn)->hasTable('student_registration')) {
            return collect();
        }

        return DB::connection($conn)->table('student_registration')
            ->whereNotNull('class_name')
            ->where('class_name', '!=', '')
            ->where('class_name', '!=', 'xyz')
            ->select('class_name')
            ->distinct()
            ->orderBy('class_name')
            ->pluck('class_name')
            ->values();
    }

    /**
     * Get distinct section names for the given class (or all sections).
     */
    public function getSections(?string $className = null, ?string $requestedSession = null): Collection
    {
        $ctx = $this->resolveSessionConnection($requestedSession);
        $conn = $ctx['connection'];
        $sections = collect();

        if (Schema::connection($conn)->hasTable('classes')) {
            $query = DB::connection($conn)->table('classes')
                ->whereNotNull('section_name')
                ->where('section_name', '!=', '');

            if (!empty($className)) {
                $query->where('class_name', $className);
            }

            $sections = $query->select('section_name')->distinct()->orderBy('section_name')->pluck('section_name');
        }

        if (Schema::connection($conn)->hasTable('student_registration')) {
            $srQuery = DB::connection($conn)->table('student_registration')
                ->whereNotNull('section_name')
                ->where('section_name', '!=', '');

            if (!empty($className)) {
                $srQuery->where('class_name', $className);
            }

            $sections = $sections->merge($srQuery->select('section_name')->distinct()->pluck('section_name'));
        }

        return $sections
            ->map(fn ($s) => trim((string) $s))
            ->filter()
            ->unique(fn ($s) => strtolower($s))
            ->sort()
            ->values();
    }

    /**
     * Filter students matching the requested criteria.
     *
     * @param  array<string, mixed>  $filters
     */
    public function searchStudents(array $filters): Collection
    {
        $requestedSession = $filters['academic_session'] ?? null;
        $ctx = $this->resolveSessionConnection($requestedSession);
        $conn = $ctx['connection'];

        if (!Schema::connection($conn)->hasTable('student_registration')) {
            return collect();
        }

        $query = $this->baseActiveStudentsQuery($conn);

        if (!$ctx['db_switched'] && !empty($requestedSession)) {
            $variants = array_unique([
                $requestedSession,
                str_replace('-', '_', $requestedSession),
                str_replace('_', '-', $requestedSession),
            ]);
            $hasAnySessionMatches = (clone $query)->whereIn('sr.session_name', $variants)->exists();
            if ($hasAnySessionMatches) {
                $query->whereIn('sr.session_name', $variants);
            }
        }

        if (!empty($filters['student_id'])) {
            $query->where('sr.id', (int) $filters['student_id']);
        }

        if (!empty($filters['scholar_no'])) {
            $term = trim((string) $filters['scholar_no']);
            $query->where(function ($q) use ($term) {
                $q->where('sr.scholar_no', 'like', "%{$term}%")
                    ->orWhere('sr.form_number', 'like', "%{$term}%");
            });
        }

        if (!empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($q) use ($search) {
                $q->where('sr.student_name', 'like', "%{$search}%")
                    ->orWhere('sr.scholar_no', 'like', "%{$search}%")
                    ->orWhere('sr.form_number', 'like', "%{$search}%");
            });
        }

        $targetClass = trim((string) ($filters['class_name'] ?? ''));
        if ($targetClass !== '') {
            $query->where(function ($q) use ($targetClass) {
                $q->where('sr.class_name', $targetClass);
                if (Schema::connection($q->getConnection()->getName())->hasTable('classes')) {
                    $q->orWhere('c.class_name', $targetClass);
                }
            });
        }

        $targetSection = trim((string) ($filters['section_name'] ?? ''));

        $rows = $query
            ->orderBy('sr.class_name')
            ->orderBy('sr.student_name')
            ->get();

        $sessionDisplay = str_replace('_', '-', $ctx['session_value']);

        return $rows
            ->filter(function ($row) use ($targetClass, $targetSection) {
                [$effectiveClass, $effectiveSection] = $this->resolveEffectiveClassSection($row);

                if ($targetClass !== '' && strcasecmp($effectiveClass, $targetClass) !== 0) {
                    return false;
                }

                if ($targetSection !== '' && strcasecmp($effectiveSection, $targetSection) !== 0) {
                    return false;
                }

                return true;
            })
            ->map(fn ($row) => $this->normalizeStudentRecord($row, $sessionDisplay))
            ->values();
    }

    /**
     * Fetch specific students by ID list in preserved order (or name order).
     *
     * @param  array<int, int|string>  $studentIds
     */
    public function getStudentsByIds(array $studentIds, ?string $requestedSession = null, bool $forPdf = false): Collection
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $studentIds))));
        if (empty($ids)) {
            return collect();
        }

        $ctx = $this->resolveSessionConnection($requestedSession);
        $conn = $ctx['connection'];

        if (!Schema::connection($conn)->hasTable('student_registration')) {
            return collect();
        }

        $rows = $this->baseActiveStudentsQuery($conn)
            ->whereIn('sr.id', $ids)
            ->orderBy('sr.student_name')
            ->get()
            ->keyBy('id');

        $sessionDisplay = str_replace('_', '-', $ctx['session_value']);

        return collect($ids)
            ->map(fn ($id) => $rows->get($id))
            ->filter()
            ->map(fn ($row) => $this->normalizeStudentRecord($row, $sessionDisplay, $forPdf))
            ->values();
    }

    /**
     * Lightweight student dropdown options for Individual Student selector.
     */
    public function getStudentDropdownOptions(?string $className = null, ?string $sectionName = null, ?string $requestedSession = null): Collection
    {
        return $this->searchStudents([
            'academic_session' => $requestedSession,
            'class_name' => $className,
            'section_name' => $sectionName,
        ])->map(fn (array $student) => [
            'id' => $student['id'],
            'label' => trim($student['student_name'] . ' (' . ($student['scholar_no'] ?: $student['id']) . ' - ' . $student['class_section'] . ')'),
        ])->values();
    }

    /**
     * Get student IDs excluded from the ID card generation list for a session.
     *
     * @return array<int, int>
     */
    public function getExcludedStudentIds(?string $sessionName = null): array
    {
        $sessionKey = str_replace('-', '_', trim((string) ($sessionName ?: $this->activeSessionName())));

        try {
            if (!Storage::disk('local')->exists(self::EXCLUSIONS_FILE)) {
                return [];
            }
            $data = json_decode((string) Storage::disk('local')->get(self::EXCLUSIONS_FILE), true);
            if (is_array($data) && isset($data[$sessionKey]) && is_array($data[$sessionKey])) {
                return array_values(array_unique(array_filter(array_map('intval', $data[$sessionKey]))));
            }
        } catch (\Throwable $e) {
            // Fall back safely
        }

        return [];
    }

    /**
     * Exclude one or more student IDs from the ID card generation list without altering student_registration.
     *
     * @param  array<int, int|string>  $studentIds
     * @return array<int, int>
     */
    public function excludeStudentIds(?string $sessionName, array $studentIds): array
    {
        $sessionKey = str_replace('-', '_', trim((string) ($sessionName ?: $this->activeSessionName())));
        $ids = array_values(array_unique(array_filter(array_map('intval', $studentIds))));

        $data = [];
        try {
            if (Storage::disk('local')->exists(self::EXCLUSIONS_FILE)) {
                $decoded = json_decode((string) Storage::disk('local')->get(self::EXCLUSIONS_FILE), true);
                if (is_array($decoded)) {
                    $data = $decoded;
                }
            }
        } catch (\Throwable $e) {
            $data = [];
        }

        $existing = isset($data[$sessionKey]) && is_array($data[$sessionKey])
            ? array_map('intval', $data[$sessionKey])
            : [];

        $merged = array_values(array_unique(array_filter(array_merge($existing, $ids))));
        $data[$sessionKey] = $merged;

        Storage::disk('local')->put(
            self::EXCLUSIONS_FILE,
            json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
        );

        return $merged;
    }

    /**
     * Restore all excluded student IDs for the given session back into the ID card generation list.
     */
    public function restoreExcludedStudents(?string $sessionName = null): void
    {
        $sessionKey = str_replace('-', '_', trim((string) ($sessionName ?: $this->activeSessionName())));

        try {
            if (!Storage::disk('local')->exists(self::EXCLUSIONS_FILE)) {
                return;
            }
            $decoded = json_decode((string) Storage::disk('local')->get(self::EXCLUSIONS_FILE), true);
            if (is_array($decoded) && isset($decoded[$sessionKey])) {
                unset($decoded[$sessionKey]);
                Storage::disk('local')->put(
                    self::EXCLUSIONS_FILE,
                    json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
                );
            }
        } catch (\Throwable $e) {
            // Ignore cleanup errors
        }
    }

    /**
     * Resolve reusable branding assets (school logo and principal signature).
     *
     * @return array{logo_src: string|null, logo_path: string, signature_src: string|null, signature_path: string}
     */
    public function resolveSchoolAssets(bool $forPdf = false, ?string $logoPath = null, ?string $signaturePath = null): array
    {
        $resolvedLogoPath = $logoPath ?: 'assets/backend/images/LVN-logo.png';
        $logoSrc = $this->resolveImageSrc($resolvedLogoPath, $forPdf)
            ?? $this->resolveImageSrc('assets/backend/images/LVN-logo.png', $forPdf)
            ?? $this->resolveImageSrc('assets/backend/images/header-logo.png', $forPdf);

        $resolvedSignaturePath = $signaturePath ?: 'assets/backend/images/signature-removebg-preview.png';
        $signatureSrc = $this->resolveImageSrc($resolvedSignaturePath, $forPdf)
            ?? $this->resolveImageSrc('assets/backend/images/signature-removebg-preview.png', $forPdf);

        return [
            'logo_src' => $logoSrc,
            'logo_path' => $resolvedLogoPath,
            'signature_src' => $signatureSrc,
            'signature_path' => $resolvedSignaturePath,
        ];
    }

    /**
     * List preset and uploaded principal signature choices.
     *
     * @return array<int, array{path: string, label: string, url: string}>
     */
    public function availableSignatures(): array
    {
        $signatures = [];
        $defaultPath = 'assets/backend/images/signature-removebg-preview.png';
        $defaultSrc = $this->resolveImageSrc($defaultPath, false);
        if ($defaultSrc) {
            $signatures[] = [
                'path' => $defaultPath,
                'label' => 'Default Principal Signature',
                'url' => $defaultSrc,
            ];
        }

        $uploadDir = storage_path('app/public/id_card_signatures');
        if (is_dir($uploadDir)) {
            $files = glob($uploadDir . '/*.{png,jpg,jpeg,webp,PNG,JPG,JPEG,WEBP}', GLOB_BRACE) ?: [];
            rsort($files);
            foreach ($files as $filePath) {
                $rel = 'storage/id_card_signatures/' . basename($filePath);
                $src = $this->resolveImageSrc($rel, false);
                if ($src) {
                    $signatures[] = [
                        'path' => $rel,
                        'label' => 'Uploaded: ' . basename($filePath),
                        'url' => $src,
                    ];
                }
            }
        }

        return $signatures;
    }

    /**
     * List preset and uploaded logo choices for the ID card configuration panel.
     *
     * @return array<int, array{path: string, label: string, url: string}>
     */
    public function availableLogos(): array
    {
        $candidates = [
            'assets/backend/images/LVN-logo.png' => 'LVN Full ID Logo (Default)',
            'assets/backend/images/header-logo.png' => 'LVN Emblem Logo',
            'assets/backend/images/school-logo.png' => 'LVN Full School Header',
            'assets/backend/images/cbse-logo.png' => 'CBSE Logo',
        ];

        $logos = [];
        foreach ($candidates as $path => $label) {
            $src = $this->resolveImageSrc($path, false);
            if ($src) {
                $logos[] = ['path' => $path, 'label' => $label, 'url' => $src];
            }
        }

        $uploadDir = storage_path('app/public/id_card_logos');
        if (is_dir($uploadDir)) {
            $files = glob($uploadDir . '/*.{png,jpg,jpeg,webp,PNG,JPG,JPEG,WEBP}', GLOB_BRACE) ?: [];
            rsort($files);
            foreach ($files as $filePath) {
                $rel = 'storage/id_card_logos/' . basename($filePath);
                $src = $this->resolveImageSrc($rel, false);
                if ($src) {
                    $logos[] = [
                        'path' => $rel,
                        'label' => 'Uploaded: ' . basename($filePath),
                        'url' => $src,
                    ];
                }
            }
        }

        return $logos;
    }

    private function baseConnectionName(): string
    {
        $dynamicDb = Config::get('database.connections.dynamic.database');
        if (!empty($dynamicDb) || Config::get('database.default') === 'dynamic') {
            return 'dynamic';
        }

        return (string) Config::get('database.default', 'mysql');
    }

    private function baseActiveStudentsQuery(string $conn)
    {
        $schema = Schema::connection($conn);
        $hasClassesTable = $schema->hasTable('classes');

        $query = DB::connection($conn)->table('student_registration as sr')
            ->where('sr.id', '!=', 9999)
            ->where(function ($q) {
                $q->whereNull('sr.scholar_no')->orWhere('sr.scholar_no', '!=', 'admin');
            })
            ->where(function ($q) {
                $q->whereNull('sr.type')->orWhere('sr.type', '!=', 't');
            });

        if ($schema->hasColumn('student_registration', 'is_archived')) {
            $query->where(function ($q) {
                $q->where('sr.is_archived', 0)->orWhereNull('sr.is_archived');
            });
        }

        if ($schema->hasColumn('student_registration', 'next_year')) {
            $query->where(function ($q) {
                $q->where('sr.next_year', 0)->orWhereNull('sr.next_year');
            });
        }

        if ($schema->hasColumn('student_registration', 'status')) {
            $query->where(function ($q) {
                $q->whereNull('sr.status')->orWhere('sr.status', '!=', 't');
            });
        }

        if ($schema->hasColumn('student_registration', 'transfer_status')) {
            $query->where(function ($q) {
                $q->whereNull('sr.transfer_status')->orWhere('sr.transfer_status', '!=', 'transferred');
            });
        }

        if ($hasClassesTable) {
            $query->leftJoin('classes as c', 'c.id', '=', 'sr.class_id')
                ->select('sr.*', 'c.class_name as mapped_class_name', 'c.section_name as mapped_section_name');
        } else {
            $query->select('sr.*', DB::raw('NULL as mapped_class_name'), DB::raw('NULL as mapped_section_name'));
        }

        return $query;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolveEffectiveClassSection(object $row): array
    {
        $json = $this->decodeJson($row->json_str ?? null);

        $effectiveClass = trim((string) ($row->class_name ?? ''));
        if ($effectiveClass === '') {
            $effectiveClass = trim((string) ($json['classname'] ?? $json['class_name'] ?? ''));
        }
        if ($effectiveClass === '') {
            $effectiveClass = trim((string) ($row->mapped_class_name ?? ''));
        }

        $effectiveSection = trim((string) ($row->section_name ?? ''));
        if ($effectiveSection === '') {
            $effectiveSection = trim((string) ($json['section_name'] ?? ''));
        }
        if ($effectiveSection === '') {
            $effectiveSection = trim((string) ($row->mapped_section_name ?? ''));
        }

        return [$effectiveClass, $effectiveSection];
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeStudentRecord(object $row, string $fallbackSession, bool $forPdf = false): array
    {
        $json = $this->decodeJson($row->json_str ?? null);
        [$className, $sectionName] = $this->resolveEffectiveClassSection($row);

        $romanClass = AcademicHelper::toRoman($className) ?: $className;
        $sectionUpper = strtoupper($sectionName);
        $classSection = $sectionUpper !== '' ? trim($romanClass . '-' . $sectionUpper) : $romanClass;

        $fatherRaw = trim((string) (
            $json['fathername']
            ?? $json['student_father_name']
            ?? $json['father_name']
            ?? ''
        ));
        $fatherPrefix = trim((string) ($json['fathername_prefix'] ?? ''));
        $fatherName = $this->combineName($fatherPrefix, $fatherRaw);

        $motherRaw = trim((string) (
            $json['mothername']
            ?? $json['mother_name']
            ?? ''
        ));
        $motherPrefix = trim((string) ($json['mothername_prefix'] ?? ''));
        $motherName = $this->combineName($motherPrefix, $motherRaw);

        $contact = trim((string) (
            ($row->mobile_number ?? '') !== '' ? $row->mobile_number : (
                ($row->phone_number ?? '') !== '' ? $row->phone_number : (
                    $json['mobile_number']
                    ?? $json['father_mobile']
                    ?? $json['phone_number']
                    ?? $json['mother_mobile']
                    ?? ''
                )
            )
        ));

        $address = trim((string) (
            $json['present_address']
            ?? $json['permanent_address']
            ?? $json['father_res_address']
            ?? $json['mother_res_address']
            ?? $json['local_address']
            ?? ''
        ));

        $rawDob = trim((string) (
            ($row->date_of_birth ?? '') !== '' ? $row->date_of_birth : ($json['student_dob'] ?? '')
        ));
        $dobFormatted = $this->formatDate($rawDob);

        $bloodGroup = trim((string) (
            $row->blood_group
            ?? $json['blood_group']
            ?? $json['Blood_Group']
            ?? ''
        ));

        $rawSession = trim((string) ($row->session_name ?? ''));
        $academicSession = $fallbackSession !== ''
            ? $fallbackSession
            : str_replace('_', '-', $rawSession);

        $rawPhotoPath = trim((string) ($row->student_image_url ?? ''));
        if ($rawPhotoPath === '' && !empty($json['StuProf'])) {
            $stuProfCandidate = 'uploads/admin/StuProf/' . ltrim((string) $json['StuProf'], '/');
            if (is_file(public_path($stuProfCandidate))) {
                $rawPhotoPath = $stuProfCandidate;
            }
        }

        $photoSrc = $this->resolveImageSrc($rawPhotoPath, $forPdf);
        $hasPhoto = $photoSrc !== null;
        if (!$hasPhoto) {
            $photoSrc = $this->resolveImageSrc('assets/backend/images/student.png', $forPdf);
        }

        return [
            'id' => (int) $row->id,
            'scholar_no' => trim((string) ($row->scholar_no ?: ($row->form_number ?: $row->id))),
            'form_number' => trim((string) ($row->form_number ?? '')),
            'student_name' => strtoupper(trim((string) ($row->student_name ?? ''))),
            'father_name' => $fatherName,
            'mother_name' => $motherName,
            'class_name' => $romanClass,
            'raw_class_name' => $className,
            'section_name' => $sectionUpper,
            'class_section' => $classSection,
            'dob' => $dobFormatted,
            'blood_group' => $bloodGroup,
            'contact_number' => $contact,
            'address' => $address,
            'academic_session' => $academicSession,
            'photo_src' => $photoSrc,
            'has_photo' => $hasPhoto,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJson(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function combineName(string $prefix, string $name): string
    {
        if ($name === '') {
            return '';
        }
        if ($prefix !== '' && stripos($name, $prefix) !== 0) {
            return trim($prefix . ' ' . $name);
        }

        return $name;
    }

    private function formatDate(string $rawDate): string
    {
        if ($rawDate === '' || $rawDate === '0000-00-00') {
            return '';
        }

        try {
            return Carbon::parse($rawDate)->format('d-m-Y');
        } catch (\Throwable $e) {
            return $rawDate;
        }
    }

    private function resolveImageSrc(?string $relativePath, bool $forPdf): ?string
    {
        $path = trim((string) $relativePath);
        if ($path === '') {
            return null;
        }

        if (preg_match('#^data:image/#i', $path)) {
            return $path;
        }

        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }

        $cleanRelative = ltrim(str_replace('\\', '/', $path), '/');
        $candidates = [
            public_path($cleanRelative),
        ];

        if (str_starts_with($cleanRelative, 'storage/')) {
            $candidates[] = storage_path('app/public/' . substr($cleanRelative, strlen('storage/')));
        } else {
            $candidates[] = storage_path('app/public/' . $cleanRelative);
        }

        $resolvedFile = null;
        foreach ($candidates as $candidate) {
            if ($candidate && is_file($candidate) && is_readable($candidate)) {
                $resolvedFile = $candidate;
                break;
            }
        }

        if (!$forPdf) {
            if (is_file(public_path($cleanRelative))) {
                $mtime = @filemtime(public_path($cleanRelative));
                return asset($cleanRelative) . ($mtime ? '?v=' . $mtime : '');
            }
            if ($resolvedFile && str_starts_with($cleanRelative, 'storage/student_photos/')) {
                $mtime = @filemtime($resolvedFile);
                return asset($cleanRelative) . ($mtime ? '?v=' . $mtime : '');
            }
            if (!$resolvedFile) {
                return null;
            }
        }

        if (!$resolvedFile) {
            return null;
        }

        $ext = strtolower(pathinfo($resolvedFile, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            default => 'image/png',
        };

        $contents = @file_get_contents($resolvedFile);
        if ($contents === false) {
            return null;
        }

        return 'data:' . $mime . ';base64,' . base64_encode($contents);
    }
}
