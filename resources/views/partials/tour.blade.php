{{--
    The first-visit tour (resources/js/app.js, "tour"). Each step points at an
    element with a matching data-tour attribute; a step whose element is not on
    the screen (a small phone, a menu the person cannot see) is shown in the
    middle instead. Finishing or skipping marks the tour as seen.
--}}
@php
    $steps = [
        ['target' => null, 'title' => __('Welcome to Project Tracker'), 'text' => __('A one-minute look at where things are. You can leave the tour at any time and start it again from your profile.')],
        ['target' => 'projects', 'title' => __('Projects'), 'text' => __('Every project of :organization, with its tasks, budget, expenses, files and documents.', ['organization' => $organization->name])],
        ['target' => 'new-project', 'title' => __('Start a project'), 'text' => __('Create one empty, or from a template with its milestones and tasks already laid out.')],
        ['target' => 'my-tasks', 'title' => __('Your tasks'), 'text' => __('Everything assigned to you, across all projects, with what is due first.')],
        ['target' => 'search', 'title' => __('Find anything'), 'text' => __('Search projects, tasks and documents. Type a reference such as BOR-12 to jump straight to a task.')],
        ['target' => 'notifications', 'title' => __('Notifications'), 'text' => __('Assignments, mentions and approvals arrive here, and by email or Telegram if you choose.')],
        ['target' => 'language', 'title' => __('Your language'), 'text' => __('Use Project Tracker in English, Amharic or Afaan Oromo.')],
        ['target' => 'settings', 'title' => __('Settings'), 'text' => __('Invite people, choose the plan and connect other tools.')],
    ];
@endphp
<div x-data="tour(@js($steps), @js(route('tour.done')), @js(csrf_token()))" x-cloak>
    <div x-show="open" class="fixed inset-0 z-40 bg-black/40" x-on:click="finish()" aria-hidden="true"></div>
    <div x-show="open" x-ref="card" role="dialog" aria-modal="true" :aria-labelledby="'tour-title'"
         class="fixed z-50 w-[min(22rem,calc(100vw-2rem))] rounded border border-line bg-surface p-4 shadow-lg"
         :style="position" x-on:keydown.escape.window="finish()">
        <p class="muted m-0 text-xs" x-text="(index + 1) + ' / ' + steps.length"></p>
        <h2 id="tour-title" class="mb-1 mt-1 text-lg" x-text="step.title"></h2>
        <p class="m-0 text-sm" x-text="step.text"></p>
        <div class="mt-3 flex items-center justify-between gap-2">
            <button type="button" class="link-button text-sm" x-on:click="finish()">{{ __('Skip the tour') }}</button>
            <span class="flex gap-2">
                <button type="button" class="button button-quiet" x-show="index > 0" x-on:click="go(index - 1)">{{ __('Back') }}</button>
                <button type="button" class="button" x-ref="next" x-on:click="index === steps.length - 1 ? finish() : go(index + 1)"
                        x-text="index === steps.length - 1 ? @js(__('Done')) : @js(__('Next'))"></button>
            </span>
        </div>
    </div>
</div>
