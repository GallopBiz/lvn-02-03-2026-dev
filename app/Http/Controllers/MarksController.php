<?php

namespace App\Http\Controllers;
use DB;
use App\Models\Marks;
use App\Models\Subject;
use App\Models\Teachers;
use App\Models\Classname;
use App\Models\Classes;
use App\Models\Tablemarks;
use App\Models\CommanModel;
use Illuminate\Http\Request;
use App\Models\TeacherSubject;
use App\Models\ExamSubjectMark;
use App\Academic\Services\SubjectMaxMarksResolver;
use App\Models\InternalAssessmentMaster;
use App\Models\SubjectCombination;
use App\Http\Controllers\Controller;
use App\Models\SubjectAssignStudent;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;

class MarksController extends Controller
{
    private ?array $marksColumns = null;

    // public function index(){T
    //     return view('backend.AcademicsModules.stream');
    // }

    public function index(){
        $staffEmployeeId = $this->staffEmployeeId();

        $stream = $this->accessibleMarksQuery()
            ->with(['Class', 'Subject', 'Teacher.biometricDetails', 'Exammaster'])
            ->latest('id')
            ->get();
        //$teacherlist = Teachers::select('teacher_name')->distinct()->get();
        $examslist = $this->accessibleAcademicExams();
        if ($this->isStaffMarksUser()) {
            $teacherSubjects = $this->accessibleTeacherSubjects()
                ->with(['Class', 'Subject', 'Teacher.biometricDetails'])
                ->get();

            $classlist = $teacherSubjects->pluck('Class')->filter()->unique('id')->values();
            $subjectlist = $teacherSubjects->pluck('Subject')->filter()->unique('id')->values();
            $teacherlist = $teacherSubjects->unique('teacher_id')->values();
        } else {
            $classlist = Classname::select('id', 'class_name')->where('is_delete', 0)->get();
            $subjectlist = Subject::select('id', 'subject_name', 'subject_type')->where('is_delete', 0)->get();
            $teacherlist = TeacherSubject::where('is_delete', 0)->with('Teacher.biometricDetails')->get()->unique('teacher_id')->values();
        }
        $isStaffMarksUser = $this->isStaffMarksUser();
        $internalAssessments = $this->activeInternalAssessments();
        $gradeRanges = $this->activeGradeRanges();
        $subjectMaxMarksMap = SubjectMaxMarksResolver::buildLookupMap();
        return view('backend.AcademicsModules.marks', compact('classlist','stream','teacherlist','examslist','subjectlist', 'isStaffMarksUser', 'staffEmployeeId', 'internalAssessments', 'gradeRanges', 'subjectMaxMarksMap'));
    }


