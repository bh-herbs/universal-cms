<form class="search-form" action="{{ route('search') }}" method="GET" role="search">
    <input type="search" name="q" value="{{ $value ?? '' }}" maxlength="100" placeholder="{{ __('search::search.placeholder') }}" aria-label="{{ __('search::search.placeholder') }}" required>
    <button type="submit" aria-label="{{ __('search::search.submit') }}">
        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>
    </button>
</form>
