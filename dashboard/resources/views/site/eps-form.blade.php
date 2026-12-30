{{-- EPS in Settings > Payment Gateways: app/Site/AddEpsForm.php --}}
@use('App\Site\EpsSettings')
@php($chosen = old('mode', $settings['mode']))
<form action="{{ route('admin.settings.gateways.update', 'eps') }}" method="POST" id="eps-form" autocomplete="off">
    @csrf
    @method('PUT')
    <p class="text-muted">The checkout of the website uses these settings. A change is there after a few seconds.</p>

    <div class="form-group">
        <div class="custom-control custom-switch">
            <input type="checkbox" class="custom-control-input" id="enable-eps" name="is_enabled" value="1" @checked(old('_token') ? old('is_enabled') : $settings['isOn'])>
            <label class="custom-control-label" for="enable-eps">Students can pay with EPS</label>
        </div>
    </div>

    <div class="form-group">
        <label class="d-block">Which account takes the payments?</label>
        @foreach (EpsSettings::MODES as $mode => $name)
            <div class="custom-control custom-radio custom-control-inline">
                <input type="radio" class="custom-control-input" id="eps-mode-{{ $mode }}" name="mode" value="{{ $mode }}" @checked($chosen === $mode)>
                <label class="custom-control-label" for="eps-mode-{{ $mode }}">{{ $name }}</label>
            </div>
        @endforeach
        @error('mode')<small class="d-block text-danger mt-1">{{ $message }}</small>@enderror
    </div>

    @foreach (EpsSettings::MODES as $mode => $name)
        <fieldset class="border rounded p-3 mb-3">
            <h6 class="mb-3">{{ $name }}
                @if ($settings['mode'] === $mode && $settings['isOn'])
                    <span class="badge badge-{{ $mode === 'live' ? 'success' : 'warning' }} ml-2">In use</span>
                @endif
            </h6>
            @foreach (EpsSettings::FIELDS as $field => [$title, $isSecret])
                @php($saved = $settings['accounts'][$mode][$field] ?? '')
                <div class="form-group">
                    <label for="eps-{{ $mode }}-{{ $field }}">{{ $title }}</label>
                    <input id="eps-{{ $mode }}-{{ $field }}" name="eps[{{ $mode }}][{{ $field }}]" class="form-control" maxlength="500"
                        @if ($isSecret) type="password" autocomplete="new-password" placeholder="{{ $saved === '' ? 'Not saved yet' : 'Saved. Leave it empty to keep it' }}"
                        @else type="text" autocomplete="off" value="{{ old("eps.$mode.$field", $saved) }}" @endif>
                    @error("eps.$mode.$field")<small class="text-danger">{{ $message }}</small>@enderror
                </div>
            @endforeach
            @if ($mode === 'sandbox')
                <div class="form-group">
                    <label for="eps-testers">Who may test on the real website</label>
                    <textarea id="eps-testers" name="testers" class="form-control" rows="2" style="height: 70px !important;" maxlength="2000" placeholder="name@example.com">{{ old('testers', implode("\n", $settings['testers'])) }}</textarea>
                    <small class="form-text text-muted">The email addresses of student accounts, one on each line. The sandbox takes no real money, so on the real
                        website only they see EPS while it is chosen. Everybody else sees cash.</small>
                    @error('testers')<small class="text-danger">{{ $message }}</small>@enderror
                </div>
            @endif
            <button type="submit" name="check" value="{{ $mode }}" class="btn btn-outline-primary btn-sm"><i class="fas fa-plug"></i> Save and check the connection</button>
        </fieldset>
    @endforeach

    <div class="text-right">
        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Changes</button>
    </div>
</form>
