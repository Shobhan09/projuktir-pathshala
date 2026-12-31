{{-- A quiz or an assignment on or off, in the lists of the teacher: app/Site/SwitchedOff.php --}}
<form method="POST" action="{{ route('instructor.switch', [$kind, $item->id]) }}" class="d-flex align-items-center justify-content-between gap-3 mb-3">
    @csrf
    @method('PUT')
    <small class="text-muted">{{ $isOn ? 'On: the students see it.' : 'Off: the students do not see it, and it does not count for their progress.' }}</small>
    <div class="form-check form-switch m-0">
        <input class="form-check-input" type="checkbox" role="switch" name="on" value="1" @checked($isOn) aria-label="{{ $item->title }}" style="cursor: pointer;" onchange="this.form.submit()">
    </div>
</form>
