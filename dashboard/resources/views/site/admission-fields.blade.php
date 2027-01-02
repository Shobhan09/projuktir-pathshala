{{-- The fields of a batch, for the teachers: in the course form ($group = 'batch[online]' or 'batch[offline]') and alone ($group = null) --}}
@use('App\Site\Batch')
@php
    $name = fn (string $field) => collect($group ? [$group, ...explode('.', $field)] : explode('.', $field))->map(fn ($part, $place) => $place ? "[$part]" : $part)->implode('');
    $form = $admission->toForm();
    $id = $group ? "batch-$admission->mode-" : 'batch-';
    $value = fn (string $field) => old($field, data_get($form, $field));
    $problem = fn (string $field) => $group ? null : $errors->first($field);
    $input = 'form-control eduex-form-input form-control-styled';
@endphp
@once
<style>
    form select.no-nice-select { height: auto; min-height: 40px; padding-top: 8px; padding-bottom: 8px; }
    .batch-days { display: flex; flex-wrap: wrap; gap: 8px; }
    .batch-days label { margin: 0; cursor: pointer; }
    .batch-days input { position: absolute; opacity: 0; }
    .batch-days span { display: inline-block; padding: 6px 14px; border: 1px solid #dfe3ea; border-radius: 20px; background: #fff; font-size: 14px; }
    .batch-days input:checked + span { border-color: var(--eduex-primary, #635bff); background: var(--eduex-primary, #635bff); color: #fff; }
    .batch-days input:focus-visible + span { outline: 3px solid rgba(99, 91, 255, .4); outline-offset: 2px; }
    .batch-fields .form-label { font-weight: 600; font-size: 14px; }
</style>
@endonce
<div class="row g-3 batch-fields">
    @foreach ([
        ['seats', 'Seats', 'number', 'The admission closes when all are taken', ['min' => 1, 'max' => 10000]],
        ['admission_ends_on', 'Last day of admission', 'date', 'After this day nobody can enrol', []],
        ['starts_on', 'First class', 'date', null, []],
        ['ends_on', 'Last class', 'date', null, []],
    ] as [$field, $label, $type, $hint, $more])
        <div class="col-md-6">
            <label class="form-label" for="{{ $id }}{{ $field }}">{{ $label }} <span class="text-danger">*</span></label>
            <input type="{{ $type }}" id="{{ $id }}{{ $field }}" name="{{ $name($field) }}" value="{{ $value($field) }}" class="{{ $input }}"
                @foreach ($more as $key => $limit) {{ $key }}="{{ $limit }}" @endforeach @required(! $group)>
            @if ($hint)<small class="text-muted">{{ $hint }}</small>@endif
            @if ($problem($field))<small class="text-danger d-block">{{ $problem($field) }}</small>@endif
        </div>
    @endforeach
    @unless ($group)
    <div class="col-md-6">
        <label class="form-label" for="batch-mode">Classes</label>
        <select id="batch-mode" name="{{ $name('mode') }}" class="{{ $input }} form-select no-nice-select">
            @foreach (App\Site\Admission::modesOf($admission->course_id, $admission->exists ? $admission->mode : null) as $mode)
                <option value="{{ $mode }}" @selected($value('mode') === $mode)>{{ Batch::MODES[$mode][1] }}</option>
            @endforeach
        </select>
        @if ($problem('mode'))<small class="text-danger d-block">{{ $problem('mode') }}</small>@endif
    </div>
    @endunless

    @foreach ([
        ['', 'Class', ['days', 'time_from', 'time_to'], true],
        ['support.0.', 'Support class', ['days', 'from', 'to'], false],
        ['support.1.', 'Second support class', ['days', 'from', 'to'], false],
    ] as [$start, $label, [$days, $from, $to], $isNeeded])
        <fieldset class="col-12 border-top pt-3">
            <legend class="form-label fs-6 mb-2">{{ $label }} days and time @if ($isNeeded)<span class="text-danger">*</span>@else<small class="text-muted fw-normal">(optional)</small>@endif</legend>
            <div class="batch-days mb-2">
                @foreach (Batch::DAYS as $day => $title)
                    <label><input type="checkbox" name="{{ $name($start.$days) }}[]" value="{{ $day }}" @checked(in_array($day, array_map('intval', (array) $value($start.$days)), true))><span>{{ $title[1] }}</span></label>
                @endforeach
            </div>
            <div class="row g-3">
                @foreach ([$from => 'from', $to => 'to'] as $field => $word)
                    <div class="col-6">
                        <label class="small text-muted" for="{{ $id }}{{ str_replace('.', '-', $start.$field) }}">{{ $label }} {{ $word }}</label>
                        <input type="time" id="{{ $id }}{{ str_replace('.', '-', $start.$field) }}" name="{{ $name($start.$field) }}" value="{{ $value($start.$field) }}" class="{{ $input }}" @required($isNeeded && ! $group)>
                        @if ($problem($start.$field))<small class="text-danger d-block">{{ $problem($start.$field) }}</small>@endif
                    </div>
                @endforeach
            </div>
            @if ($isNeeded && $problem('days'))<small class="text-danger d-block">{{ $problem('days') }}</small>@endif
            @if ($start === 'support.0.' && $problem('support'))<small class="text-danger d-block">{{ $problem('support') }}</small>@endif
        </fieldset>
    @endforeach
</div>
