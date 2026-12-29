{{-- The dashboard of a teacher who is not approved yet: everything is locked but this page. app/Site/TeacherFormController.php --}}
@extends('layouts.instructor')

@push('styles')
<style>
    /* The server closes these pages too: app/Site/LockedTeacher.php */
    .eduex-sidebar .eduex-menu-link[data-locked], .eduex-header [data-locked] { opacity: .5; cursor: not-allowed; }
    .eduex-sidebar .eduex-menu-link[data-locked]::after { content: "\f023"; margin-left: auto; font: 900 11px "Font Awesome 6 Free", "Font Awesome 6 Pro", "Font Awesome 5 Free"; }
    .teacher-application { max-width: 760px; margin: 0 auto; }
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
        <form method="POST" action="{{ route('instructor.application.send') }}" enctype="multipart/form-data" class="card border-0 shadow-sm rounded-4 bg-white p-4" id="teacher-form">
            @csrf
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="full_name" class="form-label fw-semibold">Full name (as on your NID)</label>
                    <input id="full_name" name="full_name" value="{{ old('full_name', $form?->full_name ?? $user->name) }}" maxlength="100" autocomplete="name" required
                        class="form-control @error('full_name') is-invalid @enderror">
                    @error('full_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="nid" class="form-label fw-semibold">NID number</label>
                    <input id="nid" name="nid" value="{{ old('nid', $form?->nid) }}" maxlength="25" inputmode="numeric" autocomplete="off" required
                        class="form-control @error('nid') is-invalid @enderror">
                    @error('nid')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                @foreach ($documents as $number => $title)
                    <div class="col-md-6">
                        <label for="file_{{ $number }}" class="form-label fw-semibold">{{ $title }}</label>
                        <input type="file" id="file_{{ $number }}" name="files[{{ $number }}]" accept=".jpg,.jpeg,.png,.pdf" required
                            class="form-control @error("files.$number") is-invalid @enderror">
                        @error("files.$number")<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                @endforeach
            </div>
            <p class="text-muted small mt-3 mb-3">
                @if ($documents) JPG, PNG or PDF, at most {{ $mostMb }} MB each. @endif
                Only our team can see this information.
            </p>
            <div><button type="submit" class="btn btn-primary px-4 py-2">Send for review</button></div>
        </form>
    @elseif ($form)
        <div class="card border-0 shadow-sm rounded-4 bg-white p-4">
            <h4 class="text-dark mb-3" style="font-size: 17px;">You sent this on {{ $form->sent_at->timezone(config('website.timezone'))->format('j M Y, g:i A') }}</h4>
            <p class="mb-2"><strong>Full name:</strong> {{ $form->full_name }}</p>
            <p class="mb-2"><strong>NID number:</strong> {{ Str::mask($form->nid, '•', 0, -4) }}</p>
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
    document.getElementById('teacher-form')?.addEventListener('submit', (event) => {
        const button = event.target.querySelector('button[type=submit]');
        button.disabled = true;
        button.textContent = 'Sending…';
    });
</script>
@endpush
