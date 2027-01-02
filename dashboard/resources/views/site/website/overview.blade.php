{{-- Every teacher with the admissions and classes: app/Site/TeacherOverview.php --}}
@use('App\Site\AdminLanguage')
@use('App\Site\Batch')
@use('App\Site\TeacherOverview')
@extends('site.website.layout', ['heading' => AdminLanguage::pick('ভর্তি ও ক্লাস', 'Admission & classes')])

@section('main-content')
    <p class="site-note mb-3">{{ AdminLanguage::pick(
        'কোন শিক্ষকের কোন কোর্সে ভর্তি চলছে, কোনটির ক্লাস চলছে, কতজন ভর্তি হয়েছে আর কয়টি আসন বাকি।',
        'Which course of which teacher has an open admission or running classes, how many students are in it and how many seats are left.',
    ) }}</p>
    <form method="GET" action="{{ route('admin.website.overview', $show) }}" class="site-overview-find" role="search">
        <input type="search" name="find" value="{{ $find }}" class="form-control" maxlength="100"
            placeholder="{{ AdminLanguage::pick('শিক্ষক, কোর্স বা ব্যাচ', 'Teacher, course or batch') }}" aria-label="{{ AdminLanguage::pick('শিক্ষক, কোর্স বা ব্যাচ', 'Teacher, course or batch') }}">
        <button class="site-button">{{ AdminLanguage::pick('খুঁজুন', 'Search') }}</button>
    </form>
    <nav class="site-tabs" aria-label="{{ AdminLanguage::pick('অবস্থা', 'State') }}">
        @foreach (TeacherOverview::SHOW as $id => $name)
            <a href="{{ route('admin.website.overview', array_filter(['show' => $id, 'find' => $find])) }}" @if ($id === $show) class="active" aria-current="page" @endif>{{ AdminLanguage::pick(...$name) }} <small>{{ $counts[$id] ?? 0 }}</small></a>
        @endforeach
    </nav>

    @forelse ($teachers as $id => $list)
        @php($teacher = $list->first()->course->instructor)
        <section class="site-overview" data-teacher="{{ $id }}">
            <h2>{{ $teacher?->name ?? AdminLanguage::pick('শিক্ষক নেই', 'No teacher') }}
                <small>{{ $list->count() }} {{ AdminLanguage::pick('টি কোর্স', Str::plural('course', $list->count())) }}
                @if ($closed->contains($id))
                    · <span class="site-order-status cancelled">{{ AdminLanguage::pick('আইডি বন্ধ', 'Id closed') }}</span>
                @elseif ($teacher)
                    · <a href="{{ route('admin.website.closings.create', ['teacher', $teacher->id]) }}">{{ AdminLanguage::pick('আইডি বন্ধ', 'Close id') }}</a>
                @endif</small></h2>
            @foreach ($list as $one)
                <article data-course="{{ $one->course->id }}">
                    <div>
                        <b>{{ $one->course->title }}</b>
                        <small>{{ AdminLanguage::pick(...$one->type) }} · {{ AdminLanguage::pick("মোট {$one->students} জন শিক্ষার্থী", $one->students.' '.Str::plural('student', $one->students).' in all') }} · <a href="{{ route('admin.website.closings.create', ['course', $one->course->id]) }}">{{ AdminLanguage::pick('কোর্স বাতিল', 'Cancel course') }}</a></small>
                    </div>
                    <div>
                        @foreach ($one->coming->concat($one->running) as $batch)
                            @php($left = $batch->seatsLeft())
                            @php($day = $batch->state() === 'running' ? $batch->ends_on : ($batch->admission_ends_on ?? $batch->starts_on?->copy()->subDay()))
                            <p>
                                <a href="{{ route('admin.website.batches.show', $batch) }}">{{ $batch->name }}</a>
                                @include('site.website.batch-state')
                                <span>{{ AdminLanguage::pick("{$batch->taken} জন ভর্তি", "$batch->taken enrolled") }}@if ($left !== null && $batch->state() !== 'running'), {{ AdminLanguage::pick("{$left}টি আসন বাকি", "$left seats left") }}@endif</span>
                                @if ($day)
                                    <small>{{ $batch->state() === 'running' ? AdminLanguage::pick('শেষ ক্লাস', 'Last class') : AdminLanguage::pick('ভর্তির শেষ দিন', 'Admission until') }}: {{ AdminLanguage::pick(...array_values(Batch::dateText($day))) }}</small>
                                @endif
                            </p>
                        @endforeach
                        @if (! $one->isBatch && $one->coming->isEmpty() && $one->running->isEmpty())
                            <small>{{ AdminLanguage::pick('ব্যাচ নেই, সব সময় ভর্তি হওয়া যায়', 'No batches, students can start at any time') }}</small>
                        @elseif (in_array('closed', $one->in, true))
                            <p><span class="site-order-status cancelled">{{ AdminLanguage::pick('এখন কেউ ভর্তি হতে পারে না', 'Nobody can enrol now') }}</span></p>
                        @endif
                    </div>
                    <div class="site-actions">
                        @if (in_array('closed', $one->in, true))
                            @php($last = $one->running->last() ?? $one->coming->last())
                            @php($soon = $one->coming->first(fn ($batch) => $batch->state() === 'upcoming'))
                            <a class="site-button small main" href="{{ $soon ? route('admin.website.batches.edit', $soon) : route('admin.website.batches.create', array_filter(['course' => $one->course->id, 'after' => $last?->id])) }}">{{ AdminLanguage::pick('ভর্তি খুলুন', 'Open admission') }}</a>
                        @endif
                    </div>
                </article>
            @endforeach
        </section>
    @empty
        <p class="site-nothing">{{ AdminLanguage::pick('এখানে কিছু নেই।', 'Nothing here.') }}</p>
    @endforelse
@endsection
