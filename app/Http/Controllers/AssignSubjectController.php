<?php

namespace App\Http\Controllers;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\CommanModel;
use App\Models\SubjectAssignStudent;
use App\Models\SubjectCombination;
use App\Models\Student_registration;
use App\Models\Subject;
use App\Models\Classes;
use Illuminate\Support\Facades\Config;
use Illuminate\Validation\Rule;
use DB;
class AssignSubjectController extends Controller
{
    public function index() {
        $stream = SubjectAssignStudent::where('is_delete', 0)->get();
        $subjectsassign = SubjectAssignStudent::with(['Student', 'combination.subjects' => function ($q) {
            $q->orderBy('combination_subject.subject_order');
        }])->where('is_delete', 0)->get();
        $classlist = DB::connection('dynamic')->table('class_name')->select('class_name')->get();
        $datas = DB::connection('dynamic')->table('classes')->select('class_name')->distinct()->get();
        $comlist = SubjectCombination::with(['subjects' => function ($q) {
            $q->orderBy('combination_subject.subject_order');
        }])->select('id', 'combination_name', 'streams')->where('is_delete', 0)->orderBy('combination_name')->get();
        $subjects = Subject::where('is_delete', 0)->orderBy('subject_name')->get(['id', 'subject_name', 'subject_type']);
        $classes = Classes::where('is_delete', 0)->get();
        $classNames = $classes->where('is_delete', 0)->unique('class_name')->values();
        // Initialize $c_stream with a default value, or fetch it from your data
        $c_stream = ''; // You can set it to the default value or fetch it from your data
        //dd($subjectsassign);

        return view('backend.AcademicsModules.assignsubject', compact('classes', 'classNames','classlist', 'stream', 'datas', 'subjectsassign', 'comlist', 'subjects', 'c_stream'));
    }

    public function combinationWiseStudents()
    {
        $assignments = SubjectAssignStudent::with('Student', 'combination')
            ->where('is_delete', 0)
            ->orderBy('assign_this_combtoall')
            ->orderBy('class_name')
            ->orderBy('section_name')
            ->get();
        $classlist = DB::table('class_name')->select('class_name')->distinct()->get();
        $classes = Classes::where('is_delete', 0)->get();
        $comlist = SubjectCombination::select('id', 'combination_name')->where('is_delete', 0)->distinct()->get();

        return view('backend.AcademicsModules.assignsubject_combination_students', compact('assignments', 'classlist', 'classes', 'comlist'));
    }

    public function create(Request $request){

        dd($request);
        // $students_details = $request->input('students_details');
        $students_details = "";

        if($request->section_name == "All"){

            $data = $request->all();
            $sections = ['A', 'B'];
            foreach($sections as $section){
                 $data = $section;
                //  TeacherSubject::create($data);

                //   print_r($data);
                //  echo 'shivani';

            }

        }else{

            $newSubjectAssignStudent = new SubjectAssignStudent([
                'class_name' => $request->input('class_name'),
                'section_name' => $request->input('section_name'),
                'assign_this_combtoall' => $request->input('combination_name_dropdown'),
                // 'students_details' => $students_details
            ]);

            $newSubjectAssignStudent->save();

            // SubjectAssignStudent::create($request->post());
        }
        // SubjectCombination::create($request->post());
        $comlist = SubjectCombination::select('combination_name')->distinct()->get();
        return redirect()->route('AssignSubject')->with('success','  AssignSubject has been created successfully.');
    }


