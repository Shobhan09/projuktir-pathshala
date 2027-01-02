{{-- First in the course form: app/Site/AddCourseFields.php --}}
<div class="builder-card mb-4" id="course-type">
    <style>
        .course-types { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; }
        @media (max-width: 420px) { .course-types { grid-template-columns: 1fr; } }
        .course-types label { display: block; margin: 0; cursor: pointer; }
        .course-types input { position: absolute; opacity: 0; }
        .course-types span { display: block; height: 100%; padding: 14px 16px; border: 2px solid #dfe3ea; border-radius: 14px; background: #fff; }
        .course-types b { display: block; color: #1e293b; font-size: 15px; }
        .course-types small { color: #64748b; }
        .course-types input:checked + span { border-color: var(--eduex-primary, #635bff); background: rgba(99, 91, 255, .07); }
        .course-types input:focus-visible + span { outline: 3px solid rgba(99, 91, 255, .4); outline-offset: 2px; }
    </style>
    <div class="builder-card-header">
        <div class="d-flex align-items-center gap-2">
            <div class="card-icon-pill bg-primary-soft text-primary"><i class="hgi-stroke hgi-presentation-online"></i></div>
            <div>
                <h3 class="builder-card-title mb-0" id="course-type-title">Course Type <span class="text-danger">*</span></h3>
                <p class="builder-card-desc mb-0">How do the students learn? Online and offline courses have batches, a recorded one can start at any time.</p>
            </div>
        </div>
    </div>
    <div class="builder-card-body">
        <div class="course-types" role="radiogroup" aria-labelledby="course-type-title">
            @foreach ([
                'live' => ['Online', 'Live classes on the internet'],
                'offline' => ['Offline', 'Classes at our campus'],
                'both' => ['Online & Offline', 'Separate batches for each'],
                'video' => ['Recorded', 'Videos, no batch and no dates'],
            ] as $type => [$name, $text])
                <label><input type="radio" name="course_type" value="{{ $type }}" @checked($type === $chosen)><span><b>{{ $name }}</b><small>{{ $text }}</small></span></label>
            @endforeach
        </div>
    </div>
</div>
