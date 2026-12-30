{{-- The dashboard of a teacher who is not approved yet: everything is locked but this page. app/Site/TeacherFormController.php --}}
@extends('layouts.instructor')

@push('styles')
<style>
    /* The server closes these pages too: app/Site/LockedTeacher.php */
    .eduex-sidebar .eduex-menu-link[data-locked], .eduex-header [data-locked] { opacity: .5; cursor: not-allowed; }
    .eduex-sidebar .eduex-menu-link[data-locked]::after { content: "\f023"; margin-left: auto; font: 900 11px "Font Awesome 6 Free", "Font Awesome 6 Pro", "Font Awesome 5 Free"; }
    .teacher-application { max-width: 760px; margin: 0 auto; }
    #teacher-form h4 { font-size: 16px; font-weight: 700; color: #0f172a; margin: 28px 0 14px; padding-top: 22px; border-top: 1px solid #eef2f7; }
    #teacher-form h4:first-of-type { margin-top: 0; padding-top: 0; border: 0; }
    #teacher-form .form-select { background-image: none; } /* the theme draws the arrow */
    #teacher-form [hidden] { display: none !important; }
    #teacher-form .invalid-feedback:not(:empty) { display: block; }
</style>
@endpush

@section('content')
<div class="teacher-application">
    <div class="card border-0 shadow-sm rounded-4 bg-white p-4 mb-4" role="status">
        @if ($reason !== null)
            <h3 class="fw-bold text-dark mb-2" style="font-size: 22px;">Your application was not approved</h3>
            <p class="mb-2"><strong>Reason:</strong> {{ $reason }}</p>
            <p class="text-muted mb-0">
                @if ($canSend)
                    Please correct it and send the form again.
                @else
                    A question? <a href="{{ config('website.url') }}/contact">Contact us</a>.
                @endif
            </p>
        @else
            <h3 class="fw-bold text-dark mb-2" style="font-size: 22px;">Your account is under review</h3>
            <p class="text-muted mb-0">
                {{ $canSend ? 'Please fill in this form, so our team can check your application.' : 'Our team is checking your application.' }}
                Your dashboard unlocks after the approval, and you get an email.
            </p>
        @endif
    </div>

    @if ($canSend)
        @php
            $isPassport = $form?->id_type === 'passport';
            $star = fn (bool $isRequired) => new Illuminate\Support\HtmlString($isRequired ? '<span class="text-danger" title="Required">*</span>' : '<small class="text-muted fw-normal">(optional)</small>');
            $must = fn (string $item) => $items[$item] === 'required';
        @endphp
        <form method="POST" action="{{ route('instructor.application.send') }}" enctype="multipart/form-data" novalidate class="card border-0 shadow-sm rounded-4 bg-white p-4" id="teacher-form"
            data-video-address="{{ route('instructor.application.video') }}" data-most-mb="{{ $mostMb }}" data-most-video-mb="{{ $mostVideoMb }}">
            @csrf
            <h4>Who you are</h4>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="full_name" class="form-label fw-semibold">Full name (as on your NID or passport) {{ $star(true) }}</label>
                    <input id="full_name" name="full_name" value="{{ $form?->full_name ?? $user->name }}" maxlength="100" autocomplete="name" class="form-control">
                    <div class="invalid-feedback" data-error="full_name"></div>
                </div>
                @if ($items['whatsapp'] !== 'off')
                    <div class="col-md-6">
                        <label for="whatsapp" class="form-label fw-semibold">WhatsApp number or link {{ $star($must('whatsapp')) }}</label>
                        <input id="whatsapp" name="whatsapp" value="{{ $form?->details['whatsapp'] ?? $user->phone }}" maxlength="200" class="form-control">
                        <div class="invalid-feedback" data-error="whatsapp"></div>
                    </div>
                @endif
                <div class="col-md-6">
                    <label for="id_type" class="form-label fw-semibold">NID or passport {{ $star(true) }}</label>
                    <select id="id_type" name="id_type" class="form-select">
                        <option value="nid">NID</option>
                        <option value="passport" @selected($isPassport)>Passport</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label for="nid" class="form-label fw-semibold"><span data-for="nid">NID number</span><span data-for="passport">Passport number</span> {{ $star(true) }}</label>
                    <input id="nid" name="nid" value="{{ $form?->nid }}" maxlength="25" autocomplete="off" class="form-control">
                    <div class="invalid-feedback" data-error="nid"></div>
                </div>
                @foreach (['id_front', 'id_back', 'passport'] as $key)
                    @include('site.teacher-form-file', ['key' => $key, 'file' => $files[$key]])
                @endforeach
            </div>

            @if (isset($files['bank']) || isset($files['tin']) || isset($files['address']))
                <h4>Bank, TIN and address</h4>
                <div class="row g-3">
                    @isset($files['bank'])
                        @include('site.teacher-form-file', ['key' => 'bank', 'file' => $files['bank'], 'wide' => true])
                    @endisset
                    @isset($files['tin'])
                        <div class="col-md-6">
                            <label for="tin" class="form-label fw-semibold">TIN {{ $must('tin') ? $star(true) : '' }} @unless ($must('tin'))<small class="text-muted fw-normal">(if any)</small>@endunless</label>
                            <input id="tin" name="tin" value="{{ $form?->details['tin'] ?? '' }}" maxlength="20" inputmode="numeric" autocomplete="off" placeholder="12 digits" class="form-control">
                            <div class="invalid-feedback" data-error="tin"></div>
                        </div>
                        @include('site.teacher-form-file', ['key' => 'tin', 'file' => $files['tin']])
                    @endisset
                    @isset($files['address'])
                        <div class="col-md-6">
                            <label for="address_type" class="form-label fw-semibold">Address verification {{ $star($must('address')) }}</label>
                            <select id="address_type" name="address_type" class="form-select">
                                <option value="utility">Utility bill</option>
                                <option value="bank" @selected(($form?->details['address_type'] ?? '') === 'bank')>Bank statement</option>
                            </select>
                            @if ($must('bank'))
                                <small class="text-muted" data-same-statement hidden>We use the bank statement above. Nothing more to choose.</small>
                            @endif
                            <div class="invalid-feedback" data-error="address_type"></div>
                        </div>
                        @include('site.teacher-form-file', ['key' => 'address', 'file' => ['title' => $must('bank') ? 'Utility bill' : 'Utility bill or bank statement'] + $files['address']])
                    @endisset
                </div>
            @endif

            <h4>Photo, video and more</h4>
            <div class="row g-3">
                @isset($files['selfie'])
                    @include('site.teacher-form-file', ['key' => 'selfie', 'file' => $files['selfie'], 'help' => 'Your own face, clear, without a mask or sunglasses.'])
                @endisset
                @isset($files['video'])
                    @include('site.teacher-form-file', ['key' => 'video', 'file' => $files['video'], 'help' => "Say your name and what you teach. At most $mostVideoMb MB."])
                @endisset
                @if ($items['previous'] !== 'off')
                    <div class="col-12">
                        <label for="previous" class="form-label fw-semibold">Previous mentorship video link {{ $star($must('previous')) }}</label>
                        <input id="previous" name="previous" type="url" value="{{ $form?->details['previous'] ?? '' }}" maxlength="300" placeholder="https://youtube.com/…" class="form-control">
                        <div class="invalid-feedback" data-error="previous"></div>
                    </div>
                @endif
                @foreach ($files as $key => $file)
                    @if (str_starts_with($key, 'more_'))
                        @include('site.teacher-form-file', ['key' => $key, 'file' => $file])
                    @endif
                @endforeach
            </div>

            <p class="text-muted small mt-4 mb-3">
                Documents: JPG, PNG or PDF, at most {{ $mostMb }} MB each. Only our team can see this information.
            </p>
            <div class="progress mb-3" hidden><div class="progress-bar" role="progressbar" aria-label="Sending" style="width: 0"></div></div>
            <div class="alert alert-danger py-2" role="alert" data-problem hidden></div>
            <div><button type="submit" class="btn btn-primary px-4 py-2">Send for review</button></div>
        </form>
    @elseif ($form)
        <div class="card border-0 shadow-sm rounded-4 bg-white p-4">
            <h4 class="text-dark mb-3" style="font-size: 17px;">You sent this on {{ $form->sent_at->timezone(config('website.timezone'))->format('j M Y, g:i A') }}</h4>
            <p class="mb-2"><strong>Full name:</strong> {{ $form->full_name }}</p>
            <p class="mb-2"><strong>{{ $form->idName() }}:</strong> {{ Str::mask($form->nid, '•', 0, -4) }}</p>
            @foreach (['tin' => 'TIN', 'whatsapp' => 'WhatsApp', 'previous' => 'Previous mentorship video'] as $key => $title)
                @if (! empty($form->details[$key]))
                    <p class="mb-2 text-break"><strong>{{ $title }}:</strong> {{ $key === 'tin' ? Str::mask($form->details[$key], '•', 0, -4) : $form->details[$key] }}</p>
                @endif
            @endforeach
            @foreach ($form->files as $file)
                <p class="mb-2"><strong>{{ $file['title'] }}:</strong> {{ $file['name'] }}</p>
            @endforeach
        </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
    // Locked: nothing in the menu opens. The website and signing out stay
    for (const link of document.querySelectorAll('.eduex-sidebar a[href], .eduex-header a[href*="/instructor/"]')) {
        if (link.matches('[href*="logout"]') || !link.href.includes('/instructor/')) continue;
        link.removeAttribute('href');
        link.setAttribute('aria-disabled', 'true');
        link.title = 'Locked until your account is approved';
        link.dataset.locked = '';
    }
    // The menu calls every teacher "Verified"
    document.querySelector('.eduex-footer-useremail')?.replaceChildren('Under review');
</script>
@if ($canSend)
    <script src="{{ asset('assets/site/teacher-form.js') }}?v={{ filemtime(public_path('assets/site/teacher-form.js')) }}"></script>
@endif
@endpush
