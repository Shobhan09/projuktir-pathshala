{{-- The batches of the own courses and their students: app/Site/BatchController.php. It looks like "Students" --}}
@extends('layouts.instructor')

@section('content')
<div class="eduex-assignments-container">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div>
            <h3 class="eduex-greeting-title mb-1" style="font-size: 22px;">Batches</h3>
            <p class="text-muted mb-0 small">The batches of your courses and their students.</p>
        </div>
        @if ($canAsk)
            <a href="{{ route('instructor.admissions.create') }}" class="eduex-filter-btn text-decoration-none" style="border-radius: 10px;">New batch</a>
        @endif
    </div>
    @foreach (['success', 'error'] as $kind)
        @if (session($kind))
            <div class="alert alert-{{ $kind === 'success' ? 'success' : 'danger' }} rounded-4" role="status">{{ session($kind) }}</div>
        @endif
    @endforeach

    @if ($admissions->where('status', '!=', 'approved')->isNotEmpty())
        <div class="card border-0 shadow-sm rounded-4 bg-white p-4 mb-4" data-admissions>
            <h4 class="mb-3" style="font-size: 17px;">Sent for approval</h4>
            @foreach ($admissions->where('status', '!=', 'approved') as $one)
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 {{ $loop->last ? '' : 'border-bottom pb-3 mb-3' }}">
                    <div>
                        <strong class="text-dark">New {{ strtolower(App\Site\Batch::MODES[$one->mode][1]) }} batch</strong>
                        <span class="badge rounded-pill {{ ['waiting' => 'bg-warning text-dark', 'rejected' => 'bg-danger'][$one->status] ?? 'bg-light text-secondary border' }}">{{ App\Site\Admission::STATES[$one->status][1] }}</span>
                        <div class="text-dark small">{{ $one->course->title }}</div>
                        <div class="text-muted small">{{ $one->admission_ends_on ? 'Admission until '.$one->admission_ends_on->format('j M Y') : '' }}{{ $one->starts_on ? ' · Classes start '.$one->starts_on->format('j M Y') : '' }}</div>
                        @if ($one->reason)
                            <div class="text-danger small">Please change: {{ $one->reason }}</div>
                        @endif
                    </div>
                    <div class="d-flex gap-2">
                        <a href="{{ route('instructor.admissions.edit', $one) }}" class="btn btn-light border btn-sm">Change</a>
                        <form method="POST" action="{{ route('instructor.admissions.destroy', $one) }}" onsubmit="return confirm('Remove this request?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-light border btn-sm text-danger">Remove</button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <details class="card border-0 shadow-sm rounded-4 bg-white p-4 mb-4" @if ($all === 0) open @endif>
        <summary class="fw-bold text-dark" style="cursor: pointer;">How batches work</summary>
        <ul class="text-muted small mb-0 mt-3">
            <li><strong>Start an admission:</strong> press "New batch", fill in the dates and send it. It opens when the admin approves it, and gets its number by itself.</li>
            <li><strong>The admission closes by itself</strong> after its last day, or when all seats are taken. "Close admission" closes it earlier.</li>
            <li><strong>Next batch while one is running:</strong> press "Next batch" on the one before. Days, times and seats are filled in, only the dates are new.</li>
            <li><strong>Finish a batch:</strong> it finishes by itself after its last class. "Finish batch" does it earlier. The students keep their course.</li>
            <li><strong>Updates here and by email:</strong> {{ implode(', ', array_reverse(App\Site\BatchUpdates::ADMISSION_DAYS)) }} days before the admission ends, when {{ App\Site\BatchUpdates::FEW_SEATS }} seats are left or all are taken, {{ implode(' and ', array_reverse(App\Site\BatchUpdates::START_DAYS)) }} days before the first class, and {{ App\Site\BatchUpdates::END_DAYS[0] }} days before the last one.</li>
        </ul>
    </details>

    @if ($all > 0)
        <form method="GET" action="{{ route('instructor.batches') }}" class="d-flex flex-wrap gap-2 mb-3">
            <input type="search" name="find" value="{{ $find }}" class="form-control eduex-form-input" style="max-width: 300px; border-radius: 10px;"
                placeholder="Batch or course" aria-label="Find a batch">
            <select name="state" class="form-control eduex-form-input form-select no-nice-select" style="max-width: 230px; height: auto; padding-top: 8px; padding-bottom: 8px; line-height: 1.5; border-radius: 10px;" aria-label="State" onchange="this.form.submit()">
                <option value="">All batches ({{ $all }})</option>
                @foreach ($counts as $name => $count)
                    <option value="{{ $name }}" @selected($state === $name)>{{ App\Site\Batch::STATES[$name][1] }} ({{ $count }})</option>
                @endforeach
            </select>
            <button type="submit" class="eduex-filter-btn" style="border-radius: 10px;">Find batch</button>
            @if ($find !== '' || $state)
                <a href="{{ route('instructor.batches') }}" class="btn btn-light border" style="border-radius: 10px;">Show all</a>
            @endif
        </form>
        <div class="row g-3 mb-4">
            @forelse ($batches as $one)
                @php($now = $one->isFull() && $one->state() === 'open' ? 'full' : $one->state())
                <div class="col-md-6 col-xl-4">
                    <div class="card border-0 shadow-sm rounded-4 bg-white p-3 h-100" data-batch="{{ $one->name }}"
                        @if ($batch?->id === $one->id) style="outline: 2px solid var(--eduex-primary, #635bff);" @endif>
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <strong class="text-dark">{{ $one->name }}</strong>
                            <span class="badge rounded-pill {{ ['open' => 'bg-success', 'running' => 'bg-primary'][$now] ?? 'bg-light text-secondary border' }}">{{ $now === 'full' ? 'All seats taken' : App\Site\Batch::STATES[$now][1] }}</span>
                        </div>
                        <span class="text-dark small">{{ $one->course->title }}</span>
                        <span class="text-muted small">{{ App\Site\Batch::MODES[$one->mode][1] }}{{ $one->starts_on ? ' · '.$one->starts_on->format('j M Y') : '' }}{{ $one->ends_on ? ' – '.$one->ends_on->format('j M Y') : '' }}</span>
                        @if ($one->admission_ends_on)
                            <span class="text-muted small">Admission until {{ $one->admission_ends_on->format('j M Y') }}{{ $one->daysLeft() !== null ? ' ('.($one->daysLeft() === 0 ? 'last day' : $one->daysLeft().' '.Str::plural('day', $one->daysLeft()).' left').')' : '' }}</span>
                        @endif
                        <span class="text-muted small">{{ $one->time()['en'] ?? '' }}</span>
                        @foreach (App\Site\Batch::supportTexts($one->support) as $text)
                            <span class="text-muted small">Support: {{ $text['en'] }}</span>
                        @endforeach
                        <span class="text-dark small fw-bold">{{ $one->taken }}{{ $one->seats ? ' of '.$one->seats : '' }} {{ Str::plural('student', $one->seats ?? $one->taken) }}{{ $one->seats && in_array($now, ['open', 'closed'], true) ? ' · '.$one->seatsLeft().' seats left' : '' }}</span>
                        <p class="small text-secondary bg-light rounded-3 px-2 py-1 mt-2 mb-3">{{ [
                            'open' => 'Students can enrol now. It closes by itself after the last day or when the seats are full.',
                            'full' => 'Nobody else can enrol. You can open the next batch now.',
                            'closed' => $one->paused_at ? 'You closed the admission. You can open it again until the first class.' : 'The last day is over. The classes start soon.',
                            'upcoming' => 'The website shows it, but nobody can enrol yet.',
                            'running' => 'The classes are running. You can already open the admission of the next batch.',
                            'finished' => 'This batch is over. The students keep their course.',
                            'cancelled' => 'The admin cancelled this batch. The reason is in your notifications.',
                        ][$now] }}</p>
                        <div class="d-flex flex-wrap gap-2 mt-auto">
                            <a href="{{ route('instructor.batches', ['batch' => $one->id]) }}#students" class="btn btn-light border btn-sm">Students</a>
                            @if ($now !== 'upcoming' && $canAsk)
                                <a href="{{ route('instructor.admissions.create', ['course' => $one->course_id, 'after' => $one->id]) }}" class="btn {{ $now === 'open' ? 'btn-light border' : 'btn-primary' }} btn-sm">Next batch</a>
                            @endif
                            @foreach ($one->actions() as $action => $text)
                                <form method="POST" action="{{ route('instructor.batches.act', [$one, $action]) }}"
                                    @if ($action === 'finish') onsubmit="return confirm('Finish {{ $one->name }} now?')" @elseif ($action === 'pause') onsubmit="return confirm('Close the admission of {{ $one->name }} now?')" @endif>
                                    @csrf
                                    @method('PUT')
                                    <button type="submit" class="btn btn-light border btn-sm {{ in_array($action, ['finish', 'pause'], true) ? 'text-danger' : '' }}">{{ $text }}</button>
                                </form>
                            @endforeach
                        </div>
                    </div>
                </div>
            @empty
                <p class="text-muted mb-0">No batch like this.</p>
            @endforelse
        </div>
    @endif

    <div class="card border-0 shadow-sm rounded-4 bg-white p-4" id="students">
        <h4 class="mb-3" style="font-size: 17px;">Students{{ $batch ? " of $batch->name" : '' }}
            @if ($batch)<a href="{{ route('instructor.batches') }}#students" class="btn btn-light border btn-sm ms-2">All students</a>@endif
        </h4>
        <form method="GET" action="{{ route('instructor.batches') }}" class="d-flex gap-2 mb-3">
            @if ($batch)
                <input type="hidden" name="batch" value="{{ $batch->id }}">
            @endif
            <input type="search" name="search" value="{{ $search }}" class="form-control eduex-form-input" style="max-width: 340px; border-radius: 10px;"
                placeholder="Roll, name, batch or course" aria-label="Search students">
            <button type="submit" class="eduex-filter-btn" style="border-radius: 10px;">Search</button>
        </form>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead style="background: #f8fafc;">
                    <tr>
                        @foreach (['Roll', 'Student', 'Course', 'Batch'] as $name)
                            <th class="py-3 px-3 text-secondary small fw-bold">{{ $name }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($students as $student)
                        <tr>
                            <td class="py-3 px-3 fw-bold text-dark text-nowrap">{{ $student->roll ?? '–' }}</td>
                            <td class="py-3 px-3"><a href="{{ route('instructor.students.show', $student->user_id) }}">{{ $student->name }}</a></td>
                            <td class="py-3 px-3">{{ $student->course }}</td>
                            <td class="py-3 px-3 text-nowrap">{{ $student->batch ?? '–' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-5">No students here.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($students->hasPages())
            <nav class="d-flex justify-content-between mt-3" aria-label="Pages">
                <a href="{{ $students->previousPageUrl() }}" @class(['btn btn-light border', 'invisible' => $students->onFirstPage()])>Previous</a>
                <span class="text-muted small align-self-center">{{ $students->currentPage() }} / {{ $students->lastPage() }}</span>
                <a href="{{ $students->nextPageUrl() }}" @class(['btn btn-light border', 'invisible' => ! $students->hasMorePages()])>Next</a>
            </nav>
        @endif
    </div>
</div>
@endsection
