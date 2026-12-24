<x-filament-panels::page>
    <style>
        .cms-diff { white-space: pre-wrap; overflow-wrap: anywhere; line-height: 1.6; }
        .cms-diff del { background: color-mix(in srgb, #dc2626 16%, transparent); text-decoration: line-through; }
        .cms-diff ins { background: color-mix(in srgb, #16a34a 18%, transparent); text-decoration: none; }
        .cms-diff-row { padding: 14px 0; border-top: 1px solid color-mix(in srgb, currentColor 12%, transparent); }
        .cms-diff-row:first-child { border-top: 0; padding-top: 0; }
        .cms-diff-label { margin-bottom: 4px; font-size: .85em; font-weight: 600; opacity: .7; }
        .cms-versions { width: 100%; border-collapse: collapse; }
        .cms-versions li { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 16px; padding: 12px 0; border-top: 1px solid color-mix(in srgb, currentColor 12%, transparent); }
        .cms-versions li:first-child { border-top: 0; }
        .cms-versions-text { flex: 1 1 260px; min-width: 0; }
        .cms-versions-text small { display: block; opacity: .7; overflow-wrap: anywhere; }
        .cms-versions-buttons { display: flex; flex-wrap: wrap; gap: 8px; }
        .cms-compare { display: flex; flex-wrap: wrap; gap: 12px; margin-bottom: 16px; }
        .cms-compare label { flex: 1 1 220px; font-size: .85em; }
    </style>

    @if ($diff)
        <x-filament::section :heading="__('revisions.changes')">
            <div class="cms-compare">
                <label>{{ __('revisions.old') }}
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="oldId">
                            @if (! $oldId)
                                <option value="">{{ $diff['old'] ? ($options[$diff['old']->id] ?? '') : __('revisions.nothing_before') }}</option>
                            @endif
                            @foreach ($options as $id => $option)
                                <option value="{{ $id }}">{{ $option }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
                <label>{{ __('revisions.new') }}
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="newId">
                            @foreach ($options as $id => $option)
                                <option value="{{ $id }}">{{ $option }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
            </div>

            @forelse ($diff['rows'] as $row)
                <div class="cms-diff-row">
                    <div class="cms-diff-label">{{ $row['label'] }}</div>
                    @if ($row['parts'])
                        <div class="cms-diff">@foreach ($row['parts'] as [$sign, $text])@if ($sign === '-')<del>{{ $text }}</del>@elseif ($sign === '+')<ins>{{ $text }}</ins>@else{{ $text }}@endif @endforeach</div>
                    @else
                        <div>{{ __('revisions.formatting') }}</div>
                    @endif
                </div>
            @empty
                <p>{{ __('revisions.same') }}</p>
            @endforelse
        </x-filament::section>
    @endif

    <x-filament::section :heading="__('revisions.versions')" :description="__('revisions.limit_hint', ['count' => \App\Models\Revision::limit()])">
        <ul class="cms-versions">
            @forelse ($versions as $revision)
                <li wire:key="revision-{{ $revision->id }}">
                    <div class="cms-versions-text">
                        {{ cms_date($revision->created_at, __('admin.formats.datetime')) }} · {{ $revision->author() }}
                        @if ($revision->id === $current)
                            <x-filament::badge style="display: inline-flex">{{ __('revisions.current') }}</x-filament::badge>
                        @endif
                        <small>{{ __('revisions.reasons.'.$revision->reason) }}@if (($names = $labels($revision))->isNotEmpty()): {{ $names->implode(', ') }}@endif</small>
                    </div>
                    <div class="cms-versions-buttons">
                        <x-filament::button size="sm" color="gray" wire:click="compare({{ $revision->id }})">{{ __('revisions.show') }}</x-filament::button>
                        @if ($revision->id !== $current)
                            {{ ($this->restoreAction)(['revision' => $revision->id]) }}
                        @endif
                    </div>
                </li>
            @empty
                <li>{{ __('revisions.empty') }}</li>
            @endforelse
        </ul>
        <x-filament::pagination :paginator="$versions" />
    </x-filament::section>
</x-filament-panels::page>
