{{-- A teacher asks for a batch: app/Site/AdmissionController.php --}}
@extends('layouts.instructor')

@section('content')
<div class="eduex-assignments-container">
    <div class="mb-4">
        <h3 class="eduex-greeting-title mb-1" style="font-size: 22px;">{{ $admission->exists ? 'Change the batch' : 'New batch' }}</h3>
        <p class="text-muted mb-0 small">The admin checks it. After the approval the admission is open, until its last day or until all seats are taken. A batch of the same course can be running at the same time.</p>
        <p class="mb-0 mt-2 small">Batch number: <strong>{{ App\Site\Batch::nextName($admission->course_id) }}</strong> <span class="text-muted">It comes by itself with the approval. All courses of a category count together, so another batch can be faster.</span></p>
    </div>
    @if ($admission->status === 'rejected')
        <div class="alert alert-warning rounded-4"><strong>Please change:</strong> {{ $admission->reason }}</div>
    @endif
    <form method="POST" action="{{ $admission->exists ? route('instructor.admissions.update', $admission) : route('instructor.admissions.store') }}" class="card border-0 shadow-sm rounded-4 bg-white p-4">
        @csrf
        @if ($admission->exists)
            @method('PUT')
        @endif
        <div class="mb-3">
            <label class="form-label fw-bold small" for="course_id">Course</label>
            <select id="course_id" name="course_id" class="form-control eduex-form-input form-select no-nice-select" @disabled($admission->exists)
                @unless ($admission->exists) onchange="location.search = '?course=' + this.value" @endunless>
                @foreach ($courses as $id => $title)
                    <option value="{{ $id }}" @selected($id === (int) old('course_id', $admission->course_id))>{{ $title }}</option>
                @endforeach
            </select>
            @error('course_id')<small class="text-danger">{{ $message }}</small>@enderror
        </div>
        @include('site.admission-fields', ['group' => null])
        <div class="d-flex flex-wrap gap-2 mt-4">
            <button type="submit" class="eduex-filter-btn" style="border-radius: 10px;">Send to the admin</button>
            <a href="{{ route('instructor.batches') }}" class="btn btn-light border" style="border-radius: 10px;">Back</a>
        </div>
    </form>
</div>
@endsection