    public function view($id){
        $stream_master = SubjectAssignStudent::with('Student','combination')->whereId($id)->first();
        $stream = SubjectAssignStudent::orderBy('id','desc')->paginate(5);
        $datas = DB::connection('dynamic')->table('classes')->select('class_name')->distinct()->get();
        $classlist = DB::connection('dynamic')->table('class_name')->select('class_name')->distinct()->get();
        $subjectsassign = SubjectAssignStudent::with(['Student', 'combination.subjects' => function ($q) {
            $q->orderBy('combination_subject.subject_order');
        }])->where('is_delete', 0)->get();
        $comlist = SubjectCombination::with(['subjects' => function ($q) {
            $q->orderBy('combination_subject.subject_order');
        }])->select('id', 'combination_name', 'streams')->where('is_delete', 0)->orderBy('combination_name')->get();
        $subjects = Subject::where('is_delete', 0)->orderBy('subject_name')->get(['id', 'subject_name', 'subject_type']);
        $classes = Classes::where('is_delete', 0)->get();
        return view('backend.AcademicsModules.assignsubject', compact('classes','stream_master','stream','classlist','subjectsassign', 'comlist', 'subjects'));

        // return view('backend.AcademicsModules.teachersubject',compact('classlist','sessions','teachersession', 'studentsession', 'pre_studentsessions'));

    }

    public function student_combination_data(Request $request){
        $class_name = $request->class_name;
        $section_name = $request->section_name;
        //$classes = Classes::where('class_name',$request->class_name)->first();
        // $data = DB::table('student_registration')->select('id', 'class_name', 'student_name')->where(['class_name','=',$class_name], ['section_name','=',$section_name])->distinct()->get();
        //$data = DB::table('student_registration')->where('class_name','=',$class_name)  ->get();
        if (empty($class_name)) {
            return response()->json([]);
        }

        $assignedStudentIds = [];
        if($class_name && $section_name){
            $assignedStudentIds = SubjectAssignStudent::where('class_name',  $request->class_name)->where('section_name',  $request->section_name)->where('is_delete', 0)->pluck('students_details')->toArray();
        }else{
            $assignedStudentIds = SubjectAssignStudent::where('class_name',  $request->class_name)->where('is_delete', 0)->pluck('students_details')->toArray();
        }

        $assignedStudentIds = collect($assignedStudentIds)
            ->flatMap(function ($studentId) {
                $decoded = is_string($studentId) ? json_decode($studentId, true) : null;

                return is_array($decoded) ? $decoded : [$studentId];
            })
            ->filter(fn ($studentId) => $studentId !== null && $studentId !== '')
            ->map(fn ($studentId) => (int) $studentId)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $students = Student_registration::where('class_name', $class_name)
            ->when($section_name, function ($query) use ($section_name) {
                $query->where(function ($sectionQuery) use ($section_name) {
                    $sectionQuery->where('section_name', $section_name)
                        ->orWhereJsonContains('json_str->section_name', $section_name);
                });
            })
            ->when(!empty($assignedStudentIds), fn ($query) => $query->whereNotIn('id', $assignedStudentIds))
            ->orderBy('student_name')
            ->get(['id', 'class_name', 'section_name', 'student_name']);


        return response()->json($students);

    }


