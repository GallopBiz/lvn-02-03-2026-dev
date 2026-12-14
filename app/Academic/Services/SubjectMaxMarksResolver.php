<?php

namespace App\Academic\Services;

use App\Models\ExamSubjectMark;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SubjectMaxMarksResolver
{
    /**
     * Resolve canonical class_name.id values for a class name (handling 06 vs 6).
     *
     * @return int[]
     */
    public static function classNameIdsFor(?string $className): array
    {
        $raw = trim((string) $className);
        if ($raw === '' || !Schema::connection('dynamic')->hasTable('class_name')) {
            return [];
        }

        $variants = array_values(array_unique(array_filter([
            $raw,
            ltrim($raw, '0'),
            ctype_digit($raw) ? str_pad((string) ((int) $raw), 2, '0', STR_PAD_LEFT) : null,
        ])));

        return DB::connection('dynamic')
            ->table('class_name')
            ->whereIn('class_name', $variants)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Check which optional subject-level columns exist on the active dynamic connection.
     */
    public static function schemaCapabilities(): array
    {
        $hasTable = Schema::connection('dynamic')->hasTable('academic_exam_subject_marks');

        return [
            'has_table' => $hasTable,
            'esm_class_id' => $hasTable && Schema::connection('dynamic')->hasColumn('academic_exam_subject_marks', 'class_id'),
            'esm_theory' => $hasTable && Schema::connection('dynamic')->hasColumn('academic_exam_subject_marks', 'max_marks_theory'),
            'esm_practical' => $hasTable && Schema::connection('dynamic')->hasColumn('academic_exam_subject_marks', 'max_marks_practical'),
            'entry_theory' => Schema::connection('dynamic')->hasTable('previosly_saved_marks_entry')
                && Schema::connection('dynamic')->hasColumn('previosly_saved_marks_entry', 'max_marks_theory'),
            'entry_practical' => Schema::connection('dynamic')->hasTable('previosly_saved_marks_entry')
                && Schema::connection('dynamic')->hasColumn('previosly_saved_marks_entry', 'max_marks_practical'),
            'entry_max' => Schema::connection('dynamic')->hasTable('previosly_saved_marks_entry')
                && Schema::connection('dynamic')->hasColumn('previosly_saved_marks_entry', 'max_marks'),
        ];
    }

    /**
     * Persist subject-level theory/practical/total max marks for an exam, class, and subject.
     */
    public static function sync(
        int $examId,
        ?int $classId,
        int $subjectId,
        ?float $maxTheory,
        ?float $maxPractical,
        ?float $maxTotal = null
    ): void {
        if ($examId <= 0 || $subjectId <= 0) {
            return;
        }

        if ($maxTheory === null && $maxPractical === null && ($maxTotal === null || $maxTotal <= 0)) {
            return;
        }

        $caps = self::schemaCapabilities();
        if (!$caps['has_table'] || !$caps['esm_theory'] || !$caps['esm_practical']) {
            return;
        }

        $theory = $maxTheory !== null ? max(0.0, $maxTheory) : 0.0;
        $practical = $maxPractical !== null ? max(0.0, $maxPractical) : 0.0;
        $total = ($maxTotal !== null && $maxTotal > 0) ? $maxTotal : ($theory + $practical);

        $attributes = [
            'exam_id' => $examId,
            'subject_id' => $subjectId,
        ];
        if ($caps['esm_class_id']) {
            $attributes['class_id'] = $classId ?: null;
        }

        $existing = ExamSubjectMark::query()->where($attributes)->first();

        $values = [
            'min_marks' => $existing->min_marks ?? 0,
            'max_marks' => $total,
            'max_marks_theory' => $theory,
            'max_marks_practical' => $practical,
        ];

        if ($existing) {
            $existing->update($values);
        } else {
            ExamSubjectMark::create(array_merge($attributes, $values));
        }
    }

    /**
     * Resolve subject-level max marks before falling back to exam defaults.
     *
     * @return array{theory: ?float, practical: ?float, max_marks: float, source: string, has_subject_override: bool}
     */
    public static function resolve(
        int $examId,
        ?int $classId,
        int $subjectId,
        $marksEntry = null,
        $exam = null,
        ?string $className = null
    ): array {
        $caps = self::schemaCapabilities();

        if ($marksEntry && $caps['entry_theory'] && $caps['entry_practical']) {
            $hasEntryTheory = $marksEntry->max_marks_theory !== null && $marksEntry->max_marks_theory !== '';
            $hasEntryPractical = $marksEntry->max_marks_practical !== null && $marksEntry->max_marks_practical !== '';
            $hasEntryMax = $caps['entry_max'] && $marksEntry->max_marks !== null && (float) $marksEntry->max_marks > 0;

            if ($hasEntryTheory || $hasEntryPractical) {
                $theory = (float) ($marksEntry->max_marks_theory ?? 0);
                $practical = (float) ($marksEntry->max_marks_practical ?? 0);
                $maxMarks = $hasEntryMax ? (float) $marksEntry->max_marks : ($theory + $practical);

                return [
                    'theory' => $theory,
                    'practical' => $practical,
                    'max_marks' => $maxMarks,
                    'source' => 'entry',
                    'has_subject_override' => true,
                ];
            }
        }

        $subjectRow = self::findSubjectMarkRow($examId, $classId, $subjectId, $className, $caps);
        if ($subjectRow) {
            $hasRowTheory = $caps['esm_theory'] && $subjectRow->max_marks_theory !== null && $subjectRow->max_marks_theory !== '';
            $hasRowPractical = $caps['esm_practical'] && $subjectRow->max_marks_practical !== null && $subjectRow->max_marks_practical !== '';

            if ($hasRowTheory || $hasRowPractical) {
                $theory = (float) ($subjectRow->max_marks_theory ?? 0);
                $practical = (float) ($subjectRow->max_marks_practical ?? 0);
                $rowMax = (float) ($subjectRow->max_marks ?? 0);
                $maxMarks = $rowMax > 0 ? $rowMax : ($theory + $practical);

                return [
                    'theory' => $theory,
                    'practical' => $practical,
                    'max_marks' => $maxMarks,
                    'source' => (!empty($subjectRow->class_id) ? 'subject_class' : 'subject'),
                    'has_subject_override' => true,
                ];
            }
        }

        if ($exam === null && $examId > 0 && Schema::connection('dynamic')->hasTable('academic_exam')) {
            $exam = DB::connection('dynamic')->table('academic_exam')->where('id', $examId)->first();
        }

        $examTheory = ($exam && $exam->max_marks_theory !== null && $exam->max_marks_theory !== '') ? (float) $exam->max_marks_theory : null;
        $examPractical = ($exam && $exam->max_marks_practical !== null && $exam->max_marks_practical !== '') ? (float) $exam->max_marks_practical : null;
        $legacyRowMax = ($subjectRow && (float) ($subjectRow->max_marks ?? 0) > 0) ? (float) $subjectRow->max_marks : 0.0;

        $examTotal = (float) ($examTheory ?? 0) + (float) ($examPractical ?? 0);
        $maxMarks = $legacyRowMax > 0 ? $legacyRowMax : $examTotal;

        return [
            'theory' => $examTheory,
            'practical' => $examPractical,
            'max_marks' => $maxMarks,
            'source' => $legacyRowMax > 0 ? 'subject_legacy_max' : ($exam ? 'exam' : 'default'),
            'has_subject_override' => false,
        ];
    }

    /**
     * Build a JS/controller lookup map of saved subject-level max marks keyed by "{exam_id}_{class_id}_{subject_id}" and "{exam_id}_{subject_id}".
     */
    public static function buildLookupMap(): array
    {
        $caps = self::schemaCapabilities();
        if (!$caps['has_table'] || !$caps['esm_theory'] || !$caps['esm_practical']) {
            return [];
        }

        $map = [];
        $rows = ExamSubjectMark::query()
            ->where(function ($q) {
                $q->whereNotNull('max_marks_theory')
                    ->orWhereNotNull('max_marks_practical');
            })
            ->orderBy('id')
            ->get();

        foreach ($rows as $row) {
            $payload = [
                'max_marks_theory' => (float) ($row->max_marks_theory ?? 0),
                'max_marks_practical' => (float) ($row->max_marks_practical ?? 0),
                'max_marks' => (float) ($row->max_marks ?? 0),
            ];
            $rowClassId = $caps['esm_class_id'] ? ($row->class_id ?? null) : null;
            if (!empty($rowClassId)) {
                $map[$row->exam_id . '_' . $rowClassId . '_' . $row->subject_id] = $payload;
            } else {
                $map[$row->exam_id . '_' . $row->subject_id] = $payload;
            }
        }

        return $map;
    }

    private static function findSubjectMarkRow(
        int $examId,
        ?int $classId,
        int $subjectId,
        ?string $className,
        array $caps
    ): ?ExamSubjectMark {
        if (!$caps['has_table'] || $examId <= 0 || $subjectId <= 0) {
            return null;
        }

        if ($caps['esm_class_id']) {
            $candidateClassIds = [];
            if ($className !== null && trim($className) !== '') {
                $candidateClassIds = self::classNameIdsFor($className);
            }
            if ($classId) {
                $candidateClassIds[] = (int) $classId;
            }
            $candidateClassIds = array_values(array_unique(array_filter($candidateClassIds)));

            if (!empty($candidateClassIds)) {
                $byClass = ExamSubjectMark::query()
                    ->where('exam_id', $examId)
                    ->where('subject_id', $subjectId)
                    ->whereIn('class_id', $candidateClassIds)
                    ->orderByDesc('id')
                    ->first();
                if ($byClass) {
                    return $byClass;
                }
            }

            $globalRow = ExamSubjectMark::query()
                ->where('exam_id', $examId)
                ->where('subject_id', $subjectId)
                ->whereNull('class_id')
                ->orderByDesc('id')
                ->first();
            if ($globalRow) {
                return $globalRow;
            }
        }

        return ExamSubjectMark::query()
            ->where('exam_id', $examId)
            ->where('subject_id', $subjectId)
            ->orderByDesc('id')
            ->first();
    }
}
