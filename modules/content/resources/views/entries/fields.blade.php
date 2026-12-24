{{-- $row['html'] собирает вид поля: всё, кроме очищенного HTML редактора, уже экранировано. --}}
@if ($rows)
    @include('content::entries.styles')
    <dl class="entry-fields">
        @foreach ($rows as $row)
            <div class="entry-field entry-field-{{ $row['field']->type }}">
                <dt>{{ $row['field']->label }}</dt>
                <dd>{!! $row['html'] !!}</dd>
            </div>
        @endforeach
    </dl>
@endif
