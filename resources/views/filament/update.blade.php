<x-filament-panels::page>
    <style>
        .cms-update { display: grid; gap: 14px; }
        .cms-update p { max-width: 70ch; }
        .cms-update dl { display: grid; grid-template-columns: max-content 1fr; gap: 6px 20px; }
        .cms-update dt { opacity: .7; }
        .cms-update dd { overflow-wrap: anywhere; }
        .cms-update code { font-family: ui-monospace, monospace; font-size: .9em; }
        .cms-update progress { width: 100%; height: 10px; accent-color: var(--primary-600); }
        .cms-update ul { padding-left: 20px; list-style: disc; }
        .cms-update-problems { padding: 12px 16px; border-left: 3px solid #dc2626; background: color-mix(in srgb, #dc2626 8%, transparent); }
        .cms-update-note { padding: 12px 16px; border-left: 3px solid #d97706; background: color-mix(in srgb, #d97706 8%, transparent); }
        .cms-update-buttons { display: flex; flex-wrap: wrap; gap: 10px; }
        .cms-update pre { overflow: auto; max-height: 260px; padding: 12px; font-size: .85em; background: color-mix(in srgb, currentColor 6%, transparent); }
        .cms-update input[type=file] { max-width: 100%; margin-top: 6px; }
        .cms-update input::file-selector-button { margin-inline-end: 12px; padding: 8px 14px; font: inherit; color: inherit; background: none; border: 1px solid color-mix(in srgb, currentColor 30%, transparent); border-radius: 8px; cursor: pointer; }
        @media (max-width: 500px) { .cms-update dl { grid-template-columns: 1fr; gap: 2px; } .cms-update dd { margin-bottom: 8px; } }
    </style>

    @if ($stage === 'done' || $stage === 'undone')
        <x-filament::section :heading="__($stage === 'done' ? 'update.done' : 'update.undone', ['version' => $state->get('to')])">
            <div class="cms-update">
                @if ($stage === 'undone')
                    <p class="cms-update-problems">{{ $state->get('reason') }}</p>
                    <p>{{ __('update.undone_hint', ['version' => config('cms.version')]) }}</p>
                @elseif ($hasBackup)
                    <p>{{ __('update.backup_hint', ['version' => $state->get('from')]) }} <code>storage/app/cms-update</code></p>
                    <div>{{ $this->forgetAction }}</div>
                @endif
                @if ($log)
                    <details><summary>{{ __('update.log') }}</summary><pre>{{ implode("\n", $log) }}</pre></details>
                @endif
            </div>
        </x-filament::section>
    @endif

    @if ($hasWork)
        <x-filament::section :heading="__($stage === 'uploaded' ? 'update.unpacking' : 'update.cleaning')">
            <div class="cms-update" wire:key="work-{{ $stage }}" x-data="{
                percent: 0,
                async run() {
                    for (let failures = 0; failures < 20;) {
                        try {
                            const answer = await $wire.work();
                            if (answer.problem || ! answer.more) return;
                            this.percent = answer.percent;
                        } catch (e) { failures++; await new Promise((next) => setTimeout(next, 2000)); }
                    }
                },
            }" x-init="run()">
                <progress max="100" x-bind:value="percent"></progress>
                <p>{{ __('update.site_works') }}</p>
            </div>
        </x-filament::section>
    @elseif ($stage === 'ready')
        <x-filament::section :heading="__('update.ready', ['version' => $info['version']])">
            <div class="cms-update">
                <dl>
                    <dt>{{ __('update.version') }}</dt><dd>{{ config('cms.version') }} → <strong>{{ $info['version'] }}</strong></dd>
                    <dt>{{ __('update.file') }}</dt><dd>{{ $state->get('file')['name'] }}, {{ \Illuminate\Support\Number::fileSize($state->get('file')['size'], 1) }}</dd>
                    <dt>SHA-256</dt><dd><code>{{ $state->get('sha256') }}</code></dd>
                </dl>
                <p class="cms-update-note">{{ __('update.only_releases') }} <a href="{{ config('cms.releases_url') }}" target="_blank" rel="noopener noreferrer"><u>{{ config('cms.releases_url') }}</u></a></p>
                @if ($problems)
                    <div class="cms-update-problems" role="alert"><ul>@foreach ($problems as $problem)<li>{{ $problem }}</li>@endforeach</ul></div>
                @else
                    <p>{{ __('update.what_happens') }}</p>
                @endif
                @foreach ($warnings as $warning)
                    <p class="cms-update-note">{{ $warning }}</p>
                @endforeach
                <div class="cms-update-buttons">{{ $this->beginAction }} {{ $this->forgetAction }}</div>
            </div>
        </x-filament::section>
    @else
        <x-filament::section :heading="__('update.upload')" :description="__('update.current', ['version' => config('cms.version')])">
            <div class="cms-update" wire:ignore x-data="{
                percent: null, problem: '',
                async send(file) {
                    if (! file) return;
                    this.problem = ''; this.percent = 0;
                    try {
                        const start = await $wire.startUpload(file.name, file.size, String(file.lastModified));
                        if (start.problem) throw new Error(start.problem);
                        let received = start.received;
                        for (let failures = 0; received < file.size;) {
                            this.percent = Math.floor(received / file.size * 100);
                            const form = new FormData();
                            form.append('part', file.slice(received, received + start.chunk), 'part');
                            form.append('offset', received);
                            try {
                                const answer = await fetch(@js(route('cms.update.upload')), {method: 'POST', body: form, headers: {'X-CSRF-TOKEN': @js(csrf_token()), Accept: 'application/json'}});
                                const data = await answer.json();
                                if (answer.status === 422) throw Object.assign(new Error(data.message), {final: true});
                                if (! answer.ok) throw new Error(data.message);
                                received = data.received; failures = 0;
                            } catch (e) {
                                if (e.final || ++failures > 10) throw e;
                                await new Promise((next) => setTimeout(next, 1500 * failures));
                            }
                        }
                        this.percent = 100;
                        const end = await $wire.finishUpload();
                        if (end.problem) throw new Error(end.problem);
                    } catch (e) { this.problem = e.message; this.percent = null; }
                },
            }">
                <p>{{ __('update.only_releases') }} <a href="{{ config('cms.releases_url') }}" target="_blank" rel="noopener noreferrer"><u>{{ config('cms.releases_url') }}</u></a></p>
                <label>
                    <span>{{ __('update.choose') }}</span><br>
                    <input type="file" id="cms-update-file" accept=".zip,application/zip" x-on:change="send($event.target.files[0])" x-bind:disabled="percent !== null">
                </label>
                <template x-if="percent !== null"><div><progress max="100" x-bind:value="percent"></progress><p>{{ __('update.uploading') }} <span x-text="percent + '%'"></span></p></div></template>
                <p class="cms-update-problems" role="alert" x-show="problem" x-text="problem" x-cloak></p>
                <p>{{ __('update.resume') }}</p>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