    public function store(Request $request){
        //dd($request);
        if ($request->has('bulk_assign')) {
            foreach ($request->assignments as $assign) {
                // Example: insert or update logic
                SubjectAssignStudent::updateOrCreate(
                    ['students_details' => $assign['student_id']],
                    [
                        'class_name' => $assign['class_name'],
                        'section_name' => $assign['section_name'] ?? null,
                        'assign_this_combtoall' => $assign['combination_name'],
                        'is_delete' => 0,
                    ]
                );

                $student = DB::connection('dynamic')->table('student_registration')->where('id', $assign['student_id'])->first();
                if ($student && !empty($student->json_str)) {
                    $comb = DB::connection('dynamic')->table('subject_combinations')->where('id', $assign['combination_name'])->first();
                    $json = json_decode($student->json_str, true);
                    if (is_array($json)) {
                        $json['combination_id'] = $assign['combination_name'];
                        if ($comb && !empty($comb->streams)) {
                            $json['stream_id'] = $comb->streams;
                        }
                        DB::connection('dynamic')->table('student_registration')->where('id', $student->id)->update([
                            'json_str' => json_encode($json),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }

            return response()->json(['status' => 'success']);
        }else{
            $dbName = session('db_names') ?? request()->cookie('db_names') ?? request()->input('db_names');
            if (!empty($dbName)) {
                \Illuminate\Support\Facades\Config::set('database.connections.dynamic.database', $dbName);
                DB::purge('dynamic');
            }
            $connPrefix = \Illuminate\Support\Facades\Config::get('database.connections.dynamic.database') ? 'dynamic.' : '';

            $validated = $request->validate([
                'studentclass' => 'required',
                'student_id' => 'required|exists:' . $connPrefix . 'student_registration,id',
                'combination_name' => 'required|exists:' . $connPrefix . 'subject_combinations,id',
            ]);
            DB::connection('dynamic')->table('subject_assign_student')->updateOrInsert(
                [
                    'students_details' => $validated['student_id'],
                ],
                [
                    'class_name' => $validated['studentclass'],
                    'section_name' => $request->section_name,
                    'assign_this_combtoall' => $validated['combination_name'],
                    'is_delete' => 0,
                    'updated_at' => now()
                ]
            );

            $student = DB::connection('dynamic')->table('student_registration')->where('id', $validated['student_id'])->first();
            if ($student && !empty($student->json_str)) {
                $comb = DB::connection('dynamic')->table('subject_combinations')->where('id', $validated['combination_name'])->first();
                $json = json_decode($student->json_str, true);
                if (is_array($json)) {
                    $json['combination_id'] = $validated['combination_name'];
                    if ($comb && !empty($comb->streams)) {
                        $json['stream_id'] = $comb->streams;
                    }
                    DB::connection('dynamic')->table('student_registration')->where('id', $student->id)->update([
                        'json_str' => json_encode($json),
                        'updated_at' => now(),
                    ]);
                }
            }

            return redirect()->route('AssignSubject')->with('success','AssignSubject has been Updated successfully.');
        }

    }




    public function fetchStudentData(Request $request)
    {
        // Fetch student data based on the selected class and section
        $selectedClass = $request->input('class_name');
        $selectedSection = $request->input('section_name');

        // You should implement the logic to fetch student data based on class and section here
        $studentData = response[i].studentData; // Replace with your logic to get student data

        return response()->json($studentData);
    }

    public function AssignSubject_delete($id)
    {
        // echo $id;
        // exit;
        $a = explode('-',$id);
        $b = $a[1];
        $c = $a[0];
        $delete_resp = CommanModel::soft_delete($c,['id'=>$b]);
        if($delete_resp=='TRUE'){
            return redirect()->back()->with('success', 'Record successfully removed');
        }elseif($delete_resp=='FALSE'){
            return redirect()->back()->with('error', 'Record not removed');
        }
    }

    public function bulkDelete(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'integer',
        ]);

        $deletedCount = SubjectAssignStudent::whereIn('id', $validated['ids'])
            ->where('is_delete', 0)
            ->update([
                'is_delete' => 1,
                'updated_at' => now(),
            ]);

        return response()->json([
            'status' => 'success',
            'deleted_count' => $deletedCount,
            'message' => $deletedCount . ' assignment(s) deleted successfully.',
        ]);
    }

    public function bulkEditPreview(Request $request)
    {
        $validated = $this->validateBulkEditRequest($request);
        $plan = $this->buildBulkEditPlan($validated);

        return response()->json([
            'status' => $plan['has_errors'] ? 'error' : 'success',
            'has_errors' => $plan['has_errors'],
            'updatable_count' => $plan['updatable_count'],
            'unchanged_count' => $plan['unchanged_count'],
            'new_combinations_count' => count($plan['new_combinations']),
            'rows' => $plan['rows'],
            'message' => $plan['has_errors']
                ? 'One or more selected students would have an invalid subject combination. Please review the preview.'
                : 'Preview ready.',
        ], $plan['has_errors'] ? 422 : 200);
    }

    public function bulkEdit(Request $request)
    {
        $validated = $this->validateBulkEditRequest($request);

        $result = DB::connection('dynamic')->transaction(function () use ($validated) {
            $plan = $this->buildBulkEditPlan($validated);

            if ($plan['has_errors']) {
                return [
                    'error' => 'One or more selected students would end up with an empty subject combination.',
                    'status' => 422,
                    'plan' => $plan,
                ];
            }

            if ($plan['updatable_count'] === 0) {
                return [
                    'error' => 'No changes detected for the selected students.',
                    'status' => 422,
                    'plan' => $plan,
                ];
            }

            $createdCombinationIdsBySignature = [];
            foreach ($plan['new_combinations'] as $signature => $combSpec) {
                $newComb = SubjectCombination::create([
                    'combination_name' => $combSpec['name'],
                    'class_id' => $combSpec['class_id'],
                    'streams' => $combSpec['streams'],
                    'is_delete' => 0,
                ]);
                // Ensure is_delete is 0 if column is not in $fillable
                DB::connection('dynamic')->table('subject_combinations')
                    ->where('id', $newComb->id)
                    ->update(['is_delete' => 0]);

                $attachData = [];
                foreach (array_values($combSpec['ordered_subject_ids']) as $idx => $subjectId) {
                    $attachData[$subjectId] = ['subject_order' => $idx + 1];
                }
                if (!empty($attachData)) {
                    $newComb->subjects()->attach($attachData);
                }

                $createdCombinationIdsBySignature[$signature] = (int) $newComb->id;
            }

            $updatedCount = 0;
            foreach ($plan['rows'] as $row) {
                if (empty($row['will_update'])) {
                    continue;
                }

                $targetCombinationId = $row['target_combination_id']
                    ?: ($createdCombinationIdsBySignature[$row['target_signature']] ?? null);

                if (!$targetCombinationId) {
                    continue;
                }

                $updated = DB::connection('dynamic')->table('subject_assign_student')
                    ->where('id', $row['assignment_id'])
                    ->where('is_delete', 0)
                    ->update([
                        'assign_this_combtoall' => (string) $targetCombinationId,
                        'updated_at' => now(),
                    ]);

                if ($updated) {
                    $this->syncStudentRegistrationCombination(
                        (int) $row['student_id'],
                        (int) $targetCombinationId
                    );
                    $updatedCount++;
                }
            }

            return [
                'error' => null,
                'status' => 200,
                'updated_count' => $updatedCount,
                'unchanged_count' => $plan['unchanged_count'],
                'created_combinations_count' => count($createdCombinationIdsBySignature),
            ];
        });

        if (!empty($result['error'])) {
            return response()->json([
                'status' => 'error',
                'message' => $result['error'],
                'rows' => $result['plan']['rows'] ?? [],
            ], $result['status']);
        }

        $msg = $result['updated_count'] . ' student assignment(s) updated successfully.';
        if (($result['created_combinations_count'] ?? 0) > 0) {
            $msg .= ' Created ' . $result['created_combinations_count'] . ' new combination(s).';
        }
        if (($result['unchanged_count'] ?? 0) > 0) {
            $msg .= ' ' . $result['unchanged_count'] . ' already matched and remained unchanged.';
        }

        return response()->json([
            'status' => 'success',
            'updated_count' => $result['updated_count'],
            'unchanged_count' => $result['unchanged_count'],
            'created_combinations_count' => $result['created_combinations_count'],
            'message' => $msg,
        ]);
    }

    private function validateBulkEditRequest(Request $request): array
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => [
                'required',
                'integer',
                Rule::exists('dynamic.subject_assign_student', 'id')->where(fn ($q) => $q->where('is_delete', 0)),
            ],
            'mode' => 'required|in:switch_combination,modify_subjects',
            'combination_id' => [
                'required_if:mode,switch_combination',
                'nullable',
                'integer',
                Rule::exists('dynamic.subject_combinations', 'id')->where(fn ($q) => $q->where('is_delete', 0)),
            ],
            'add_subject_ids' => 'nullable|array',
            'add_subject_ids.*' => [
                'required',
                'integer',
                Rule::exists('dynamic.subjectmaster', 'id')->where(fn ($q) => $q->where('is_delete', 0)),
            ],
            'remove_subject_ids' => 'nullable|array',
            'remove_subject_ids.*' => [
                'required',
                'integer',
                Rule::exists('dynamic.subjectmaster', 'id')->where(fn ($q) => $q->where('is_delete', 0)),
            ],
            'replace_from_subject_id' => [
                'nullable',
                'integer',
                Rule::exists('dynamic.subjectmaster', 'id')->where(fn ($q) => $q->where('is_delete', 0)),
            ],
            'replace_to_subject_id' => [
                'nullable',
                'integer',
                'required_with:replace_from_subject_id',
                Rule::exists('dynamic.subjectmaster', 'id')->where(fn ($q) => $q->where('is_delete', 0)),
            ],
            'custom_combination_name' => 'nullable|string|max:150',
        ], [
            'ids.required' => 'Please select at least one student assignment.',
            'combination_id.required_if' => 'Please select a target subject combination.',
            'replace_to_subject_id.required_with' => 'Please choose the replacement subject.',
        ]);

