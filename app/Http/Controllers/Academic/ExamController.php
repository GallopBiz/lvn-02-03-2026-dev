<?php
namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Academic\Services\ExamService;
use App\Models\Academic\Exam;
use App\Models\ExamType;
use App\Models\Classes;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class ExamController extends Controller
{
    protected $examService;

    public function __construct(ExamService $examService)
    {
        $this->examService = $examService;
    }

    public function store(Request $request)
    {
        $sessionYear = $this->resolveDynamicSessionYear($request);
        if (empty($sessionYear)) {
            return redirect()->back()->withInput()->with('error', 'No academic session is selected. Choose a session year from the header, then try again.');
        }

        $examTypes = $this->activeExamTypes();
        if ($examTypes->isEmpty()) {
            return redirect()->back()->withInput()->with('error', 'Please create at least one exam type first.');
        }

        $validated = $request->validate([
            'exam_name' => 'required|string|max:100',
            'exam_title' => 'nullable|string|max:150',
            'exam_type' => ['required', 'string', Rule::in($examTypes->all())],
            'max_marks_theory' => 'nullable|integer',
            'max_marks_practical' => 'nullable|integer',
            'fail_percent' => 'nullable|numeric',
            'is_ser' => 'nullable|boolean',
            'class_ids' => 'required|array',
            'class_ids.*' => ['required', 'integer', Rule::exists('dynamic.classes', 'id')],
        ]);

        DB::connection('dynamic')->transaction(function () use ($validated, $request, $sessionYear) {
            $this->createExamRows(
                $validated,
                $sessionYear,
                $request->has('is_ser') ? 1 : 0,
                auth()->id()
            );
        });

        return redirect()->back()->with('success', 'Exam created successfully!');
    }

    public function create(Request $request)
    {
        $examTypes = $this->activeExamTypes();
        $currentSessionYear = $this->resolveDynamicSessionYear($request);
        // Get unique classes by class_name, optionally filter by session_year if available in your classes table
        $classes = \App\Models\Classes::query()
            ->when(
                Schema::connection('dynamic')->hasColumn('classes', 'session_year') && $currentSessionYear,
                function ($query) use ($currentSessionYear) {
                    $query->where('session_year', $currentSessionYear);
                }
            )
            ->get()
            ->unique('class_name')
            ->values();
        $savedExamsQuery = \App\Models\Academic\Exam::with('classInfo');
        if (Schema::connection('dynamic')->hasColumn('academic_exam', 'deleted_at')) {
            $savedExamsQuery->whereNull('deleted_at');
        }
        $savedExams = $savedExamsQuery
            ->latest('id')
            ->get();
        $marksStats = Exam::marksStatsByExamIds($savedExams->pluck('id')->all());
        $savedExamGroups = $savedExams
            ->groupBy(function ($exam) {
                return $exam->exam_group_id ?: implode('|', [
                    $exam->exam_name,
                    $exam->exam_title,
                    $exam->exam_type,
                    $exam->session_year,
                    $exam->max_marks_theory,
                    $exam->max_marks_practical,
                    $exam->fail_percent,
                    $exam->is_ser,
                    $exam->created_by,
                ]);
            })
            ->map(function ($group) use ($marksStats) {
                $first = $group->first();
                $classNames = $group
                    ->pluck('classInfo.class_name')
                    ->filter()
                    ->unique()
                    ->implode(', ');

                $entriesCount = 0;
                $studentMarksCount = 0;
                foreach ($group as $row) {
                    $stat = $marksStats[(int) $row->id] ?? null;
                    if ($stat) {
                        $entriesCount += (int) ($stat['entries_count'] ?? 0);
                        $studentMarksCount += (int) ($stat['student_marks_count'] ?? 0);
                    }
                }

                return (object) [
                    'id' => $first->id,
                    'exam_group_id' => $first->exam_group_id,
                    'exam_name' => $first->exam_name,
                    'exam_title' => $first->exam_title,
                    'exam_type' => $first->exam_type,
                    'session_year' => $first->session_year,
                    'class_names' => $classNames !== '' ? $classNames : '-',
                    'is_locked' => (bool) $group->contains(fn ($exam) => (int) ($exam->is_locked ?? 0) === 1),
                    'has_marks' => ($entriesCount > 0 || $studentMarksCount > 0),
                    'marks_entries_count' => $entriesCount,
                    'student_marks_count' => $studentMarksCount,
                ];
            })
            ->values();

        $sourceSession = $request->query('source_session');
        $sourceExamGroups = collect();
        if (is_string($sourceSession) && preg_match('/^\d{4}_\d{4}$/', $sourceSession)) {
            try {
                $sourceExams = DB::table("{$sourceSession}.academic_exam")->get();
                $sourceExamGroups = $sourceExams
                    ->groupBy(function ($exam) {
                        return implode('|', [
                            $exam->exam_name ?? '',
                            $exam->exam_title ?? '',
                            $exam->exam_type ?? '',
                            $exam->session_year ?? '',
                            $exam->max_marks_theory ?? '',
                            $exam->max_marks_practical ?? '',
                            $exam->fail_percent ?? '',
                            $exam->is_ser ?? '',
                        ]);
                    })
                    ->map(function ($group) use ($sourceSession) {
                        $first = $group->first();
                        $sourceClassIds = $group->pluck('class_id')->filter()->unique()->values()->all();
                        $sourceClassNames = collect();
                        if (count($sourceClassIds) > 0) {
                            $sourceClassNames = DB::table("{$sourceSession}.classes")
                                ->whereIn('id', $sourceClassIds)
                                ->pluck('class_name');
                        }

                        return (object) [
                            'seed_id' => $first->id,
                            'exam_name' => $first->exam_name,
                            'exam_title' => $first->exam_title,
                            'exam_type' => $first->exam_type,
                            'session_year' => $first->session_year,
                            'class_names' => $sourceClassNames->filter()->unique()->implode(', '),
                        ];
                    })
                    ->values();
            } catch (\Throwable $e) {
                $sourceExamGroups = collect();
            }
        }

        return view(
            'backend.AcademicsModules.exam_create',
            compact('examTypes', 'classes', 'savedExamGroups', 'currentSessionYear', 'sourceExamGroups', 'sourceSession')
        );
    }

    public function edit(Request $request, $id)
    {
        $exam = Exam::findOrFail($id);
        if ($this->isExamGroupLocked($exam)) {
            return redirect()
                ->route('academic.exams.create')
                ->with('error', 'This exam is locked. Unlock it before editing.');
        }

        $currentSessionYear = $this->resolveDynamicSessionYear($request) ?? $exam->session_year;
        $groupRows = $this->buildExamGroupQuery($exam)->with('classInfo')->get();
        $selectedClassIds = $groupRows->pluck('class_id')->filter()->unique()->values()->all();
        $marksStats = Exam::marksStatsByExamIds($groupRows->pluck('id')->all());
        $markedClassIds = $groupRows
            ->filter(function ($row) use ($marksStats) {
                $stat = $marksStats[(int) $row->id] ?? null;
                return $stat && (($stat['entries_count'] ?? 0) > 0 || ($stat['student_marks_count'] ?? 0) > 0);
            })
            ->pluck('class_id')
            ->filter()
            ->map('intval')
            ->unique()
            ->values()
            ->all();
        $classes = \App\Models\Classes::query()
            ->when(
                Schema::connection('dynamic')->hasColumn('classes', 'session_year') && $currentSessionYear,
                function ($query) use ($currentSessionYear) {
                    $query->where('session_year', $currentSessionYear);
                }
            )
            ->get()
            ->unique('class_name')
            ->values();
        $examTypes = $this->activeExamTypes();

        return view(
            'backend.AcademicsModules.exam_edit',
            compact('exam', 'examTypes', 'classes', 'selectedClassIds', 'markedClassIds', 'currentSessionYear')
        );
    }

    public function update(Request $request, $id)
    {
        $seedExam = Exam::findOrFail($id);
        if ($this->isExamGroupLocked($seedExam)) {
            return redirect()
                ->route('academic.exams.create')
                ->with('error', 'This exam is locked. Unlock it before editing.');
        }

        $sessionYear = $this->resolveDynamicSessionYear($request) ?? $seedExam->session_year;
        if (empty($sessionYear)) {
            return redirect()->back()->withInput()->with('error', 'No academic session is selected. Choose a session year from the header, then try again.');
        }

        $examTypes = $this->activeExamTypes();
        if ($examTypes->isEmpty()) {
            return redirect()->back()->withInput()->with('error', 'Please create at least one exam type first.');
        }

        $validated = $request->validate([
            'exam_name' => 'required|string|max:100',
            'exam_title' => 'nullable|string|max:150',
            'exam_type' => ['required', 'string', Rule::in($examTypes->all())],
            'max_marks_theory' => 'nullable|integer',
            'max_marks_practical' => 'nullable|integer',
            'fail_percent' => 'nullable|numeric',
            'is_ser' => 'nullable|boolean',
            'class_ids' => 'required|array',
            'class_ids.*' => ['required', 'integer', Rule::exists('dynamic.classes', 'id')],
        ]);

        $newClassIds = array_values(array_unique(array_map('intval', $validated['class_ids'])));
        $allExistingRows = $this->buildExamGroupQuery($seedExam)->get();
        $existingRows = $allExistingRows->keyBy(fn ($row) => (int) $row->class_id);
        $removedRows = $allExistingRows->filter(fn ($row) => !in_array((int) $row->class_id, $newClassIds, true));

        if ($removedRows->isNotEmpty() && $this->examGroupHasMarks($removedRows->pluck('id')->all())) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Cannot remove classes that already have marks entered for this exam.');
        }

        $examGroupId = $seedExam->exam_group_id ?: (string) Str::uuid();
        $isSer = $request->has('is_ser') ? 1 : 0;
        $isLocked = (int) ($seedExam->is_locked ?? 0);
        $hasIsLocked = Schema::connection('dynamic')->hasColumn('academic_exam', 'is_locked');

        $blockedByMarksDuringSave = false;
        DB::connection('dynamic')->transaction(function () use (
            $existingRows,
            $removedRows,
            $newClassIds,
            $validated,
            $sessionYear,
            $examGroupId,
            $isSer,
            $isLocked,
            $hasIsLocked,
            $seedExam,
            &$blockedByMarksDuringSave
        ) {
            if ($removedRows->isNotEmpty() && $this->examGroupHasMarks($removedRows->pluck('id')->all())) {
                $blockedByMarksDuringSave = true;
                return;
            }

            foreach ($newClassIds as $classId) {
                $payload = [
                    'exam_group_id' => $examGroupId,
                    'exam_name' => $validated['exam_name'],
                    'exam_title' => $validated['exam_title'] ?? null,
                    'exam_type' => $validated['exam_type'],
                    'max_marks_theory' => $validated['max_marks_theory'] ?? null,
                    'max_marks_practical' => $validated['max_marks_practical'] ?? null,
                    'fail_percent' => $validated['fail_percent'] ?? null,
                    'is_ser' => $isSer,
                    'class_id' => $classId,
                    'session_year' => $sessionYear,
                ];
                if ($hasIsLocked) {
                    $payload['is_locked'] = $isLocked;
                }

                if ($existingRows->has($classId)) {
                    // Preserve existing row ID so saved marks & subject configs stay linked
                    $existingRows->get($classId)->update($payload);
                } else {
                    $payload['created_by'] = $seedExam->created_by;
                    Exam::create($payload);
                }
            }

            foreach ($removedRows as $removedRow) {
                $removedRow->delete();
            }
        });

        if ($blockedByMarksDuringSave) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Cannot remove classes that already have marks entered for this exam.');
        }

        return redirect()->route('academic.exams.create')->with('success', 'Exam updated successfully!');
    }

    public function destroy($id)
    {
        $exam = Exam::findOrFail($id);
        if ($this->isExamGroupLocked($exam)) {
            return redirect()
                ->route('academic.exams.create')
                ->with('error', 'This exam is locked. Unlock it before deleting.');
        }

        $deletedCount = 0;
        $blockedByMarks = false;
        $hasDeletedAt = Schema::connection('dynamic')->hasColumn('academic_exam', 'deleted_at');

        DB::connection('dynamic')->transaction(function () use ($exam, $hasDeletedAt, &$deletedCount, &$blockedByMarks) {
            $groupQuery = $this->buildExamGroupQuery($exam);
            $groupRows = $groupQuery->get();
            $groupIds = array_values(array_unique(array_merge(
                [(int) $exam->id],
                $groupRows->pluck('id')->map('intval')->all()
            )));

            if ($this->examGroupHasMarks($groupIds)) {
                $blockedByMarks = true;
                return;
            }

            if ($hasDeletedAt) {
                $deletedCount = $this->buildExamGroupQuery($exam)->update(['deleted_at' => now()]);
            } else {
                foreach ($groupRows as $row) {
                    if ($row->delete()) {
                        $deletedCount++;
                    }
                }
            }
        });

        if ($blockedByMarks) {
            return redirect()
                ->route('academic.exams.create')
                ->with('error', 'Cannot delete: marks have already been entered for students in this exam.');
        }

        return redirect()
            ->route('academic.exams.create')
            ->with('success', $deletedCount > 0 ? 'Exam deleted successfully!' : 'No exam records deleted.');
    }

    public function toggleLock($id)
    {
        if (!Schema::connection('dynamic')->hasColumn('academic_exam', 'is_locked')) {
            return redirect()
                ->route('academic.exams.create')
                ->with('error', 'Exam lock column is missing. Please run migrations first.');
        }

        $exam = Exam::findOrFail($id);
        $shouldLock = !$this->buildExamGroupQuery($exam)
            ->where('is_locked', 1)
            ->exists();

        $updatedCount = $this->buildExamGroupQuery($exam)
            ->update(['is_locked' => $shouldLock ? 1 : 0]);

        return redirect()
            ->route('academic.exams.create')
            ->with('success', $updatedCount > 0
                ? ($shouldLock ? 'Exam locked successfully. Staff cannot edit or delete marks now.' : 'Exam unlocked successfully. Staff can edit marks again.')
                : 'No exam records updated.');
    }

    public function duplicate(Request $request, $id)
    {
        $seedExam = Exam::findOrFail($id);
        $sessionYear = $this->resolveDynamicSessionYear($request) ?? $seedExam->session_year;
        if (empty($sessionYear)) {
            return redirect()->back()->with('error', 'No academic session is selected. Choose a session year from the header, then try again.');
        }

        $groupRows = $this->buildExamGroupQuery($seedExam)->get();
        $classIds = $groupRows->pluck('class_id')->filter()->unique()->values()->all();
        if (count($classIds) === 0) {
            return redirect()->back()->with('error', 'No classes found for this exam to duplicate.');
        }

        $payload = [
            'exam_name' => $seedExam->exam_name,
            'exam_title' => $seedExam->exam_title,
            'exam_type' => $seedExam->exam_type,
            'max_marks_theory' => $seedExam->max_marks_theory,
            'max_marks_practical' => $seedExam->max_marks_practical,
            'fail_percent' => $seedExam->fail_percent,
            'class_ids' => $classIds,
        ];

        $newId = null;
        DB::connection('dynamic')->transaction(function () use ($payload, $sessionYear, $seedExam, &$newId) {
            $newId = $this->createExamRows($payload, $sessionYear, (int) $seedExam->is_ser, auth()->id());
        });

        return redirect()
            ->route('academic.exams.edit', $newId)
            ->with('success', 'Exam duplicated. Now you can edit it.');
    }

    public function copyFromSession(Request $request)
    {
        $targetSession = $this->resolveDynamicSessionYear($request);
        if (empty($targetSession)) {
            return redirect()->back()->with('error', 'No target session is selected. Choose a session year from the header, then try again.');
        }

        $validated = $request->validate([
            'source_session' => 'required|string',
            'source_exam_ids' => 'nullable|array',
            'source_exam_ids.*' => 'integer',
        ]);
        $sourceSession = $validated['source_session'];
        if (!preg_match('/^\d{4}_\d{4}$/', $sourceSession)) {
            return redirect()->back()->with('error', 'Invalid source session selected.');
        }
        if ($sourceSession === $targetSession) {
            return redirect()->back()->with('error', 'Source session and target session cannot be same.');
        }

        // Map classes by class_name: source class_id -> target class_id
        $sourceClasses = DB::table("{$sourceSession}.classes")->select('id', 'class_name')->get();
        $targetClasses = Classes::query()->select('id', 'class_name')->get();
        $targetByName = $targetClasses
            ->groupBy('class_name')
            ->map(fn($rows) => optional($rows->first())->id)
            ->all();
        $sourceIdToTargetId = [];
        foreach ($sourceClasses as $sc) {
            $name = $sc->class_name;
            if (is_string($name) && isset($targetByName[$name])) {
                $sourceIdToTargetId[(int) $sc->id] = (int) $targetByName[$name];
            }
        }

        $sourceExamIds = $validated['source_exam_ids'] ?? null;
        $sourceExamsQuery = DB::table("{$sourceSession}.academic_exam");
        if (is_array($sourceExamIds) && count($sourceExamIds) > 0) {
            $sourceExamsQuery->whereIn('id', $sourceExamIds);
        }
        $sourceExams = $sourceExamsQuery->get();
        if ($sourceExams->count() === 0) {
            return redirect()->back()->with('error', "No exams found for selected items in source session {$sourceSession}.");
        }

        $copiedGroups = 0;
        $skippedRows = 0;
        $lastNewId = null;

        DB::connection('dynamic')->transaction(function () use (
            $sourceExams,
            $sourceIdToTargetId,
            $targetSession,
            &$copiedGroups,
            &$skippedRows,
            &$lastNewId
        ) {
            $groups = $sourceExams->groupBy(function ($exam) {
                return implode('|', [
                    $exam->exam_name ?? '',
                    $exam->exam_title ?? '',
                    $exam->exam_type ?? '',
                    $exam->session_year ?? '',
                    $exam->max_marks_theory ?? '',
                    $exam->max_marks_practical ?? '',
                    $exam->fail_percent ?? '',
                    $exam->is_ser ?? '',
                ]);
            });

            foreach ($groups as $groupRows) {
                $first = $groupRows->first();
                $targetClassIds = [];
                foreach ($groupRows as $row) {
                    $srcClassId = (int) ($row->class_id ?? 0);
                    if ($srcClassId && isset($sourceIdToTargetId[$srcClassId])) {
                        $targetClassIds[] = $sourceIdToTargetId[$srcClassId];
                    } else {
                        $skippedRows++;
                    }
                }
                $targetClassIds = array_values(array_unique(array_filter($targetClassIds)));
                if (count($targetClassIds) === 0) {
                    continue;
                }

                $payload = [
                    'exam_name' => $first->exam_name,
                    'exam_title' => $first->exam_title,
                    'exam_type' => $first->exam_type,
                    'max_marks_theory' => $first->max_marks_theory,
                    'max_marks_practical' => $first->max_marks_practical,
                    'fail_percent' => $first->fail_percent,
                    'class_ids' => $targetClassIds,
                ];

                $lastNewId = $this->createExamRows(
                    $payload,
                    $targetSession,
                    (int) ($first->is_ser ?? 0),
                    auth()->id()
                );
                $copiedGroups++;
            }
        });

        $msg = "Copied {$copiedGroups} exam(s) from {$sourceSession} to {$targetSession}.";
        if ($skippedRows > 0) {
            $msg .= " Skipped {$skippedRows} class mapping(s) (missing classes in target session).";
        }

        if ($lastNewId) {
            return redirect()->route('academic.exams.edit', $lastNewId)->with('success', $msg . ' Now you can edit.');
        }

        return redirect()->back()->with('success', $msg);
    }

    private function createExamRows(array $validated, string $sessionYear, int $isSer, ?int $createdBy, ?string $examGroupId = null, int $isLocked = 0): int
    {
        $examGroupId = $examGroupId ?: (string) Str::uuid();
        $firstId = null;
        foreach ($validated['class_ids'] as $classId) {
            $payload = [
                'exam_group_id' => $examGroupId,
                'exam_name' => $validated['exam_name'],
                'exam_title' => $validated['exam_title'] ?? null,
                'exam_type' => $validated['exam_type'],
                'max_marks_theory' => $validated['max_marks_theory'] ?? null,
                'max_marks_practical' => $validated['max_marks_practical'] ?? null,
                'fail_percent' => $validated['fail_percent'] ?? null,
                'is_ser' => $isSer,
                'class_id' => $classId,
                'session_year' => $sessionYear,
                'created_by' => $createdBy,
            ];
            if (Schema::connection('dynamic')->hasColumn('academic_exam', 'is_locked')) {
                $payload['is_locked'] = $isLocked;
            }
            $created = Exam::create($payload);
            if ($firstId === null) {
                $firstId = $created->id;
            }
        }
        return (int) ($firstId ?? 0);
    }

    private function activeExamTypes()
    {
        return ExamType::query()
            ->where('is_delete', 0)
            ->orderBy('examtype')
            ->pluck('examtype')
            ->filter()
            ->values();
    }

    private function buildExamGroupQuery(Exam $exam): Builder
    {
        if (!empty($exam->exam_group_id)) {
            return Exam::query()->where('exam_group_id', $exam->exam_group_id);
        }

        $query = Exam::query()
            ->where('exam_name', $exam->exam_name)
            ->where('exam_type', $exam->exam_type)
            ->where('session_year', $exam->session_year)
            ->where('is_ser', $exam->is_ser);

        $exam->max_marks_theory === null
            ? $query->whereNull('max_marks_theory')
            : $query->where('max_marks_theory', $exam->max_marks_theory);

        $exam->max_marks_practical === null
            ? $query->whereNull('max_marks_practical')
            : $query->where('max_marks_practical', $exam->max_marks_practical);

        $exam->fail_percent === null
            ? $query->whereNull('fail_percent')
            : $query->where('fail_percent', $exam->fail_percent);

        if ($exam->created_by === null) {
            $query->whereNull('created_by');
        } else {
            $query->where('created_by', $exam->created_by);
        }

        return $query;
    }

    private function isExamGroupLocked(Exam $exam): bool
    {
        if (!Schema::connection('dynamic')->hasColumn('academic_exam', 'is_locked')) {
            return false;
        }

        return $this->buildExamGroupQuery($exam)
            ->where('is_locked', 1)
            ->exists();
    }

    private function examGroupHasMarks(array $examIds): bool
    {
        return Exam::hasMarksEntered($examIds);
    }

    /**
     * Active academic session matches the dynamically switched DB (staff session/cookie selectedYear).
     */
    private function resolveDynamicSessionYear(Request $request): ?string
    {
        $year = $request->session()->get('selectedYear');
        if (empty($year)) {
            $year = $request->cookie('selectedYear');
        }
        if (empty($year)) {
            $year = Config::get('database.connections.dynamic.database');
        }
        if (empty($year)) {
            $defaultConnection = Config::get('database.default');
            $year = Config::get("database.connections.{$defaultConnection}.database");
        }

        // Session DB names are like 2025_2026; fall back only when value looks like a session name.
        if (is_string($year) && preg_match('/^\d{4}_\d{4}$/', $year)) {
            return $year;
        }

        return null;
    }
}
