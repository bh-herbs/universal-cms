<x-filament-widgets::widget>
    <x-filament::section icon="heroicon-o-exclamation-triangle" icon-color="danger" :heading="__('admin.warnings.modules_title')">
        <p>{{ __('admin.warnings.modules_text') }}</p>

        <ul>
            @foreach ($failures as $title => $reason)
                <li><strong>{{ $title }}:</strong> {{ $reason }}</li>
            @endforeach
        </ul>
    </x-filament::section>
</x-filament-widgets::widget>
