{{--
    "Someone else changed this page". $url answers with the current fingerprint;
    $stamp is the one this page was drawn with. See App\Support\LiveChanges.
--}}
<div x-data="liveChanges(@js($url), @js($stamp))" x-cloak>
    <div x-show="by !== null" role="status" aria-live="polite"
         class="fixed inset-x-4 top-4 z-30 mx-auto flex max-w-xl flex-wrap items-center justify-between gap-3 rounded border border-line bg-surface p-3 shadow-lg">
        <span x-text="by ? @js(__(':name changed this page.')).replace(':name', by) : @js(__('This page was changed.'))"></span>
        <span class="flex gap-2">
            <button type="button" class="button" x-on:click="window.location.reload()">{{ __('Reload') }}</button>
            <button type="button" class="button button-quiet" x-on:click="dismiss()">{{ __('Later') }}</button>
        </span>
    </div>
</div>
