{{-- The application, on the page of the teacher in the admin area: app/Site/AddTeacherForm.php --}}
<div class="border rounded p-3 mb-4" id="teacher-application">
    <h5 class="mb-3">Application <span class="badge badge-{{ $state[1] }} ml-2">{{ $state[0] }}</span></h5>
    @if ($form)
        <div class="row">
            <div class="col-md-6">
                <p class="mb-2"><strong>Full Name:</strong> {{ $form->full_name }}</p>
                <p class="mb-2"><strong>NID Number:</strong> {{ $form->nid }}</p>
                <p class="mb-2"><strong>Sent:</strong> {{ $form->sent_at->timezone(config('website.timezone'))->format('j M Y, g:i A') }}</p>
            </div>
            <div class="col-md-6">
                @foreach ($form->files as $number => $file)
                    <p class="mb-2">
                        <strong>{{ $file['title'] }}:</strong>
                        <a href="{{ route('admin.instructor-form.file', [$form, $number]) }}" target="_blank" rel="noopener">{{ $file['name'] }}</a>
                        <small class="text-muted">{{ number_format(max(1, $file['size'] / 1024)) }} KB</small>
                    </p>
                @endforeach
            </div>
        </div>
    @elseif (! $teacher->hasVerifiedEmail())
        <p class="mb-0 text-muted">The teacher has not opened the link in our email yet.</p>
    @else
        <p class="mb-0 text-muted">{{ \App\Site\TeacherForm::isOn() ? 'The teacher has not sent the form yet.' : 'The application form is turned off.' }}</p>
    @endif
</div>
