{{-- Fortify reports some results as codes ("password-updated"); the pages concerned show their own message. --}}
@if (session('status') && ! preg_match('/^[a-z]+(-[a-z]+)+$/', session('status')))
    <p class="notice notice-ok" role="status">
        {{ session('status') }}
        @if (session('invitation_link'))
            <br><code class="copyable">{{ session('invitation_link') }}</code>
        @endif
    </p>
@endif

@if ($errors->any())
    <div class="notice notice-error" role="alert">
        <ul>
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
