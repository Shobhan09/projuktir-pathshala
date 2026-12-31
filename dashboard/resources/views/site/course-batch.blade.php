{{-- "Batch & Admission" in the course form of the teachers: app/Site/AddAdmission.php --}}
@php($isLive = $course?->status === 'published')
<div class="builder-card mt-4" id="course-batch">
    <div class="builder-card-header">
        <div class="d-flex align-items-center justify-content-between gap-3">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon-pill bg-primary-soft text-primary"><i class="hgi-stroke hgi-calendar-03"></i></div>
                <div>
                    <h3 class="builder-card-title mb-0">Batch & Admission</h3>
                    <p class="builder-card-desc mb-0">Online, offline or both, each with its own dates. The admission opens after the approval of the admin.</p>
                </div>
            </div>
        </div>
    </div>
    <div class="builder-card-body">
        @foreach ($batches as $batch)
            <p class="mb-2 small"><strong>{{ $batch->name }}</strong> {{ App\Site\Batch::MODES[$batch->mode][1] }} <span class="badge rounded-pill bg-light text-secondary border">{{ App\Site\Batch::STATES[$batch->state()][1] }}</span></p>
        @endforeach
        @if ($isLive)
            <p class="mb-3">This course is on the website. Add the next batch on its own page: then the course stays there while the admin checks the batch.</p>
            <a href="{{ route('instructor.admissions.create', ['course' => $course->id]) }}" class="btn btn-primary btn-sm" style="border-radius: 10px;">New batch</a>
        @else
            <p class="mb-0 text-muted" data-batch-free>A free course has no batches. Choose "Paid Course" to add one.</p>
            <p class="mb-0 text-muted" data-batch-off>Without a batch the course is sold as recorded classes, at any time.</p>
            @foreach ($admissions as $mode => $admission)
                @php($title = App\Site\Batch::MODES[$mode][1])
                <section class="border rounded-4 p-3 mt-3" data-batch="{{ $mode }}">
                    <div class="d-flex align-items-center justify-content-between gap-3">
                        <label class="fw-bold mb-0" for="batch-{{ $mode }}-send">{{ $title }} batch</label>
                        <div class="form-check form-switch custom-switch-styled m-0">
                            <input class="form-check-input" type="checkbox" role="switch" id="batch-{{ $mode }}-send" @checked(! $course || $admission->exists)>
                        </div>
                    </div>
                    <div class="mt-3" data-batch-fields>
                        @if ($admission->status === 'rejected')
                            <div class="alert alert-warning rounded-4"><strong>Please change:</strong> {{ $admission->reason }}</div>
                        @endif
                        @include('site.admission-fields', ['group' => "batch[$mode]"])
                    </div>
                </section>
            @endforeach
        @endif
    </div>
</div>
