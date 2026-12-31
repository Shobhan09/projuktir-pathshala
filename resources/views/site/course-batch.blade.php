{{-- "Batch & Admission" in the course form of the teachers: app/Site/AddAdmission.php --}}
@php($isLive = $course?->status === 'published')
<div class="builder-card mt-4" id="course-batch">
    <div class="builder-card-header">
        <div class="d-flex align-items-center justify-content-between gap-3">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon-pill bg-primary-soft text-primary"><i class="hgi-stroke hgi-calendar-03"></i></div>
                <div>
                    <h3 class="builder-card-title mb-0">Batch & Admission</h3>
                    <p class="builder-card-desc mb-0">For classes on fixed days. The admission opens after the approval of the admin.</p>
                </div>
            </div>
            @unless ($isLive)
                <div class="form-check form-switch custom-switch-styled m-0" data-batch-switch>
                    <input class="form-check-input" type="checkbox" role="switch" id="batch-send" aria-label="This course has a batch"
                        @checked(! $course || $admission->exists)>
                </div>
            @endunless
        </div>
    </div>
    <div class="builder-card-body">
        @foreach ($batches as $batch)
            <p class="mb-2 small"><strong>{{ $batch->name }}</strong> <span class="badge rounded-pill bg-light text-secondary border">{{ App\Site\Batch::STATES[$batch->state()][1] }}</span></p>
        @endforeach
        @if ($isLive)
            <p class="mb-3">This course is on the website. Add the next batch on its own page: then the course stays there while the admin checks the batch.</p>
            <a href="{{ route('instructor.admissions.create', ['course' => $course->id]) }}" class="btn btn-primary btn-sm" style="border-radius: 10px;">New batch</a>
        @else
            @if ($admission->status === 'rejected')
                <div class="alert alert-warning rounded-4"><strong>Please change:</strong> {{ $admission->reason }}</div>
            @endif
            <p class="mb-0 text-muted" data-batch-free>A free course has no batches. Choose "Paid Course" to add one.</p>
            <p class="mb-0 text-muted" data-batch-off>Without a batch the course is sold as recorded classes, at any time.</p>
            <div data-batch-fields>@include('site.admission-fields', ['group' => 'batch'])</div>
        @endif
    </div>
</div>
