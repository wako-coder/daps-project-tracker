{{-- The views of a project's tasks. Expects $organization and $project. --}}
<nav class="filter" aria-label="{{ __('Task views') }}">
    @foreach (['projects.show' => __('List'), 'tasks.board' => __('Board'), 'tasks.calendar' => __('Calendar'), 'tasks.timeline' => __('Timeline')] as $name => $text)
        <a href="{{ route($name, [$organization, $project]) }}"
           @class(['current' => request()->routeIs($name)]) @if (request()->routeIs($name)) aria-current="page" @endif>{{ $text }}</a>
    @endforeach
</nav>
