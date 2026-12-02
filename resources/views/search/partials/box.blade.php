{{--
    The search box shown on every page inside an organization. Expects: $organization.
    Only on routes under /orgs/{organization}: elsewhere a view's own loop variable can be called $organization.
--}}
@if (request()->route('organization') instanceof \App\Models\Organization)
<form method="GET" action="{{ route('search.index', $organization) }}" role="search" class="flex min-w-0 items-center gap-2">
    <label for="search-q" class="sr-only">{{ __('Search projects and tasks') }}</label>
    <input type="search" name="q" id="search-q" maxlength="100" class="min-w-0 w-full max-w-64"
           value="{{ request()->routeIs('search.index') ? \App\Support\Search\Search::term(request()->query('q')) : '' }}"
           placeholder="{{ __('Search') }}">
    <button type="submit" class="button button-quiet">{{ __('Search') }}</button>
</form>
@endif