    public function create(Request $request){
        if (is_string($request->students)) {
            $decoded = json_decode($request->students, true);
            if (is_array($decoded)) {
                $request->merge(['students' => $decoded]);
            }
        }
        $validator = $this->validateMarksRequest($request);
        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'message' => $validator->errors()->first()], 422);
        }

        $teacherId = $this->resolveTeacherId($request);
        if (!$this->canAccessAssignment($teacherId, $request->class_name, $request->section_name, $request->subject_name)) {
            return response()->json(['status' => 'error', 'message' => 'You are not allowed to enter marks for this class/subject.'], 403);
        }
        if ($this->isStaffExamLocked($request->exam_name)) {
            return response()->json(['status' => 'error', 'message' => $this->lockedExamMessage()], 403);
        }
        $isNonAcademic = $this->isNonAcademicSubject($request->subject_name);
        if (!$isNonAcademic) {
            if ($message = $this->validateStudentMarksAgainstExamConfig($request)) {
                return response()->json(['status' => 'error', 'message' => $message], 422);
            }
            // $this->applyPtMarksConversionToRequest($request);
            $this->applyTotalMarksRoundingToRequest($request);
            $this->applyGradesToRequest($request);
        }

        $submittedMax = $this->extractSubmittedMaxMarks($request, $isNonAcademic);

        $data = [
            "teacher_id" => $teacherId,
            "class_id" => $request->class_name,
            "section_name" => $request->section_name,
            "exam_id" => $request->exam_name,
            "subject_id" => $request->subject_name,
            "Stream_id" => $request->stream_id ?? null,

        ];
        if ($submittedMax['has_values']) {
            $caps = SubjectMaxMarksResolver::schemaCapabilities();
            if ($caps['entry_theory']) {
                $data['max_marks_theory'] = $submittedMax['theory'];
            }
            if ($caps['entry_practical']) {
                $data['max_marks_practical'] = $submittedMax['practical'];
            }
            if ($caps['entry_max']) {
                $data['max_marks'] = $submittedMax['max_marks'];
            }
        }

        $matchingEntries = $this->sameMarksEntryQuery($teacherId, $request->class_name, $request->section_name, $request->exam_name, $request->subject_name)
            ->orderBy('id')
            ->get();
        $mark = $matchingEntries->first();
        if ($mark) {
            if ($this->isStaffMarksUser() && $this->isMarksEntryLocked($mark)) {
                return response()->json(['status' => 'error', 'message' => $this->lockedMarksEntryMessage()], 403);
            }
            $mark->update($data);
            $duplicateIds = $matchingEntries->skip(1)->pluck('id');
            if ($duplicateIds->isNotEmpty()) {
                Marks::whereIn('id', $duplicateIds)->update(['is_delete' => 1]);
            }
        } else {
            $mark = Marks::create($data);
        }
        $id = $mark->id;

        if ($submittedMax['has_values']) {
            SubjectMaxMarksResolver::sync(
                (int) $request->exam_name,
                (int) $request->class_name,
                (int) $request->subject_name,
                $submittedMax['theory'],
                $submittedMax['practical'],
                $submittedMax['max_marks']
            );
        }

        $marksdata = $request->students;

        $this->saveStudentMarks($id, $marksdata);
        $response = [
            "status" => "success",
            "marks_id" => $id,
            "mode" => $mark->wasRecentlyCreated ? "created" : "updated",
            "redirect_url" => url($this->marksRoutePrefix() . 'view-marks/' . $id),
            "subject_max_marks" => $submittedMax['has_values'] ? [
                'max_marks_theory' => $submittedMax['theory'],
                'max_marks_practical' => $submittedMax['practical'],
                'max_marks' => $submittedMax['max_marks'],
            ] : null,
        ];
        return response()->json($response);


        // return "success";
        // Marks::create($request->post());
        // return redirect()->route('marks')->with('success','  marks has been created successfully.');
    }

    public function classstudentdata(Request $request){
        $section_name = $request->section_name;
        $subjectId = $request->subject_id;
        $classId = $request->class;

        if (!$this->canAccessAssignment($this->resolveTeacherId($request), $classId, $section_name, $subjectId)) {
            return response()->json(['students' => [], 'message' => 'You are not allowed to access this class/subject.'], 403);
        }
        if ($this->isStaffExamLocked($request->exam_id ?? $request->exam_name)) {
            return response()->json(['students' => [], 'message' => $this->lockedExamMessage()], 403);
        }

        $className = Classname::where('id', $classId)->value('class_name');
        if (!$className) {
            return ['students' => []];
        }

        $classLevel = $this->classLevel($className);
        $eligibleStudentIds = collect();
        $shouldApplyCombinationFilter = false;

        if ($classLevel >= 11) {
            // Preserve existing Classes 11 and 12 marks entry logic unchanged
            $eligibleStudentIds = $this->studentIdsForSubjectCombination($className, $section_name, $subjectId);
            $hasSubjectAssignments = $eligibleStudentIds->isNotEmpty();
            $shouldApplyCombinationFilter = $hasSubjectAssignments;
        } elseif ($this->isNurseryToClassTen($className)) {
            $eligibleStudentIds = !empty($subjectId)
                ? $this->studentIdsForCombinationSubject($className, (string) $section_name, $subjectId)
                : collect();
            $shouldApplyCombinationFilter = true;
        }

        if ($shouldApplyCombinationFilter && $eligibleStudentIds->isEmpty()) {
            return ['students' => []];
        }

        $studentsQuery = DB::connection('dynamic')->table('student_registration')
            ->where(function ($query) {
                $query->where('is_archived', 0)
                    ->orWhereNull('is_archived');
            })
            ->where(function ($query) {
                $query->where('next_year', 0)
                    ->orWhereNull('next_year');
            })
            ->where(function ($query) use ($classId, $className) {
                $query->where('class_id', $classId)
                    ->orWhere('class_name', $className);
            })
            ->where(function ($query) use ($section_name) {
                $query->where('section_name', $section_name)
                    ->orWhereJsonContains('json_str->section_name', $section_name);
            });

        if ($shouldApplyCombinationFilter) {
            $studentsQuery->whereIn('id', $eligibleStudentIds);
        }

        $students = $studentsQuery->orderBy('student_name')->get();

        // Enforce student visibility rule: Selected Date >= Student Registration Date
        $asOfDate = $request->input('date', $request->input('exam_date'));
        if (empty($asOfDate)) {
            $examId = $request->input('exam_id', $request->input('exam_name'));
            if ($examId) {
                $examObj = DB::connection('dynamic')->table('academic_exam')->where('id', $examId)->first();
                if ($examObj && !empty($examObj->created_at)) {
                    $asOfDate = Carbon::parse($examObj->created_at)->toDateString();
                }
            }
        }
        if (empty($asOfDate)) {
            $asOfDate = now()->toDateString();
        }

        $students = $this->filterStudentsByRegistrationDate($students, $asOfDate);

        $rollMap = $this->studentRollMap($className, $section_name, $request->exam_id ?? $request->exam_name);
        $data['students'] = $students->map(function ($student) use ($rollMap) {
            $student->roll_no = $rollMap->get($student->id, '');
            return $student;
        });

        return $data;
    }

    public function checkMarksEntryStatus(Request $request)
    {
        $teacherId = $this->resolveTeacherId($request);
        if (!$this->canAccessAssignment($teacherId, $request->class_name, $request->section_name, $request->subject_name)) {
            return response()->json(['exists' => false, 'message' => 'You are not allowed to access this class/subject.'], 403);
        }

        $entry = $this->sameMarksEntryQuery($teacherId, $request->class_name, $request->section_name, $request->exam_name, $request->subject_name)->first();
        $isExamLocked = $this->isStaffExamLocked($request->exam_name);
        $isEntryLocked = $entry ? $this->isMarksEntryLocked($entry) : false;

        $msg = null;
        if ($isExamLocked) {
            $msg = $this->lockedExamMessage();
        } elseif ($isEntryLocked) {
            $msg = 'Marks entry is locked and finalized for marksheet printing. Only Admin can unlock it.';
        } elseif ($entry) {
            $msg = 'Marks entry is already completed for the selected class, section, exam and subject.';
        }

        return response()->json([
            'exists' => (bool) $entry,
            'is_locked' => $isExamLocked || $isEntryLocked,
            'is_entry_locked' => $isEntryLocked,
            'is_exam_locked' => $isExamLocked,
            'marks_id' => $entry->id ?? null,
            'edit_url' => $entry ? url($this->marksRoutePrefix() . 'view-marks/' . $entry->id) : null,
            'message' => $msg,
        ]);
    }

    public function grade_percentage(Request $request) {
        $percentage = (float) ($request->post('percentage') ?? 0);
        $maxMarks = (float) ($request->post('max_marks') ?? 0);
        $data = $this->gradeFromMaster($percentage, $maxMarks);

        return response()->json($data);
    }


    public function view($id){
        $stream_master = $this->accessibleMarksQuery()->where('id', $id)->firstOrFail();//Marks::where('is_delete',0)->get();
        $staffEmployeeId = $this->staffEmployeeId();
        $stream = $this->accessibleMarksQuery()
            ->with(['Class', 'Subject', 'Teacher.biometricDetails', 'Exammaster'])
            ->latest('id')
            ->get();
        $teacherlist = $this->accessibleTeacherSubjects()->with('Teacher.biometricDetails')->groupBy('teacher_id')->get();
        $examslist = $this->accessibleAcademicExams();
        //$classlist = DB::table('classes')->select('class_name')->distinct()->get();
        $classlist = Classname::select('class_name','id')->where('id',$stream_master->class_id)->first();
        $subjectlist = $this->accessibleTeacherSubjects()
            ->with('Subject')
            ->groupBy('subject_id')
            ->get()
            ->pluck('Subject')
            ->filter()
            ->values();
        $className = $classlist->class_name ?? '';
        $sectionName = $stream_master->section_name ?? '';
        $classId = $stream_master->class_id;
        $studentMarksTable = $this->studentMarksTable();

        $savedMarks = DB::connection('dynamic')->table($studentMarksTable)
            ->where('marks_id', $stream_master->id)
            ->get()
            ->keyBy('student_id');

        $classLevel = $this->classLevel($className);
        $eligibleStudentIds = collect();
        $shouldApplyCombinationFilter = false;

        if ($classLevel >= 11) {
            // Preserve existing Classes 11 and 12 marks entry logic unchanged
            $eligibleStudentIds = $this->studentIdsForSubjectCombination($className, $sectionName, $stream_master->subject_id);
            $hasSubjectAssignments = $eligibleStudentIds->isNotEmpty();
            $shouldApplyCombinationFilter = $hasSubjectAssignments;
        } elseif ($this->isNurseryToClassTen($className)) {
            $eligibleStudentIds = !empty($stream_master->subject_id)
                ? $this->studentIdsForCombinationSubject($className, (string) $sectionName, $stream_master->subject_id)
                : collect();
            $savedStudentIdsForComb = $savedMarks->keys()->map(fn ($sid) => (int) $sid)->filter()->values();
            if ($savedStudentIdsForComb->isNotEmpty()) {
                $eligibleStudentIds = $eligibleStudentIds->concat($savedStudentIdsForComb)->unique()->values();
            }
            $shouldApplyCombinationFilter = true;
        }

        $studentsQuery = DB::connection('dynamic')->table('student_registration')
            ->where(function ($query) {
                $query->where('student_registration.is_archived', 0)
                    ->orWhereNull('student_registration.is_archived');
            })
            ->where(function ($query) {
                $query->where('student_registration.next_year', 0)
                    ->orWhereNull('student_registration.next_year');
            })
            ->where(function ($query) use ($classId, $className) {
                $query->where('student_registration.class_id', $classId)
                    ->orWhere('student_registration.class_name', $className);
            })
            ->where(function ($query) use ($sectionName) {
                $query->where('student_registration.section_name', $sectionName)
                    ->orWhereJsonContains('student_registration.json_str->section_name', $sectionName);
            });

        if ($shouldApplyCombinationFilter) {
            if ($eligibleStudentIds->isEmpty()) {
                $studentsQuery->whereRaw('1 = 0');
            } else {
                $studentsQuery->whereIn('student_registration.id', $eligibleStudentIds);
            }
        }

        $students = $studentsQuery->orderBy('student_name')->get();

        // Enforce student visibility rule while preserving historical data
        $asOfDate = !empty($stream_master->create_date)
            ? Carbon::parse($stream_master->create_date)->toDateString()
            : (!empty($stream_master->created_at) ? Carbon::parse($stream_master->created_at)->toDateString() : now()->toDateString());

        $filteredStudents = $this->filterStudentsByRegistrationDate($students, $asOfDate);
        $savedStudentIds = $savedMarks->pluck('student_id')->all();
        if (!empty($savedStudentIds)) {
            $historicalStudents = $students->whereIn('id', $savedStudentIds);
            $students = $filteredStudents->concat($historicalStudents)->unique('id')->values();
        } else {
            $students = $filteredStudents;
        }

        $rollMap = $this->studentRollMap($className, $sectionName, $stream_master->exam_id ?? null);
        $exam = DB::connection('dynamic')->table('academic_exam')->where('id', $stream_master->exam_id)->first();
        $resolvedSubjectConfig = SubjectMaxMarksResolver::resolve(
            (int) ($stream_master->exam_id ?? 0),
            (int) ($stream_master->class_id ?? 0),
            (int) ($stream_master->subject_id ?? 0),
            $stream_master,
            $exam,
            $className
        );
        $examTheory = (float) ($resolvedSubjectConfig['theory'] ?? 0);
        $examPractical = (float) ($resolvedSubjectConfig['practical'] ?? 0);
        $hasIa = $savedMarks->contains(function ($row) {
            if (empty($row->internal_assessment_marks)) {
                return false;
            }
            $decoded = is_string($row->internal_assessment_marks) ? json_decode($row->internal_assessment_marks, true) : $row->internal_assessment_marks;
            if (!is_array($decoded)) {
                return trim((string) $row->internal_assessment_marks) !== '';
            }
            foreach ($decoded as $val) {
                if ($val !== null && $val !== '') {
                    return true;
                }
            }
            return false;
        });

        $configuredMax = (float) ($resolvedSubjectConfig['max_marks'] ?? 0);
        $sumMax = $examTheory + $examPractical;
        if ($hasIa) {
            $examMaxMarks = 100.0;
        } elseif ($sumMax > 0) {
            $examMaxMarks = $sumMax;
        } elseif ($configuredMax > 0) {
            $examMaxMarks = $configuredMax;
        } else {
            $examMaxMarks = 0.0;
        }
        if ($examMaxMarks <= 0) {
            $examMaxMarks = 100.0;
        }

        $isNonAcademic = $this->isNonAcademicSubject($stream_master->subject_id);

        $marksData = $students->map(function ($student) use ($savedMarks, $rollMap, $examMaxMarks, $isNonAcademic) {
            $saved = $savedMarks->get($student->id);
            $markObj = new \stdClass();
            $markObj->student_id = $student->id;
            $markObj->student_name = $student->student_name;
            $markObj->scholar_no = $saved->scholar_no ?? ($student->scholar_no ?? '');
            $markObj->roll_no = $saved->roll_no ?? $rollMap->get($student->id, '');
            $markObj->is_absent = $saved->is_absent ?? 0;
            $markObj->is_absent_pr = $saved->is_absent_pr ?? 0;

            $savedTheory = $saved ? ($saved->mark_theory ?? $saved->subject_marks ?? null) : null;
            $savedPractical = $saved ? ($saved->mark_practical ?? null) : null;
            $savedTotal = $saved ? ($saved->total_marks ?? null) : null;

            $markObj->mark_theory = ($savedTheory !== null && $savedTheory !== '') ? $savedTheory : '';
            $markObj->mark_practical = ($savedPractical !== null && $savedPractical !== '') ? $savedPractical : '';
            $markObj->internal_assessment_marks = $saved->internal_assessment_marks ?? null;

            $hasAnyMark = ($markObj->mark_theory !== '') || ($markObj->mark_practical !== '');
            if (!$hasAnyMark && !empty($markObj->internal_assessment_marks)) {
                $decodedIa = is_string($markObj->internal_assessment_marks)
                    ? json_decode($markObj->internal_assessment_marks, true)
                    : $markObj->internal_assessment_marks;
                if (!empty($decodedIa) && is_array($decodedIa)) {
                    foreach ($decodedIa as $v) {
                        if ($v !== null && $v !== '') {
                            $hasAnyMark = true;
                            break;
                        }
                    }
                }
            }

            if ($savedTotal !== null && $savedTotal !== '') {
                $totalMarks = $this->roundHalfUp((float) $savedTotal);
                $markObj->total_marks = $totalMarks;
            } elseif ($hasAnyMark) {
                $totalMarks = $this->roundHalfUp((float) ($markObj->mark_theory ?: 0) + (float) ($markObj->mark_practical ?: 0));
                $markObj->total_marks = $totalMarks;
            } else {
                $totalMarks = null;
                $markObj->total_marks = '';
            }

            if ($isNonAcademic) {
                $markObj->grade = $saved->grade ?? $saved->overall_grade ?? '';
                $markObj->overall_grade = $markObj->grade;
            } else {
                if ($totalMarks !== null) {
                    $calculatedGrade = $this->gradeFromMaster($totalMarks, $examMaxMarks);
                    if (empty($saved->grade) || $saved->grade === '' || $saved->grade !== $calculatedGrade) {
                        $markObj->grade = $calculatedGrade;
                        $markObj->overall_grade = $calculatedGrade;
                    } else {
                        $markObj->grade = $saved->grade;
                        $markObj->overall_grade = $saved->overall_grade ?? $saved->grade;
                    }
                } else {
                    $markObj->grade = $saved->grade ?? '';
                    $markObj->overall_grade = $saved->overall_grade ?? $markObj->grade;
                }
            }
            return $markObj;
        });
            //dd($marksData);
        // return $stream_master;
        //dd($classlist);
        $isStaffMarksUser = $this->isStaffMarksUser();
        $internalAssessments = $this->activeInternalAssessments();
        $gradeRanges = $this->activeGradeRanges();
        $subjectMaxMarksMap = SubjectMaxMarksResolver::buildLookupMap();
        return view('backend.AcademicsModules.marks', compact('marksData', 'classlist','stream_master','stream','teacherlist','examslist','subjectlist', 'isStaffMarksUser', 'staffEmployeeId', 'internalAssessments', 'gradeRanges', 'isNonAcademic', 'subjectMaxMarksMap', 'resolvedSubjectConfig'));
    }

    public function store(Request $request){
        if (is_string($request->students)) {
            $decoded = json_decode($request->students, true);
            if (is_array($decoded)) {
                $request->merge(['students' => $decoded]);
            }
        }
        $validator = $this->validateMarksRequest($request, true);
        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'message' => $validator->errors()->first()], 422);
        }

        $marksId = $request->marks_id;
        $existingEntry = $this->accessibleMarksQuery()->where('id', $marksId)->first();
        if (!$existingEntry) {
            return response()->json(['status' => 'error', 'message' => 'Marks entry not found or access denied.'], 403);
        }
        if ($this->isStaffMarksUser() && $this->isMarksEntryLocked($existingEntry)) {
            return response()->json(['status' => 'error', 'message' => $this->lockedMarksEntryMessage()], 403);
        }

        $teacherId = $this->resolveTeacherId($request);
        if (!$this->canAccessAssignment($teacherId, $request->class_name, $request->section_name, $request->subject_name)) {
            return response()->json(['status' => 'error', 'message' => 'You are not allowed to update marks for this class/subject.'], 403);
        }
        if ($this->isStaffExamLocked($request->exam_name)) {
            return response()->json(['status' => 'error', 'message' => $this->lockedExamMessage()], 403);
        }
        $isNonAcademic = $this->isNonAcademicSubject($request->subject_name);
        if (!$isNonAcademic) {
            if ($message = $this->validateStudentMarksAgainstExamConfig($request)) {
                return response()->json(['status' => 'error', 'message' => $message], 422);
            }
            // $this->applyPtMarksConversionToRequest($request);
            $this->applyTotalMarksRoundingToRequest($request);
            $this->applyGradesToRequest($request);
        }

        $submittedMax = $this->extractSubmittedMaxMarks($request, $isNonAcademic);

        $mainData = [
            "teacher_id" => $teacherId,
            "class_id" => $request->class_name,
            "section_name" => $request->section_name,
            "exam_id" => $request->exam_name,
            "subject_id" => $request->subject_name,
            "Stream_id" => $request->stream_id ?? null,
        ];
        if ($submittedMax['has_values']) {
            $caps = SubjectMaxMarksResolver::schemaCapabilities();
            if ($caps['entry_theory']) {
                $mainData['max_marks_theory'] = $submittedMax['theory'];
            }
            if ($caps['entry_practical']) {
                $mainData['max_marks_practical'] = $submittedMax['practical'];
            }
            if ($caps['entry_max']) {
                $mainData['max_marks'] = $submittedMax['max_marks'];
            }
        }
    
        Marks::where('id', $marksId)->update($mainData);

        if ($submittedMax['has_values']) {
            SubjectMaxMarksResolver::sync(
                (int) $request->exam_name,
                (int) $request->class_name,
                (int) $request->subject_name,
                $submittedMax['theory'],
                $submittedMax['practical'],
                $submittedMax['max_marks']
            );
        }
    
        $this->saveStudentMarks($marksId, $request->students);
    
        return response()->json([
            "status" => "success",
            "subject_max_marks" => $submittedMax['has_values'] ? [
                'max_marks_theory' => $submittedMax['theory'],
                'max_marks_practical' => $submittedMax['practical'],
                'max_marks' => $submittedMax['max_marks'],
            ] : null,
        ]);
    }

    public function marks_delete($id)
    {
        // echo $id;
        // exit;
        $a = explode('-',$id);
        $b = $a[1];
        $c = $a[0];
        $entry = $this->accessibleMarksQuery()->where('id', $b)->first();
        if (!$entry) {
            abort(403, 'You are not allowed to delete this marks entry.');
        }
        if ($this->isStaffMarksUser() && $this->isMarksEntryLocked($entry)) {
            return redirect()->route('staff.marks')->with('error', $this->lockedMarksEntryMessage());
        }
        if ($this->isStaffExamLocked($entry->exam_id)) {
            return redirect()->route('staff.marks')->with('error', $this->lockedExamMessage());
        }
        if ($c !== 'previosly_saved_marks_entry') {
            abort(400, 'Invalid marks table.');
        }

        $updated = DB::connection('dynamic')->table($c)->where('id', $b)->update(['is_delete' => 1]);
        if($updated){
            return redirect()->route($this->isStaffMarksUser() ? 'staff.marks' : 'marks')->with('success', 'Record successfully removed');
        }

        return redirect()->route($this->isStaffMarksUser() ? 'staff.marks' : 'marks')->with('error', 'Record not removed');
    }

    public function delete($id){
        $stream = $this->accessibleMarksQuery()->where('id', $id)->firstOrFail();
        $stream->delete();
        return redirect()->route('marks')->with('success','Deleted successfully.');
    }

    public function lockEntry($id)
    {
        $entry = $this->accessibleMarksQuery()->where('id', $id)->firstOrFail();
        if ($this->isStaffMarksUser() && $this->isStaffExamLocked($entry->exam_id)) {
            if (request()->expectsJson() || request()->ajax()) {
                return response()->json(['status' => 'error', 'message' => $this->lockedExamMessage()], 403);
            }
            return redirect()->to(url($this->marksRoutePrefix() . 'view-marks/' . $entry->id))->with('error', $this->lockedExamMessage());
        }

        $entry->update([
            'is_locked' => 1,
            'locked_at' => now(),
            'locked_by' => $this->isStaffMarksUser() ? Auth::guard('staff')->id() : Auth::id(),
        ]);

        $message = 'Marks entry locked successfully. It is now final and ready for marksheet printing.';
        if ($this->isStaffMarksUser()) {
            $message .= ' Only admin can unlock it if modifications are needed.';
        }

        if (request()->expectsJson() || request()->ajax()) {
            return response()->json([
                'status' => 'success',
                'message' => $message,
                'marks_id' => $entry->id,
                'view_url' => url($this->marksRoutePrefix() . 'view-marks/' . $entry->id),
            ]);
        }

        return redirect()->to(url($this->marksRoutePrefix() . 'view-marks/' . $entry->id))->with('success', $message);
    }

    public function bulkLockEntries(Request $request)
    {
        $validated = $request->validate([
            'marks_ids' => 'required|array|min:1',
            'marks_ids.*' => 'required|integer|min:1|distinct',
        ]);
        $marksIds = array_map('intval', $validated['marks_ids']);
        $entries = $this->accessibleMarksQuery()->whereIn('id', $marksIds)->get();

        if ($entries->count() !== count($marksIds)) {
            return response()->json([
                'status' => 'error',
                'message' => 'One or more selected marks entries are unavailable.',
            ], 403);
        }

        if ($this->isStaffMarksUser()) {
            foreach ($entries as $entry) {
                if ($this->isStaffExamLocked($entry->exam_id)) {
                    return response()->json([
                        'status' => 'error',
                        'message' => $this->lockedExamMessage(),
                    ], 403);
                }
            }
        }

        $entriesToLock = $entries->filter(function ($entry) {
            return !$this->isMarksEntryLocked($entry);
        });
        $updatedIds = $entriesToLock->pluck('id')->values()->all();

        if ($updatedIds) {
            Marks::whereIn('id', $updatedIds)->update([
                'is_locked' => 1,
                'locked_at' => now(),
                'locked_by' => $this->isStaffMarksUser() ? Auth::guard('staff')->id() : Auth::id(),
            ]);
        }

        return response()->json([
            'status' => 'success',
            'message' => count($updatedIds)
                ? count($updatedIds) . ' marks entr' . (count($updatedIds) === 1 ? 'y' : 'ies') . ' locked successfully.'
                : 'All selected marks entries are already locked.',
            'updated_ids' => $updatedIds,
        ]);
    }

    public function lockCurrentEntry(Request $request)
    {
        $marksId = $request->input('marks_id');
        $entry = null;

        if (!empty($marksId)) {
            $entry = $this->accessibleMarksQuery()->where('id', $marksId)->first();
        }

        if (!$entry) {
            $teacherId = $this->resolveTeacherId($request);
            $classId = $request->input('class_name');
            $sectionName = $request->input('section_name');
            $examId = $request->input('exam_name');
            $subjectId = $request->input('subject_name');

            if ($this->isStaffMarksUser() && !$this->canAccessAssignment($teacherId, $classId, $sectionName, $subjectId)) {
                return response()->json(['status' => 'error', 'message' => 'You are not allowed to lock marks for this assignment.'], 403);
            }

            if ($teacherId && $classId && $sectionName && $examId && $subjectId) {
                $entry = $this->sameMarksEntryQuery($teacherId, $classId, $sectionName, $examId, $subjectId)->first();
            }
        }

        if (!$entry) {
            return response()->json(['status' => 'error', 'message' => 'No saved marks found to lock. Please save marks first.'], 404);
        }

        if ($this->isStaffMarksUser() && $this->isStaffExamLocked($entry->exam_id)) {
            return response()->json(['status' => 'error', 'message' => $this->lockedExamMessage()], 403);
        }

        $entry->update([
            'is_locked' => 1,
            'locked_at' => now(),
            'locked_by' => $this->isStaffMarksUser() ? Auth::guard('staff')->id() : Auth::id(),
        ]);

        $message = 'Marks entry locked successfully. It is now final and ready for marksheet printing.';
        if ($this->isStaffMarksUser()) {
            $message .= ' Only admin can unlock it if modifications are needed.';
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'success',
                'message' => $message,
                'marks_id' => $entry->id,
                'view_url' => url($this->marksRoutePrefix() . 'view-marks/' . $entry->id),
            ]);
        }

        return redirect()->to(url($this->marksRoutePrefix() . 'view-marks/' . $entry->id))->with('success', $message);
    }

    public function unlockEntry($id)
    {
        if ($this->isStaffMarksUser()) {
            abort(403, 'Only admin can unlock marks entries.');
        }

        $entry = Marks::where('is_delete', 0)->where('id', $id)->firstOrFail();
        $entry->update([
            'is_locked' => 0,
            'locked_at' => null,
            'locked_by' => null,
        ]);

        $message = 'Marks entry unlocked successfully. Teachers can now update marks.';

        if (request()->expectsJson() || request()->ajax()) {
            return response()->json([
                'status' => 'success',
                'message' => $message,
                'marks_id' => $entry->id,
                'view_url' => url('view-marks/' . $entry->id),
            ]);
        }

        return redirect()->to(url('view-marks/' . $entry->id))->with('success', $message);
    }

    public function bulkUnlockEntries(Request $request)
    {
        if ($this->isStaffMarksUser()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Only admin can unlock marks entries.',
            ], 403);
        }

        $validated = $request->validate([
            'marks_ids' => 'required|array|min:1',
            'marks_ids.*' => 'required|integer|min:1|distinct',
        ]);
        $marksIds = array_map('intval', $validated['marks_ids']);
        $entries = Marks::where('is_delete', 0)->whereIn('id', $marksIds)->get();

        if ($entries->count() !== count($marksIds)) {
            return response()->json([
                'status' => 'error',
                'message' => 'One or more selected marks entries are unavailable.',
            ], 404);
        }

        $entriesToUnlock = $entries->filter(function ($entry) {
            return $this->isMarksEntryLocked($entry);
        });
        $updatedIds = $entriesToUnlock->pluck('id')->values()->all();

        if ($updatedIds) {
            Marks::whereIn('id', $updatedIds)->update([
                'is_locked' => 0,
                'locked_at' => null,
                'locked_by' => null,
            ]);
        }

        return response()->json([
            'status' => 'success',
            'message' => count($updatedIds)
                ? count($updatedIds) . ' marks entr' . (count($updatedIds) === 1 ? 'y' : 'ies') . ' unlocked successfully.'
                : 'All selected marks entries are already unlocked.',
            'updated_ids' => $updatedIds,
        ]);
    }

    public function showmarks(){
        $allAccessibleExams = $this->accessibleAcademicExams();
        $examslist = $allAccessibleExams->pluck('exam_name')->filter(fn($v) => !empty(trim((string)$v)))->unique()->values();
        $examClassesMap = $this->examClassesMap();
        $sectionsByClass = $this->sectionsByClassMap();

        if ($this->isStaffMarksUser()) {
            $classIds = $this->accessibleClassIds();
            $classlist = Classname::select('id','class_name')->whereIn('id', $classIds)->get();
        } else {
            $classlist = DB::connection('dynamic')->table('classes')->select('class_name')->distinct()->get();
        }

        $term_name = (string) request('term_name', '');
        $class_name = (string) (request('classname') ?: request('class_name', ''));
        $section_name = (string) request('section_name', '');

        $filteredClasslist = collect();
        if (!empty($term_name) && isset($examClassesMap[$term_name])) {
            $filteredClasslist = collect($examClassesMap[$term_name]);
        } elseif (!empty($term_name)) {
            $filteredClasslist = $classlist->pluck('class_name')->unique()->values();
        }

        $sections = collect();
        if (!empty($class_name) && isset($sectionsByClass[$class_name])) {
            $sections = collect($sectionsByClass[$class_name]);
        }

        return view('backend.AcademicsModules.showmarks', compact(
            'classlist',
            'examslist',
            'examClassesMap',
            'sectionsByClass',
            'filteredClasslist',
            'term_name',
            'class_name',
            'section_name',
            'sections'
        ));
    }

    public function show_report_markss(Request $request){
        $section_name = $request->post('section_name');
        $class_name = $request->post('classname');
        $term_name = $request->post('term_name');
        $report_type = $request->post('report_type');
        $exam_title = $request->post('exam_title');
        $best_of_two = $request->post('best_of_two');
        $pdf_check = $request->post('pdf_check');

        if ($this->isStaffMarksUser() && !$this->canAccessClassSectionByName($class_name, $section_name)) {
            abort(403, 'You are not allowed to view marks for this class/section.');
        }

        $allAccessibleExams = $this->accessibleAcademicExams();
        $examslist = $allAccessibleExams->pluck('exam_name')->filter(fn($v) => !empty(trim((string)$v)))->unique()->values();
        $examClassesMap = $this->examClassesMap();
        $sectionsByClass = $this->sectionsByClassMap();

        if ($this->isStaffMarksUser()) {
            $classIds = $this->accessibleClassIds();
            $classlist = Classname::select('id', 'class_name')->whereIn('id', $classIds)->get();
        } else {
            $classlist = Classname::select('id', 'class_name')->where('is_delete', 0)->get();
        }

        $filteredClasslist = collect();
        if (!empty($term_name) && isset($examClassesMap[$term_name])) {
            $filteredClasslist = collect($examClassesMap[$term_name]);
        } elseif (!empty($term_name)) {
            $filteredClasslist = $classlist->pluck('class_name')->unique()->values();
        }

        $sections = collect();
        if ($class_name) {
            $sections = DB::connection('dynamic')->table('classes')
                ->where('class_name', $class_name)
                ->pluck('section_name')
                ->filter()
                ->unique()
                ->values();
        }

        $classId = Classname::where('class_name', $class_name)->value('id');
        $allowedSubjectIds = app(\App\Services\StaffReportAccessService::class)
            ->allowedSubjectIds($classId ?: $class_name, $section_name);
        $studentMarksTable = $this->studentMarksTable();

        $query = DB::connection('dynamic')
            ->table('previosly_saved_marks_entry')
            ->join($studentMarksTable, 'previosly_saved_marks_entry.id', '=', $studentMarksTable . '.marks_id')
            ->join('student_registration', $studentMarksTable . '.student_id', '=', 'student_registration.id')
            ->leftJoin('academic_exam', 'previosly_saved_marks_entry.exam_id', '=', 'academic_exam.id')
            ->leftJoin('classes', 'previosly_saved_marks_entry.class_id', '=', 'classes.id')
            ->leftJoin('subjectmaster', 'previosly_saved_marks_entry.subject_id', '=', 'subjectmaster.id');

        if (Schema::connection('dynamic')->hasColumn('previosly_saved_marks_entry', 'is_delete')) {
            $query->where(function ($q) {
                $q->where('previosly_saved_marks_entry.is_delete', 0)
                  ->orWhereNull('previosly_saved_marks_entry.is_delete');
            });
        }

        if (Schema::connection('dynamic')->hasColumn($studentMarksTable, 'is_delete')) {
            $query->where(function ($q) use ($studentMarksTable) {
                $q->where($studentMarksTable . '.is_delete', 0)
                  ->orWhereNull($studentMarksTable . '.is_delete');
            });
        }

        if ($class_name) {
            $possibleClassIds = collect([$class_name])
                ->concat(\App\Models\Classname::where('class_name', $class_name)->pluck('id'))
                ->concat(\App\Models\Classes::where('class_name', $class_name)->pluck('id'))
                ->filter()
                ->unique()
                ->map(fn($v) => (string)$v)
                ->values()
                ->all();

            $query->where(function ($q) use ($class_name, $possibleClassIds) {
                $q->whereIn('previosly_saved_marks_entry.class_id', $possibleClassIds)
                  ->orWhere('classes.class_name', $class_name);
            });
        }

        if ($section_name) {
            $query->where('previosly_saved_marks_entry.section_name', $section_name);
        }

        if ($this->isStaffMarksUser() && is_array($allowedSubjectIds)) {
            $query->whereIn('previosly_saved_marks_entry.subject_id', $allowedSubjectIds);
        }

        $selectedExamTerm = $term_name ?: $exam_title;
        if ($selectedExamTerm) {
            $query->where(function ($q) use ($selectedExamTerm) {
                $q->where('academic_exam.exam_name', $selectedExamTerm)
                  ->orWhere('academic_exam.exam_title', $selectedExamTerm)
                  ->orWhere('previosly_saved_marks_entry.exam_id', $selectedExamTerm);
            });
        }

        $query->where(function ($q) {
            $q->where('student_registration.is_archived', 0)
              ->orWhereNull('student_registration.is_archived');
        });

        $studentmarkss = $query->select(
            'previosly_saved_marks_entry.*',
            $studentMarksTable . '.*',
            'student_registration.student_name',
            'student_registration.scholar_no',
            DB::raw('COALESCE(subjectmaster.subject_name, previosly_saved_marks_entry.subject_id) as subject_name'),
            'academic_exam.exam_name',
            'academic_exam.exam_title',
            DB::raw('COALESCE(' . $studentMarksTable . '.total_marks, ' . $studentMarksTable . '.subject_marks, 0) as total_marks'),
            DB::raw('COALESCE(academic_exam.max_marks_theory, 0) + COALESCE(academic_exam.max_marks_practical, 0) as max_marks')
        )->get();

        $class_teacher = null;
        if ($classId) {
            $classTeacherRecord = TeacherSubject::with('Teacher')
                ->where('is_delete', 0)
                ->where('class_id', $classId)
                ->where(function ($q) use ($section_name) {
                    if ($section_name) {
                        $q->where('section_name', $section_name)->orWhere('section_name', 'All');
                    }
                })
                ->where('role', 'Class Teacher')
                ->first();

            if ($classTeacherRecord && $classTeacherRecord->Teacher) {
                $t = $classTeacherRecord->Teacher;
                $tName = trim(($t->first_name ?? '') . ' ' . ($t->last_name ?? ''));
                if (empty($tName)) {
                    $tName = $t->teacher_name ?? $t->name ?? '';
                }
                $class_teacher = (object) ['teacher_name' => $tName];
            }
        }

        $studentmarks = [];
        $studentmarks_grade = [];
        $studentmarks_total = [];
        $subject = [];
        $studentmarks_total_sum = [];
        $studentmarks_total_sum_max = [];
        $student_grade = [];

        $resolvedMaxCache = [];
        foreach($studentmarkss as $key => $student){
            $cacheKey = (int) ($student->exam_id ?? 0) . '_' . (int) ($student->class_id ?? 0) . '_' . (int) ($student->subject_id ?? 0);
            if (!array_key_exists($cacheKey, $resolvedMaxCache)) {
                $resolvedMaxCache[$cacheKey] = SubjectMaxMarksResolver::resolve(
                    (int) ($student->exam_id ?? 0),
                    (int) ($student->class_id ?? 0),
                    (int) ($student->subject_id ?? 0),
                    $student
                );
            }
            $resolvedMax = (float) ($resolvedMaxCache[$cacheKey]['max_marks'] ?? 0);
            $maxM = $resolvedMax > 0 ? $resolvedMax : ($student->max_marks > 0 ? $student->max_marks : 100);
            $subject[$student->subject_name] = $maxM;
            $studentmarks[$student->student_name][$student->subject_name] = $student->total_marks;
            $studentmarks_grade[$student->student_name][$student->subject_name] = $student->grade;
            if($student->subject_name != 'Sanskrit' && $student->subject_name != 'Computer Science'){
                $studentmarks[$student->student_name]['total'][] = $student->total_marks;
                $studentmarks[$student->student_name]['max_total'][] = $maxM;
            }
            $studentmarks[$student->student_name]['scholar_no'] = $student->scholar_no;
            $studentmarks_total_sum[$student->student_name] = array_sum($studentmarks[$student->student_name]['total'] ?? [0]);
            $studentmarks_total_sum_max[$student->student_name] = array_sum($studentmarks[$student->student_name]['max_total'] ?? [100]);
            $pct = ($studentmarks_total_sum_max[$student->student_name] > 0) ? ($studentmarks_total_sum[$student->student_name] / $studentmarks_total_sum_max[$student->student_name]) * 100 : 0;
            $student_grade[$student->student_name] = $this->check_grade($pct);
            $studentmarks_total[$student->student_name][$student->subject_name] = $maxM;
        }

        $consolidated_reports = collect();
        if ($report_type === 'Consolidated Subject Wise' || $report_type === 'consolidated_subject_wise') {
            $consolidated_reports = app(\App\Http\Controllers\Academic\ConsolidatedMarksheetController::class)->buildReports($request);
        }

        return view('backend.AcademicsModules.showmarks', compact('report_type','term_name','exam_title','class_name','section_name','class_teacher','studentmarks_grade','student_grade','studentmarks_total_sum_max','subject','classlist','examslist','examClassesMap','sectionsByClass','filteredClasslist','studentmarks','sections','consolidated_reports'));
    }

    public function check_grade($number){
        return $this->gradeFromMaster((float) $number, 100);
    }

    private function isStaffMarksUser(): bool
    {
        return Auth::guard('staff')->check() && !Auth::guard('web')->check();
    }

    private function marksRoutePrefix(): string
    {
        return $this->isStaffMarksUser() ? 'staff/' : '';
    }

    private function isStaffExamLocked($examId): bool
    {
        if (!$this->isStaffMarksUser() || empty($examId)) {
            return false;
        }

        if (!Schema::connection('dynamic')->hasTable('academic_exam') || !Schema::connection('dynamic')->hasColumn('academic_exam', 'is_locked')) {
            return false;
        }

        return DB::connection('dynamic')->table('academic_exam')
            ->where('id', $examId)
            ->where('is_locked', 1)
            ->exists();
    }

    private function lockedExamMessage(): string
    {
        return 'This exam is locked. Please contact admin to unlock it before editing or deleting marks.';
    }

    private function isMarksEntryLocked($entry): bool
    {
        return (bool) ($entry->is_locked ?? false);
    }

    private function lockedMarksEntryMessage(): string
    {
        return 'This marks entry is locked. Please contact admin to unlock it before editing or deleting marks.';
    }

    private function staffEmployeeId(): ?int
    {
        if (!$this->isStaffMarksUser()) {
            return null;
        }

        return (int) Auth::guard('staff')->user()->employee_id;
    }

    private function accessibleTeacherSubjects()
    {
        $query = TeacherSubject::where('is_delete', 0);

        if ($this->isStaffMarksUser()) {
            $query->where('teacher_id', $this->staffEmployeeId());
        }

        return $query;
    }

    private function accessibleMarksQuery()
    {
        $query = Marks::where('is_delete', 0);

        if ($this->isStaffMarksUser()) {
            $query->where('teacher_id', $this->staffEmployeeId());
        }

        return $query;
    }

    private function sameMarksEntryQuery($teacherId, $classId, $sectionName, $examId, $subjectId)
    {
        return $this->accessibleMarksQuery()
            ->where('teacher_id', $teacherId)
            ->where('class_id', $classId)
            ->where('section_name', $sectionName)
            ->where('exam_id', $examId)
            ->where('subject_id', $subjectId);
    }

    private function resolveTeacherId(Request $request): ?int
    {
        return $this->isStaffMarksUser()
            ? $this->staffEmployeeId()
            : (int) $request->teacher_name;
    }

    private function canAccessAssignment(?int $teacherId, $classId, $sectionName, $subjectId): bool
    {
        if (!$this->isStaffMarksUser()) {
            return true;
        }

        if (!$teacherId || !$classId || !$sectionName || !$subjectId) {
            return false;
        }

        return TeacherSubject::where('is_delete', 0)
            ->where('teacher_id', $teacherId)
            ->where('class_id', $classId)
            ->where(function ($query) use ($sectionName) {
                $query->where('section_name', $sectionName)
                    ->orWhere('section_name', 'All');
            })
            ->where('subject_id', $subjectId)
            ->exists();
    }

    private function validateMarksRequest(Request $request, bool $isUpdate = false)
    {
        if (is_string($request->students)) {
            $decoded = json_decode($request->students, true);
            if (is_array($decoded)) {
                $request->merge(['students' => $decoded]);
            }
        }

        $rules = [
            'teacher_name' => $this->isStaffMarksUser() ? 'nullable' : 'required|integer',
            'class_name' => 'required|integer',
            'section_name' => 'required|string',
            'exam_name' => 'required|integer',
            'subject_name' => 'required|integer',
            'max_marks_theory' => 'nullable|numeric|min:0',
            'max_marks_practical' => 'nullable|numeric|min:0',
            'max_marks' => 'nullable|numeric|min:0',
            'students' => 'required|array',
            'students.*.student_id' => 'required|integer',
            'students.*.roll_no' => 'nullable|string|max:50',
            'students.*.scholar_no' => 'nullable|string|max:50',
            'students.*.marks' => 'nullable|numeric|min:0',
            'students.*.mark_theory' => 'nullable|numeric|min:0',
            'students.*.mark_practical' => 'nullable|numeric|min:0',
            'students.*.total_marks' => 'nullable|numeric|min:0',
            'students.*.grade' => 'nullable|string|max:20',
            'students.*.result' => 'nullable|string|in:D,S',
            'students.*.internal_assessments' => 'nullable|array',
            'students.*.internal_assessments.*' => 'nullable|numeric|min:0|max:5',
            'students.*.internal_assessment_marks' => 'nullable|string',
            'students.*.is_absent' => 'nullable',
            'students.*.is_absent_pr' => 'nullable',
        ];

        if ($isUpdate) {
            $rules['marks_id'] = 'required|integer';
        }

        return Validator::make($request->all(), $rules);
    }

    private function validateStudentMarksAgainstExamConfig(Request $request): ?string
    {
        foreach ($request->students ?? [] as $student) {
            if (!empty($student['internal_assessments']) && is_array($student['internal_assessments'])) {
                foreach ($student['internal_assessments'] as $iaVal) {
                    if ($iaVal !== null && $iaVal !== '' && (float) $iaVal > 5) {
                        return 'Internal Assessment (IA) marks cannot be greater than 5.';
                    }
                }
            }
        }

        $maxTheory = $request->filled('max_marks_theory') ? (float) $request->max_marks_theory : null;
        $maxPractical = $request->filled('max_marks_practical') ? (float) $request->max_marks_practical : null;

        if ($maxTheory !== null || $maxPractical !== null) {
            foreach ($request->students as $student) {
                $theoryMarks = (float) ($student['mark_theory'] ?? 0);
                $practicalMarks = (float) ($student['mark_practical'] ?? 0);

                if ($maxTheory !== null && $maxTheory > 0 && $theoryMarks > $maxTheory) {
                    return 'Entered marks should not be greater than maximum marks.';
                }

                if ($maxPractical !== null && $maxPractical > 0 && $practicalMarks > $maxPractical) {
                    return 'Entered marks should not be greater than maximum marks.';
                }

                $configuredTotal = (float) ($maxTheory ?? 0) + (float) ($maxPractical ?? 0);
                if ($configuredTotal > 0 && ($theoryMarks + $practicalMarks) > $configuredTotal) {
                    return 'Entered marks should not be greater than maximum marks.';
                }
            }

            return null;
        }

        if ($request->filled('max_marks')) {
            $maxMarks = (float) $request->max_marks;
        } else {
            $maxMarks = null;
        }

        if ($maxMarks !== null && $maxMarks <= 0) {
            return null;
        }

        $resolvedSubject = SubjectMaxMarksResolver::resolve(
            (int) $request->exam_name,
            $request->filled('class_name') ? (int) $request->class_name : null,
            (int) $request->subject_name
        );

        if ($maxMarks === null) {
            $maxMarks = (float) ($resolvedSubject['max_marks'] ?? 0);
            if ($maxMarks <= 0) {
                return null;
            }
        }

        foreach ($request->students as $student) {
            $marks = (float) ($student['mark_theory'] ?? 0) + (float) ($student['mark_practical'] ?? 0);
            if ($marks <= 0) {
                $marks = $student['marks'] ?? 0;
            }
            if ($marks > $maxMarks) {
                return 'Entered marks should not be greater than maximum marks.';
            }
        }

        return null;
    }

    private function applyPtMarksConversionToRequest(Request $request): void
    {
        $exam = DB::connection('dynamic')->table('academic_exam')->where('id', $request->exam_name)->first();
        if (!$exam || !$this->isPtExamName($exam->exam_name ?? '')) {
            return;
        }

        $maxMarks = $request->filled('max_marks')
            ? (float) $request->max_marks
            : (float) (($exam->max_marks_theory ?? 0) + ($exam->max_marks_practical ?? 0));

        if ($maxMarks <= 0) {
            return;
        }

        $students = collect($request->students ?? [])->map(function ($student) use ($maxMarks) {
            $obtainedMarks = (float) ($student['mark_theory'] ?? 0) + (float) ($student['mark_practical'] ?? 0);
            $student['total_marks'] = $this->roundMark(($obtainedMarks / $maxMarks) * 5);
            return $student;
        })->all();

        $request->merge(['students' => $students]);
    }

    private function isPtExamName(?string $examName): bool
    {
        return (bool) preg_match('/\bPT\s*[-]?\s*[12]\b/i', (string) $examName);
    }

    private function roundHalfUp(float $value): float
    {
        $absVal = abs($value);
        $decimal = $absVal - floor($absVal);
        $roundedDecimal = round($decimal, 4);
        $result = ($roundedDecimal < 0.5) ? floor($absVal) : ceil($absVal);
        return ($value < 0) ? -$result : $result;
    }

    private function roundMark(float $value): float
    {
        return $this->roundHalfUp($value);
    }

    private function applyTotalMarksRoundingToRequest(Request $request): void
    {
        $students = collect($request->students ?? [])->map(function ($student) {
            if (is_numeric($student['total_marks'] ?? null)) {
                $student['total_marks'] = $this->roundHalfUp((float) $student['total_marks']);
            }

            return $student;
        })->all();

        $request->merge(['students' => $students]);
    }

    private function extractSubmittedMaxMarks(Request $request, bool $isNonAcademic): array
    {
        if ($isNonAcademic) {
            return ['has_values' => false, 'theory' => null, 'practical' => null, 'max_marks' => null];
        }

        $hasTheory = $request->has('max_marks_theory') && $request->max_marks_theory !== '' && $request->max_marks_theory !== null;
        $hasPractical = $request->has('max_marks_practical') && $request->max_marks_practical !== '' && $request->max_marks_practical !== null;
        $hasTotal = $request->has('max_marks') && $request->max_marks !== '' && $request->max_marks !== null && (float) $request->max_marks > 0;

        if (!$hasTheory && !$hasPractical && !$hasTotal) {
            return ['has_values' => false, 'theory' => null, 'practical' => null, 'max_marks' => null];
        }

        $theory = $hasTheory ? max(0.0, (float) $request->max_marks_theory) : 0.0;
        $practical = $hasPractical ? max(0.0, (float) $request->max_marks_practical) : 0.0;
        $maxMarks = $hasTotal ? max(0.0, (float) $request->max_marks) : ($theory + $practical);

        return [
            'has_values' => true,
            'theory' => $theory,
            'practical' => $practical,
            'max_marks' => $maxMarks,
        ];
    }

    private function applyGradesToRequest(Request $request): void
    {
        $exam = null;
        if ($request->filled('exam_name')) {
            $exam = DB::connection('dynamic')->table('academic_exam')->where('id', $request->exam_name)->first();
        }

        $hasIa = collect($request->students ?? [])->contains(function ($s) {
            $ia = $s['internal_assessments'] ?? null;
            if (empty($ia) && !empty($s['internal_assessment_marks'])) {
                $ia = is_string($s['internal_assessment_marks']) ? json_decode($s['internal_assessment_marks'], true) : $s['internal_assessment_marks'];
            }
            if (!is_array($ia) || empty($ia)) {
                return false;
            }
            foreach ($ia as $val) {
                if ($val !== null && $val !== '') {
                    return true;
                }
            }
            return false;
        });

        $resolvedSubject = SubjectMaxMarksResolver::resolve(
            (int) ($request->exam_name ?? 0),
            $request->filled('class_name') ? (int) $request->class_name : null,
            (int) ($request->subject_name ?? 0),
            null,
            $exam
        );

        $examTheory = $request->filled('max_marks_theory')
            ? (float) $request->max_marks_theory
            : (float) ($resolvedSubject['theory'] ?? 0);
        $examPractical = $request->filled('max_marks_practical')
            ? (float) $request->max_marks_practical
            : (float) ($resolvedSubject['practical'] ?? 0);

        $requestedTotal = ($request->filled('max_marks') && (float) $request->max_marks > 0)
            ? (float) $request->max_marks
            : 0.0;

        if ($hasIa || $request->boolean('internal_assessment_toggle') || $request->filled('internal_assessment_toggle')) {
            $maxMarks = 100.0;
        } elseif ($requestedTotal > 0) {
            $maxMarks = $requestedTotal;
        } else {
            $resolvedTotal = (float) ($resolvedSubject['max_marks'] ?? 0);
            if ($resolvedTotal > 0) {
                $maxMarks = $resolvedTotal;
            } else {
                $maxMarks = $examTheory + $examPractical;
            }
        }
        if ($maxMarks <= 0) {
            $maxMarks = 100.0;
        }

        $students = collect($request->students ?? [])->map(function ($student) use ($maxMarks) {
            $marks = is_numeric($student['total_marks'] ?? null)
                ? (float) $student['total_marks']
                : (float) (($student['mark_theory'] ?? 0) + ($student['mark_practical'] ?? 0));

            $student['grade'] = $this->gradeFromMaster($marks, $maxMarks);
            return $student;
        })->all();

        $request->merge(['students' => $students]);
    }

    private function gradeFromMaster(float $marks, float $maxMarks = 0): string
    {
        $percentage = ($maxMarks > 0) ? ($marks / $maxMarks) * 100 : $marks;
        $percentage = $this->roundHalfUp($percentage);
        $ranges = $this->activeGradeRanges();

        if ($ranges->isEmpty()) {
            return '';
        }

        foreach ($ranges as $range) {
            $min = (float) ($range->min_per ?? 0);
            $max = (float) ($range->max_per ?? 100);
            if ($percentage >= $min && $percentage <= $max) {
                return (string) $range->grade;
            }
        }

        foreach ($ranges as $range) {
            $min = (float) ($range->min_per ?? 0);
            if ($percentage >= $min) {
                return (string) $range->grade;
            }
        }

        $lowest = $ranges->last();
        if ($lowest && (float) ($lowest->min_per ?? 0) <= 0) {
            return (string) $lowest->grade;
        }

        return 'E';
    }

    private function accessibleAcademicExams()
    {
        if (!Schema::connection('dynamic')->hasTable('academic_exam')) {
            return collect();
        }

        $query = DB::connection('dynamic')->table('academic_exam as ae')
            ->leftJoin('classes as c', 'c.id', '=', 'ae.class_id')
            ->leftJoin('class_name as cn', 'cn.class_name', '=', 'c.class_name')
            ->select(
                'ae.*',
                'c.class_name as class_name_text',
                'cn.id as marks_class_id'
            );

        if (Schema::connection('dynamic')->hasColumn('academic_exam', 'deleted_at')) {
            $query->whereNull('ae.deleted_at');
        }

        if ($this->isStaffMarksUser()) {
            $query->whereIn('cn.id', $this->accessibleClassIds());
        }

        return $query
            ->orderBy('ae.id', 'desc')
            ->get();
    }

    private function examClassesMap()
    {
        $allAccessibleExams = $this->accessibleAcademicExams();
        $examClassesMap = [];
        foreach ($allAccessibleExams as $exam) {
            $examName = trim((string) ($exam->exam_name ?? ''));
            $className = trim((string) ($exam->class_name_text ?? ''));
            if ($examName !== '' && $className !== '') {
                $examClassesMap[$examName][] = $className;
            }
        }
        foreach ($examClassesMap as $k => $arr) {
            $examClassesMap[$k] = array_values(array_unique($arr));
            natcasesort($examClassesMap[$k]);
            $examClassesMap[$k] = array_values($examClassesMap[$k]);
        }
        return $examClassesMap;
    }

    private function sectionsByClassMap()
    {
        $base = DB::connection('dynamic')->table('classes')
            ->whereNotNull('section_name')
            ->where('section_name', '!=', '')
            ->get()
            ->groupBy('class_name')
            ->map(function ($items) {
                return $items->pluck('section_name')->unique()->values();
            })
            ->map(function ($sections, $className) {
                $allowedSections = app(\App\Services\StaffReportAccessService::class)->allowedSections($className);
                if ($this->isStaffMarksUser() && is_array($allowedSections)) {
                    return $sections->filter(fn ($section) => in_array($section, $allowedSections, true))->values()->all();
                }

                return $sections->all();
            })
            ->toArray();

        $augmented = [];
        foreach ($base as $cName => $secs) {
            $augmented[$cName] = $secs;
            $stripped = ltrim((string) $cName, '0');
            $augmented[$stripped] = $secs;
            $roman = \App\Academic\AcademicHelper::toRoman((string) $cName);
            if ($roman !== '') {
                $augmented[$roman] = $secs;
            }
        }

        return $augmented;
    }


    private function accessibleClassIds()
    {
        return $this->accessibleTeacherSubjects()
            ->select('class_id')
            ->distinct()
            ->pluck('class_id')
            ->filter()
            ->values();
    }

    private function canAccessClassSectionByName(?string $className, ?string $sectionName): bool
    {
        return app(\App\Services\StaffReportAccessService::class)
            ->canAccess($className, $sectionName);
    }

    private function classLevel(?string $className): int
    {
        $normalized = strtolower(trim((string) $className));

        if (preg_match('/\d+/', $normalized, $matches)) {
            return (int) $matches[0];
        }

        return match ($normalized) {
            'nursery', 'pre nursery', 'pre-nursery', 'kg1', 'kg 1', 'lkg' => -2,
            'kg2', 'kg 2', 'ukg' => -1,
            default => 0,
        };
    }

    private function isNurseryToClassTen(?string $className): bool
    {
        $normalized = strtolower(trim((string) $className));
        if ($normalized === '') {
            return false;
        }

        if (preg_match('/\b(nursery|pre[\s-]*nursery|lkg|ukg|kg[\s-]*1|kg[\s-]*2|kg)\b/i', $normalized)) {
            return true;
        }

        $level = $this->classLevel($className);
        if ($level >= 1 && $level <= 10) {
            return true;
        }

        return in_array($normalized, ['i', 'ii', 'iii', 'iv', 'v', 'vi', 'vii', 'viii', 'ix', 'x'], true);
    }

    private function classNameCandidates(string $className): array
    {
        $trimmed = strtolower(trim($className));
        if ($trimmed === '') {
            return [];
        }

        $candidates = [$trimmed];
        if (preg_match('/^0*(\d+)$/', $trimmed, $matches)) {
            $num = (int) $matches[1];
            $unpadded = (string) $num;
            $padded = str_pad($unpadded, 2, '0', STR_PAD_LEFT);
            $candidates[] = $unpadded;
            $candidates[] = $padded;
            $candidates[] = 'class ' . $unpadded;
            $candidates[] = 'class ' . $padded;
        }

        return array_values(array_unique($candidates));
    }

    private function studentIdsForCombinationSubject(string $className, string $sectionName, $subjectId)
    {
        if (empty($subjectId)) {
            return collect();
        }

        $classCandidates = $this->classNameCandidates($className);
        if (empty($classCandidates)) {
            return collect();
        }

        $normalizedSection = strtolower(trim($sectionName));

        return DB::connection('dynamic')->table('subject_assign_student as sas')
            ->join('subject_combinations as sc', 'sc.id', '=', 'sas.assign_this_combtoall')
            ->join('combination_subject as cs', 'cs.subject_combination_id', '=', 'sc.id')
            ->where('sas.is_delete', 0)
            ->where('sc.is_delete', 0)
            ->where('cs.subject_id', (int) $subjectId)
            ->whereIn(DB::connection('dynamic')->raw('LOWER(TRIM(sas.class_name))'), $classCandidates)
            ->where(function ($query) use ($normalizedSection) {
                $query->whereNull('sas.section_name')
                    ->orWhereRaw("TRIM(sas.section_name) = ''")
                    ->orWhereRaw("LOWER(TRIM(sas.section_name)) = 'all'");
                if ($normalizedSection !== '') {
                    $query->orWhereRaw('LOWER(TRIM(sas.section_name)) = ?', [$normalizedSection]);
                }
            })
            ->whereNotNull('sas.students_details')
            ->pluck('sas.students_details')
            ->map(fn ($id) => (int) trim((string) $id))
            ->filter()
            ->unique()
            ->values();
    }

    private function studentIdsForSubjectCombination(string $className, string $sectionName, $subjectId)
    {
        return DB::connection('dynamic')->table('subject_assign_student as sas')
            ->join('combination_subject as cs', 'cs.subject_combination_id', '=', 'sas.assign_this_combtoall')
            ->where('sas.is_delete', 0)
            ->where('cs.subject_id', $subjectId)
            ->where('sas.class_name', $className)
            ->where(function ($query) use ($sectionName) {
                $query->where('sas.section_name', $sectionName)
                    ->orWhereNull('sas.section_name')
                    ->orWhere('sas.section_name', '');
            })
            ->whereNotNull('sas.students_details')
            ->pluck('sas.students_details')
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();
    }

    private function studentRollMap(string $className, string $sectionName, $examId)
    {
        if (!Schema::connection('dynamic')->hasTable('academic_student_roll_no')) {
            return collect();
        }

        $hasExamColumn = Schema::connection('dynamic')->hasColumn('academic_student_roll_no', 'exam_id');

        return DB::connection('dynamic')->table('academic_student_roll_no')
            ->where('class_id', $className)
            ->where('section_id', $sectionName)
            ->where('session_id', $this->activeSessionName())
            ->when($examId && $hasExamColumn, fn ($query) => $query->where('exam_id', $examId))
            ->pluck('roll_no', 'student_id');
    }

    private function activeSessionName(): string
    {
        $session = request()->hasSession() ? request()->session()->get('selectedYear') : null;
        return $session
            ?? request()->cookie('selectedYear')
            ?? config('database.connections.dynamic.database');
    }

    private function filterMarksColumns(array $payload): array
    {
        if ($this->marksColumns === null) {
            $this->marksColumns = Schema::connection('dynamic')->getColumnListing($this->studentMarksTable());
        }

        $filtered = [];
        foreach ($payload as $column => $value) {
            if (in_array($column, $this->marksColumns, true)) {
                $filtered[$column] = $value;
            }
        }

        return $filtered;
    }

    private function saveStudentMarks(int $marksId, ?array $marksdata): void
    {
        if (empty($marksdata)) {
            return;
        }

        $studentMarksTable = $this->studentMarksTable();
        $existingRows = DB::connection('dynamic')->table($studentMarksTable)
            ->where('marks_id', $marksId)
            ->whereIn('student_id', collect($marksdata)->pluck('student_id')->filter()->values())
            ->pluck('id', 'student_id');

        $insertRows = [];
        DB::connection('dynamic')->transaction(function () use ($marksId, $marksdata, $existingRows, $studentMarksTable, &$insertRows) {
            foreach ($marksdata as $mdata) {
                $internalAssessmentMarks = $this->normalizeInternalAssessmentMarks($mdata);
                $studentMark = $this->filterMarksColumns([
                    "marks_id" => $marksId,
                    "student_id" => $mdata['student_id'],
                    "roll_no" => $mdata['roll_no'] ?? null,
                    "scholar_no" => $mdata['scholar_no'] ?? null,
                    "is_absent" => $mdata['is_absent'] ?? 0,
                    "is_absent_pr" => $mdata['is_absent_pr'] ?? 0,
                    "subject_marks" => $mdata['total_marks'] ?? $mdata['marks'] ?? 0,
                    "mark_theory" => $mdata['mark_theory'] ?? 0,
                    "mark_practical" => $mdata['mark_practical'] ?? 0,
                    "total_marks" => $mdata['total_marks'] ?? 0,
                    "grade" => $mdata['grade'] ?? null,
                    "result" => $mdata['result'] ?? null,
                    "overall_grade" => $mdata['grade'] ?? null,
                    "internal_assessment_marks" => $internalAssessmentMarks,
                ]);

                $existingId = $existingRows->get($mdata['student_id']);
                if ($existingId) {
                    DB::connection('dynamic')->table($studentMarksTable)->where('id', $existingId)->update($studentMark);
                } else {
                    $insertRows[] = $studentMark;
                }
            }

            if (!empty($insertRows)) {
                DB::connection('dynamic')->table($studentMarksTable)->insert($insertRows);
            }

            // Remove any orphan student marks for this marks_id that do not belong to the submitted students
            $submittedStudentIds = collect($marksdata)->pluck('student_id')->filter()->values()->all();
            if (!empty($submittedStudentIds)) {
                DB::connection('dynamic')->table($studentMarksTable)
                    ->where('marks_id', $marksId)
                    ->whereNotIn('student_id', $submittedStudentIds)
                    ->delete();
            }
        });
    }

    private function normalizeInternalAssessmentMarks(array $mdata): ?string
    {
        $marks = $mdata['internal_assessments'] ?? null;

        if (empty($marks) && !empty($mdata['internal_assessment_marks'])) {
            $decoded = json_decode($mdata['internal_assessment_marks'], true);
            $marks = is_array($decoded) ? $decoded : null;
        }

        if (empty($marks) || !is_array($marks)) {
            return null;
        }

        $normalized = [];
        foreach ($marks as $code => $value) {
            $normalized[$code] = $value === '' ? null : $value;
        }

        return json_encode($normalized);
    }

    private function studentMarksTable(): string
    {
        return Schema::connection('dynamic')->hasTable('academic_students_marks')
            ? 'academic_students_marks'
            : 'marks';
    }

    private function activeInternalAssessments()
    {
        if (!Schema::connection('dynamic')->hasTable('academic_internal_assessment_master')) {
            return collect();
        }

        return InternalAssessmentMaster::where('is_delete', 0)
            ->where('is_active', 1)
            ->orderBy('display_order')
            ->orderBy('assessment_name')
            ->get();
    }

    private function activeGradeRanges()
    {
        if (Schema::connection('dynamic')->hasTable('grades')) {
            $grades = DB::connection('dynamic')->table('grades')
                ->where('is_delete', 0)
                ->orderByRaw('CAST(termigradecoscholasticareas AS DECIMAL(10,2)) DESC')
                ->get()
                ->map(function ($row) {
                    return (object) [
                        'min_per' => (float) $row->termigradecoscholasticareas,
                        'max_per' => (float) $row->termiigradecoscholasticareas,
                        'grade' => (string) $row->termigradedicipline,
                    ];
                });

            if ($grades->isNotEmpty()) {
                return $grades;
            }
        }

        if (Schema::connection('dynamic')->hasTable('grademaster')) {
            return DB::connection('dynamic')->table('grademaster')
                ->where('is_delete', 0)
                ->orderByRaw('CAST(min_per AS DECIMAL(10,2)) DESC')
                ->get()
                ->map(function ($row) {
                    return (object) [
                        'min_per' => (float) $row->min_per,
                        'max_per' => (float) $row->max_per,
                        'grade' => (string) $row->grade,
                    ];
                });
        }

        return collect();
    }

    private function isNonAcademicSubject($subjectId): bool
    {
        if (empty($subjectId)) {
            return false;
        }

        $subjectType = DB::connection('dynamic')->table('subjectmaster')
            ->where('id', $subjectId)
            ->value('subject_type');

        if (!$subjectType) {
            return false;
        }

        return (bool) preg_match('/non[\s-]*academic/i', (string) $subjectType);
    }

    /**
     * Resolve official student registration / admission date.
     * Checks registration_date column first, then json_str fallbacks.
     */
    private function resolveStudentRegistrationDate($student): ?string
    {
        $rawDate = $student->registration_date ?? null;
        if (empty($rawDate) || $rawDate === '0000-00-00') {
            $json = is_array($student->json_str ?? null)
                ? $student->json_str
                : json_decode($student->json_str ?? '', true);
            $rawDate = $json['admission_date'] ?? $json['registration_date'] ?? $json['date_of_admission'] ?? null;
        }

        if (empty($rawDate) || $rawDate === '0000-00-00') {
            return null;
        }

        try {
            return Carbon::parse($rawDate)->format('Y-m-d');
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Filter students so only students admitted on or before the selected date/end-date are visible.
     * Rule: Selected Date >= Student Registration Date.
     */
    private function filterStudentsByRegistrationDate($students, ?string $asOfDate)
    {
        if (empty($asOfDate) || $students->isEmpty()) {
            return $students;
        }

        try {
            $asOfDateStr = Carbon::parse($asOfDate)->format('Y-m-d');
        } catch (\Throwable $e) {
            return $students;
        }

        return $students->filter(function ($student) use ($asOfDateStr) {
            $regDate = $this->resolveStudentRegistrationDate($student);
            if (!empty($regDate)) {
                return $asOfDateStr >= $regDate;
            }
            return true;
        })->values();
    }
}
