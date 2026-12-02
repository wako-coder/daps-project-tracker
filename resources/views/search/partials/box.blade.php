{{--
    The search box shown on every page inside an organization. Expects: $organization.
    Only on routes under /orgs/{organization}: elsewhere a view's own loop variable can be called $organization.
--}}
@if (request()->route('organization') instanceof \App\Models\Organization)
<form method="GET" action="{{ route('search.index', $organization) }}" role="search" class="search-box">
    <label for="search-q" class="sr-only">{{ __('Search projects and tasks') }}</label>
    <svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true" class="search-icon"><circle cx="11" cy="11" r="7" fill="none" stroke="currentColor" stroke-width="2"/><path d="M20 20l-3.5-3.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
    <input type="search" name="q" id="search-q" maxlength="100"
           value="{{ request()->routeIs('search.index') ? \App\Support\Search\Search::term(request()->query('q')) : '' }}"
           placeholder="{{ __('Search projects, tasks and documents') }}">
    <button type="submit" class="sr-only">{{ __('Search') }}</button>
</form>
@endif
