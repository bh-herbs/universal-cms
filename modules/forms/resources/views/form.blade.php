@php($failed = $errors->getBag($bag))
<div class="cms-form" id="form-{{ $form->slug }}">
    @if (session('form_sent') === $form->slug)
        <p class="cms-form-success" role="status">{{ $form->success_message ?: __('forms::forms.sent') }}</p>
    @else
        <form method="POST" action="{{ route('forms.submit', $form->slug) }}">
            @csrf
            <input type="hidden" name="_stamp" value="{{ $stamp }}">
            {{-- Ловушка для ботов: человек и программа чтения с экрана это поле не встретят. --}}
            <div style="position: absolute; left: -9999px" aria-hidden="true">
                <label>{{ __('forms::forms.honeypot') }} <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
            </div>

            @if ($failed->any())
                <p class="cms-form-error" role="alert">{{ $failed->first('form') ?: __('forms::forms.errors.check') }}</p>
            @endif

            @foreach ($fields as $field)
                @php($name = 'fields['.$field['key'].']')
                @php($id = 'form-'.$form->slug.'-'.$field['key'])
                @php($value = $failed->any() ? old('fields.'.$field['key']) : null)
                @php($value = is_scalar($value) ? (string) $value : '')
                @php($error = $failed->first('fields.'.$field['key']))
                <div class="cms-form-field">
                    @if (in_array($field['type'], ['checkbox', 'consent'], true))
                        <label class="cms-form-check" for="{{ $id }}">
                            <input type="checkbox" id="{{ $id }}" name="{{ $name }}" value="1" @checked($value === '1') @required($field['required']) @if ($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>
                            <span>{{ $field['label'] }}@if ($field['required'])<span class="cms-form-required" aria-hidden="true"> *</span>@endif
                                @if ($field['link'])
                                    <a href="{{ $field['link'] }}" target="_blank" rel="noopener">{{ __('forms::forms.policy') }}</a>
                                @endif
                            </span>
                        </label>
                    @else
                        <label for="{{ $id }}">{{ $field['label'] }}@if ($field['required'])<span class="cms-form-required" aria-hidden="true"> *</span>@endif</label>
                        @if ($field['type'] === 'textarea')
                            <textarea id="{{ $id }}" name="{{ $name }}" rows="5" maxlength="5000" @required($field['required']) @if ($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>{{ $value }}</textarea>
                        @elseif ($field['type'] === 'select')
                            <select id="{{ $id }}" name="{{ $name }}" @required($field['required']) @if ($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>
                                <option value="">{{ __('forms::forms.choose') }}</option>
                                @foreach ($field['options'] as $option)
                                    <option value="{{ $option }}" @selected($value === $option)>{{ $option }}</option>
                                @endforeach
                            </select>
                        @else
                            <input id="{{ $id }}" name="{{ $name }}" value="{{ $value }}" type="{{ ['email' => 'email', 'phone' => 'tel'][$field['type']] ?? 'text' }}" maxlength="{{ $field['type'] === 'phone' ? 30 : 255 }}" @if ($field['type'] !== 'text') autocomplete="{{ $field['type'] === 'email' ? 'email' : 'tel' }}" @endif @required($field['required']) @if ($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>
                        @endif
                    @endif
                    @if ($error)
                        <p class="cms-form-error" id="{{ $id }}-error">{{ $error }}</p>
                    @endif
                </div>
            @endforeach

            <button type="submit">{{ $form->submit_label ?: __('forms::forms.submit') }}</button>
        </form>
    @endif
</div>
