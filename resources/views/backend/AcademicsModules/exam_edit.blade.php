@extends('layouts.app')

@section('content')
<div class="container">
    <h2>Edit Exam</h2>
    @if(session('success'))
        <div class="alert alert-success mt-2">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger mt-2">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger mt-2">
            <ul class="mb-0">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif
    <form method="POST" action="{{ route('academic.exams.update', $exam->id) }}">
        @csrf
        @method('PUT')
        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label for="exam_name">Exam Name <span class="text-danger">*</span></label>
                    <input
                        type="text"
                        class="form-control"
                        id="exam_name"
                        name="exam_name"
                        value="{{ old('exam_name', $exam->exam_name) }}"
                        required
                    >
                </div>
                <div class="form-group mt-2">
                    <label for="exam_title">Exam Title</label>
                    <input
                        type="text"
                        class="form-control"
                        id="exam_title"
                        name="exam_title"
                        value="{{ old('exam_title', $exam->exam_title) }}"
                        maxlength="150"
                    >
                </div>
                @if(!empty($currentSessionYear))
                    <p class="text-muted small mb-2">Session year: <strong>{{ $currentSessionYear }}</strong></p>
                @endif
                <div class="form-group mt-2">
                    <label>Exam Type <span class="text-danger">*</span></label><br>
                    @forelse($examTypes as $type)
                        <label class="me-3">
                            <input
                                type="radio"
                                name="exam_type"
                                value="{{ $type }}"
                                {{ old('exam_type', $exam->exam_type) === $type ? 'checked' : '' }}
                                required
                            >
                            {{ $type }}
                        </label>
                    @empty
                        <div class="alert alert-warning mb-0">
                            No exam types found. Please create one from Exam Type first.
                        </div>
                    @endforelse
                </div>
                <div class="form-group mt-2">
                    <label>Max Marks (Theory)</label>
                    <input type="number" class="form-control" name="max_marks_theory" value="{{ old('max_marks_theory', $exam->max_marks_theory) }}">
                </div>
                <div class="form-group mt-2">
                    <label>Max Marks (Practical)</label>
                    <input type="number" class="form-control" name="max_marks_practical" value="{{ old('max_marks_practical', $exam->max_marks_practical) }}">
                </div>
                <div class="form-group mt-2">
                    <label>Fail %</label>
                    <input type="number" class="form-control" name="fail_percent" step="0.01" value="{{ old('fail_percent', $exam->fail_percent) }}">
                </div>
                <div class="mt-3">
                    <button type="submit" class="btn btn-primary">Update</button>
                    <a href="{{ route('academic.exams.create') }}" class="btn btn-secondary">Back</a>
                </div>
            </div>
            <div class="col-md-6">
                <label>Applicable to these Classes:</label>
                @php
                    $oldClassIds = old('class_ids', $selectedClassIds ?? []);
                    $lockedClassIds = $markedClassIds ?? [];
                @endphp
                @if(!empty($lockedClassIds))
                    <p class="text-muted small mb-1">Classes marked <strong>Marks entered</strong> cannot be removed because student marks exist for them.</p>
                @endif
                <div class="border p-2" style="max-height: 350px; overflow-y: auto;">
                    @foreach($classes as $class)
                        @php
                            $hasMarksForClass = in_array((int) $class->id, $lockedClassIds, true);
                            $isChecked = $hasMarksForClass || in_array($class->id, $oldClassIds);
                        @endphp
                        <div class="form-check d-flex align-items-center justify-content-between">
                            <div>
                                @if($hasMarksForClass)
                                    <input type="hidden" name="class_ids[]" value="{{ $class->id }}">
                                @endif
                                <input
                                    type="checkbox"
                                    class="form-check-input"
                                    @unless($hasMarksForClass) name="class_ids[]" @endunless
                                    value="{{ $class->id }}"
                                    id="class_{{ $class->id }}"
                                    {{ $isChecked ? 'checked' : '' }}
                                    {{ $hasMarksForClass ? 'disabled' : '' }}
                                    @if($hasMarksForClass) title="Student marks entered for this class; cannot be removed" @endif
                                >
                                <label class="form-check-label" for="class_{{ $class->id }}">
                                    {{ $class->class_name }}
                                    @if($hasMarksForClass)
                                        <span class="badge bg-warning text-dark ms-1">Marks entered</span>
                                    @endif
                                </label>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </form>
</div>
@endsection
