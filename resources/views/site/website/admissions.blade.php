{{-- What the teachers ask for: app/Site/AdmissionController.php --}}
@use('App\Site\Admission')
@use('App\Site\AdminLanguage')
@use('App\Site\Batch')
@extends('site.website.layout', ['heading' => AdminLanguage::pick('ভর্তি অনুমোদন', 'Admission')])

@section('main-content')
    <p class="site-note mb-3">{{ AdminLanguage::pick(
        'শিক্ষকরা যে ব্যাচ জমা দেন, সব এখানে আসে। অনুমোদন করলেই ভর্তি শুরু হয়। শেষ দিন পার হলে বা আসন শেষ হলে নিজে নিজেই বন্ধ হয়।',
        'The batches the teachers send come here. With your approval the admission is open. It closes by itself after its last day, or when all seats are taken.',
    ) }}</p>
    <nav class="site-tabs" aria-label="{{ AdminLanguage::pick('অবস্থা', 'State') }}">
        @foreach (array_diff_key(Admission::STATES, ['draft' => 0]) as $id => $name)
            <a href="{{ route('admin.website.admissions', $id) }}" @if ($id === $state) class="active" aria-current="page" @endif>{{ AdminLanguage::pick(...$name) }} <small>{{ $counts[$id] ?? 0 }}</small></a>
        @endforeach
    </nav>
    @error('reason')
        <p class="site-batch-note wrong" role="alert">{{ $message }}</p>
    @enderror

    @forelse ($admissions as $admission)
        @php($batch = $admission->batch)
        <article class="site-order site-batch" data-admission="{{ $admission->id }}">
            <div>
                <span class="site-batch-name">{{ $batch?->name ?? AdminLanguage::pick('ব্যাচ', 'Batch').' '.$admission->number }}</span>
                @if ($batch)
                    @include('site.website.batch-state')
                @endif
                <b>{{ $admission->course->title }}</b>
                <small>{{ $admission->course->instructor->name }} · {{ $admission->updated_at->timezone(config('website.timezone'))->format('j M Y, g:i A') }}</small>
                @if ($admission->course->status !== 'published')
                    <small><span class="site-order-status">{{ AdminLanguage::pick('কোর্সটি এখনো অনুমোদিত নয়', 'The course is not approved yet') }}</span>
                        @if ($admission->course->status === 'pending')
                            <a href="{{ route('admin.courses.pending') }}">{{ AdminLanguage::pick('কোর্স দেখুন', 'See the course') }}</a>
                        @endif
                    </small>
                @endif
                @if ($state === 'waiting' && App\Site\CourseGroups::of($admission->course, $recorded[$admission->course_id] ?? []) !== 'batch')
                    <small>{{ AdminLanguage::pick('কোর্সটি এখন রেকর্ডেড। অনুমোদন করলে ব্যাচের কোর্স হবে।', 'The course is a recorded one now. With the approval it becomes a course in batches.') }}</small>
                @endif
            </div>
            <div>@include('site.website.batch-times', ['batch' => $batch ?? $admission])</div>
            <div>
                <b>{{ $batch ? "$batch->taken / $batch->seats" : $admission->seats }}</b>
                <small>{{ $batch ? AdminLanguage::pick('আসন ভর্তি', 'seats taken') : AdminLanguage::pick('আসন', 'seats') }}</small>
                @if ($admission->reason)
                    <small>{{ AdminLanguage::pick('কারণ', 'Reason') }}: {{ $admission->reason }}</small>
                @endif
            </div>
            <div class="site-actions">
                @if ($state === 'waiting')
                    <form method="POST" action="{{ route('admin.website.admissions.approve', $admission) }}">
                        @csrf
                        @method('PUT')
                        <button class="site-button small main">{{ AdminLanguage::pick('অনুমোদন', 'Approve') }}</button>
                    </form>
                    <a href="{{ route('admin.website.admissions.edit', $admission) }}" class="site-button small">{{ AdminLanguage::pick('এডিট', 'Edit') }}</a>
                    <button type="button" class="site-button small" onclick="document.getElementById('reject-{{ $admission->id }}').showModal()">{{ AdminLanguage::pick('বাতিল', 'Reject') }}</button>
                    <dialog id="reject-{{ $admission->id }}" class="site-dialog">
                        <form method="POST" action="{{ route('admin.website.admissions.reject', $admission) }}" style="display:block">
                            @csrf
                            @method('PUT')
                            <label for="reason-{{ $admission->id }}">{{ AdminLanguage::pick('কী ঠিক করতে হবে? শিক্ষক এটি দেখবেন।', 'What has to change? The teacher sees this.') }}</label>
                            <textarea id="reason-{{ $admission->id }}" name="reason" class="form-control mb-3" rows="4" maxlength="1000" required></textarea>
                            <button class="site-button main">{{ AdminLanguage::pick('পাঠান', 'Send') }}</button>
                            <button type="button" class="site-button" onclick="this.closest('dialog').close()">{{ AdminLanguage::pick('ফিরে যান', 'Back') }}</button>
                        </form>
                    </dialog>
                @elseif ($batch)
                    <a href="{{ route('admin.website.batches.show', $batch) }}" class="site-button small">{{ AdminLanguage::pick('শিক্ষার্থী', 'Students') }}</a>
                    <a href="{{ route('admin.website.batches.edit', $batch) }}" class="site-button small">{{ AdminLanguage::pick('এডিট', 'Edit') }}</a>
                @endif
            </div>
        </article>
    @empty
        <p class="site-nothing">{{ AdminLanguage::pick('এখানে কিছু নেই।', 'Nothing here.') }}</p>
    @endforelse
@endsection
