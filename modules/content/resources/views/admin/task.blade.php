@php $task = $getRecord()->task ?? ['done' => 0, 'total' => 0] @endphp
<div wire:poll.1s="continueTask">
    <p>{{ __('content::content.task.running', ['done' => $task['done'], 'total' => max($task['total'], $task['done'])]) }}</p>
    <progress value="{{ $task['done'] }}" max="{{ max(1, $task['total']) }}" style="width:100%"></progress>
</div>
