<?php
namespace App\Models\Academic;

use App\Models\Classes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Exam extends Model
{
    protected $connection = 'dynamic';
    protected $table = 'academic_exam';
    protected $fillable = [
        'exam_group_id',
        'exam_name',
        'exam_title',
        'exam_type',
        'exam_type_id',
        'max_marks_theory',
        'max_marks_practical',
        'fail_percent',
        'is_ser',
        'is_locked',
        'class_id',
        'session_year',
        'created_by',
    ];

    protected $casts = [
        'is_locked' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::deleting(function (Exam $exam) {
            // Never allow deleting an exam record if active student marks exist for it
            if (static::hasMarksEntered([(int) $exam->id])) {
                return false;
            }
        });
    }

    /**
     * Collect active marks entry and student marks counts keyed by exam ID.
     *
     * @param  array<int|string>  $examIds
     * @return array<int, array{entries_count:int, student_marks_count:int}>
     */
    public static function marksStatsByExamIds(array $examIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $examIds))));
        if (empty($ids)) {
            return [];
        }

        $schema = Schema::connection('dynamic');
        if (!$schema->hasTable('previosly_saved_marks_entry') || !$schema->hasColumn('previosly_saved_marks_entry', 'exam_id')) {
            return [];
        }

        $conn = DB::connection('dynamic');
        $stringIds = array_map('strval', $ids);
        $hasEntryDeleteCol = $schema->hasColumn('previosly_saved_marks_entry', 'is_delete');

        $entryCounts = $conn->table('previosly_saved_marks_entry')
            ->select('exam_id', DB::raw('COUNT(*) as cnt'))
            ->whereIn('exam_id', $stringIds)
            ->when($hasEntryDeleteCol, function ($q) {
                $q->where(function ($sub) {
                    $sub->where('is_delete', 0)->orWhereNull('is_delete');
                });
            })
            ->groupBy('exam_id')
            ->get();

        $stats = [];
        foreach ($entryCounts as $row) {
            $eid = (int) $row->exam_id;
            $stats[$eid] = [
                'entries_count' => (int) $row->cnt,
                'student_marks_count' => 0,
            ];
        }

        $studentMarksTable = $schema->hasTable('academic_students_marks')
            ? 'academic_students_marks'
            : ($schema->hasTable('marks') ? 'marks' : null);

        if ($studentMarksTable !== null && $schema->hasColumn($studentMarksTable, 'marks_id')) {
            $hasStuDeleteCol = $schema->hasColumn($studentMarksTable, 'is_delete');
            $studentCounts = $conn->table($studentMarksTable . ' as sm')
                ->join('previosly_saved_marks_entry as me', 'me.id', '=', 'sm.marks_id')
                ->select('me.exam_id', DB::raw('COUNT(*) as cnt'))
                ->whereIn('me.exam_id', $stringIds)
                ->when($hasEntryDeleteCol, function ($q) {
                    $q->where(function ($sub) {
                        $sub->where('me.is_delete', 0)->orWhereNull('me.is_delete');
                    });
                })
                ->when($hasStuDeleteCol, function ($q) {
                    $q->where(function ($sub) {
                        $sub->where('sm.is_delete', 0)->orWhereNull('sm.is_delete');
                    });
                })
                ->groupBy('me.exam_id')
                ->get();

            foreach ($studentCounts as $row) {
                $eid = (int) $row->exam_id;
                if (!isset($stats[$eid])) {
                    $stats[$eid] = ['entries_count' => 0, 'student_marks_count' => 0];
                }
                $stats[$eid]['student_marks_count'] = (int) $row->cnt;
            }
        }

        return $stats;
    }

    /**
     * Determine whether any exam ID in the list has active saved marks or student marks.
     *
     * @param  array<int|string>  $examIds
     */
    public static function hasMarksEntered(array $examIds): bool
    {
        foreach (static::marksStatsByExamIds($examIds) as $row) {
            if (($row['entries_count'] ?? 0) > 0 || ($row['student_marks_count'] ?? 0) > 0) {
                return true;
            }
        }

        return false;
    }

    public function classInfo()
    {
        return $this->belongsTo(Classes::class, 'class_id');
    }
}