        if ($validated['mode'] === 'modify_subjects') {
            $addIds = array_values(array_unique(array_map('intval', $validated['add_subject_ids'] ?? [])));
            $removeIds = array_values(array_unique(array_map('intval', $validated['remove_subject_ids'] ?? [])));
            $replaceFrom = isset($validated['replace_from_subject_id']) ? (int) $validated['replace_from_subject_id'] : null;
            $replaceTo = isset($validated['replace_to_subject_id']) ? (int) $validated['replace_to_subject_id'] : null;

            if (empty($addIds) && empty($removeIds) && !$replaceFrom) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'mode' => ['Choose at least one subject action (Add, Remove, or Replace).'],
                ]);
            }

            if ($replaceFrom && $replaceTo && $replaceFrom === $replaceTo) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'replace_to_subject_id' => ['Replacement subject must be different from the original subject.'],
                ]);
            }
        }

        return $validated;
    }

    private function buildBulkEditPlan(array $validated): array
    {
        $ids = array_values(array_unique(array_map('intval', $validated['ids'])));
        $assignments = SubjectAssignStudent::with([
            'Student',
            'combination.subjects' => fn ($q) => $q->orderBy('combination_subject.subject_order'),
        ])
            ->whereIn('id', $ids)
            ->where('is_delete', 0)
            ->get()
            ->sortBy(fn ($item) => array_search((int) $item->id, $ids, true))
            ->values();

        if ($assignments->isEmpty()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'ids' => ['No active student assignments were found for the selection.'],
            ]);
        }

        $allCombinations = SubjectCombination::with([
            'subjects' => fn ($q) => $q->orderBy('combination_subject.subject_order'),
        ])
            ->where('is_delete', 0)
            ->orderBy('id')
            ->get();

        $allSubjects = Subject::where('is_delete', 0)->get()->keyBy('id');
        $existingBySignature = [];
        $usedCombinationNames = [];

        foreach ($allCombinations as $comb) {
            $usedCombinationNames[strtoupper(trim((string) $comb->combination_name))] = true;
            $sig = $this->canonicalSubjectSignature($comb->subjects->pluck('id')->all());
            if ($sig !== '' && !isset($existingBySignature[$sig])) {
                $existingBySignature[$sig] = $comb;
            }
        }

        $mode = $validated['mode'];
        $targetSwitchComb = $mode === 'switch_combination'
            ? $allCombinations->firstWhere('id', (int) $validated['combination_id'])
            : null;

        if ($mode === 'switch_combination' && !$targetSwitchComb) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'combination_id' => ['Selected subject combination was not found.'],
            ]);
        }

        $addIds = array_values(array_unique(array_map('intval', $validated['add_subject_ids'] ?? [])));
        $removeIds = array_values(array_unique(array_map('intval', $validated['remove_subject_ids'] ?? [])));
        $replaceFrom = isset($validated['replace_from_subject_id']) ? (int) $validated['replace_from_subject_id'] : null;
        $replaceTo = isset($validated['replace_to_subject_id']) ? (int) $validated['replace_to_subject_id'] : null;
        $customName = trim((string) ($validated['custom_combination_name'] ?? ''));

        $rows = [];
        $newCombinations = [];
        $hasErrors = false;
        $updatableCount = 0;
        $unchangedCount = 0;

        foreach ($assignments as $assignment) {
            $currentComb = $assignment->combination;
            $currentSubjectIds = $currentComb
                ? $currentComb->subjects->pluck('id')->map(fn ($id) => (int) $id)->values()->all()
                : [];
            $currentSubjectNames = array_values(array_filter(array_map(
                fn ($sid) => optional($allSubjects->get($sid))->subject_name,
                $currentSubjectIds
            )));

            if ($mode === 'switch_combination') {
                $targetSubjectIds = $targetSwitchComb->subjects->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
                $targetSignature = $this->canonicalSubjectSignature($targetSubjectIds);
                $targetCombId = (int) $targetSwitchComb->id;
                $targetCombName = $targetSwitchComb->combination_name;
                $targetAction = ((int) $assignment->assign_this_combtoall === $targetCombId)
                    ? 'no_change'
                    : 'switch_existing';
            } else {
                $workingIds = [];
                foreach ($currentSubjectIds as $sid) {
                    $mappedId = ($replaceFrom && $replaceTo && $sid === $replaceFrom) ? $replaceTo : $sid;
                    if (!in_array($mappedId, $removeIds, true) && !in_array($mappedId, $workingIds, true)) {
                        $workingIds[] = $mappedId;
                    }
                }
                foreach ($addIds as $addId) {
                    if (!in_array($addId, $removeIds, true) && !in_array($addId, $workingIds, true)) {
                        $workingIds[] = $addId;
                    }
                }

                $targetSubjectIds = $workingIds;
                $targetSignature = $this->canonicalSubjectSignature($targetSubjectIds);
                $currentSignature = $this->canonicalSubjectSignature($currentSubjectIds);

                if (empty($targetSubjectIds)) {
                    $hasErrors = true;
                    $rows[] = [
                        'assignment_id' => (int) $assignment->id,
                        'student_id' => (int) $assignment->students_details,
                        'student_name' => $assignment->Student->student_name ?? 'N/A',
                        'scholar_no' => $assignment->Student->scholar_no ?? 'N/A',
                        'class_name' => $assignment->class_name ?? 'N/A',
                        'section_name' => $assignment->section_name ?? 'N/A',
                        'current_combination_id' => (int) $assignment->assign_this_combtoall,
                        'current_combination_name' => $currentComb->combination_name ?? 'N/A',
                        'current_subjects' => $currentSubjectNames,
                        'target_combination_id' => null,
                        'target_combination_name' => '-',
                        'target_subjects' => [],
                        'target_signature' => '',
                        'action' => 'error',
                        'error' => 'At least one subject must remain in the combination.',
                        'will_update' => false,
                    ];
                    continue;
                }

                if ($targetSignature === $currentSignature && $currentComb) {
                    $targetCombId = (int) $currentComb->id;
                    $targetCombName = $currentComb->combination_name;
                    $targetAction = 'no_change';
                } elseif (isset($existingBySignature[$targetSignature])) {
                    $matched = $existingBySignature[$targetSignature];
                    $targetCombId = (int) $matched->id;
                    $targetCombName = $matched->combination_name;
                    $targetAction = ((int) $assignment->assign_this_combtoall === $targetCombId)
                        ? 'no_change'
                        : 'reuse_existing';
                } else {
                    if (!isset($newCombinations[$targetSignature])) {
                        $proposedName = $this->generateUniqueCombinationName(
                            $customName,
                            $currentComb ? $currentComb->combination_name : null,
                            $assignment->class_name,
                            $targetSubjectIds,
                            $allSubjects,
                            $usedCombinationNames
                        );
                        $newCombinations[$targetSignature] = [
                            'name' => $proposedName,
                            'class_id' => $currentComb->class_id ?? null,
                            'streams' => $currentComb->streams ?? null,
                            'ordered_subject_ids' => $targetSubjectIds,
                        ];
                    }
                    $targetCombId = null;
                    $targetCombName = $newCombinations[$targetSignature]['name'];
                    $targetAction = 'create_new';
                }
            }

            $willUpdate = $targetAction !== 'no_change';
            if ($willUpdate) {
                $updatableCount++;
            } else {
                $unchangedCount++;
            }

            $targetSubjectNames = array_values(array_filter(array_map(
                fn ($sid) => optional($allSubjects->get($sid))->subject_name,
                $targetSubjectIds
            )));

            $rows[] = [
                'assignment_id' => (int) $assignment->id,
                'student_id' => (int) $assignment->students_details,
                'student_name' => $assignment->Student->student_name ?? 'N/A',
                'scholar_no' => $assignment->Student->scholar_no ?? 'N/A',
                'class_name' => $assignment->class_name ?? 'N/A',
                'section_name' => $assignment->section_name ?? 'N/A',
                'current_combination_id' => (int) $assignment->assign_this_combtoall,
                'current_combination_name' => $currentComb->combination_name ?? 'N/A',
                'current_subjects' => $currentSubjectNames,
                'target_combination_id' => $targetCombId,
                'target_combination_name' => $targetCombName,
                'target_subjects' => $targetSubjectNames,
                'target_signature' => $targetSignature,
                'action' => $targetAction,
                'error' => null,
                'will_update' => $willUpdate,
            ];
        }

        return [
            'has_errors' => $hasErrors,
            'updatable_count' => $updatableCount,
            'unchanged_count' => $unchangedCount,
            'new_combinations' => $newCombinations,
            'rows' => $rows,
        ];
    }

    private function canonicalSubjectSignature(array $subjectIds): string
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $subjectIds))));
        sort($ids);
        return implode(',', $ids);
    }

    private function generateUniqueCombinationName(
        string $customName,
        ?string $baseName,
        ?string $className,
        array $subjectIds,
        $subjectsMap,
        array &$usedNames
    ): string {
        if ($customName !== '') {
            $candidateBase = strtoupper($customName);
        } elseif (!empty($baseName)) {
            $candidateBase = strtoupper(trim($baseName)) . ' (UPDATED)';
        } else {
            $names = array_values(array_filter(array_map(
                fn ($sid) => strtoupper(trim((string) optional($subjectsMap->get($sid))->subject_name)),
                array_slice($subjectIds, 0, 4)
            )));
            $prefix = $className ? strtoupper(trim($className)) . ' - ' : '';
            $candidateBase = $prefix . implode(' + ', $names);
        }

        $candidateBase = substr($candidateBase, 0, 130);
        $candidate = $candidateBase;
        $suffix = 2;
        while (isset($usedNames[$candidate])) {
            $candidate = substr($candidateBase, 0, 120) . ' #' . $suffix;
            $suffix++;
        }
        $usedNames[$candidate] = true;
        return $candidate;
    }

    private function syncStudentRegistrationCombination(int $studentId, int $combinationId): void
    {
        $student = DB::connection('dynamic')->table('student_registration')->where('id', $studentId)->first();
        if (!$student || empty($student->json_str)) {
            return;
        }

        $comb = DB::connection('dynamic')->table('subject_combinations')->where('id', $combinationId)->first();
        $json = json_decode($student->json_str, true);
        if (!is_array($json)) {
            return;
        }

        $json['combination_id'] = (string) $combinationId;
        if ($comb && !empty($comb->streams)) {
            $json['stream_id'] = $comb->streams;
        }

        DB::connection('dynamic')->table('student_registration')
            ->where('id', $student->id)
            ->update([
                'json_str' => json_encode($json),
                'updated_at' => now(),
            ]);
    }

    public function delete($id){
        $stream = SubjectAssignStudent::findOrFail($id);
        $stream->delete();
        return redirect()->route('AssignSubject')->with('success','Deleted successfully.');
    }












}
