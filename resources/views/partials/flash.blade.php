@if (session('status'))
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
