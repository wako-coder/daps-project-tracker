{{--
    The files attached to a task. Included by the task page.
    Expects: $organization, $project, $task, $role. Loads the files itself.
--}}
@php
    $viewer = auth()->user();
    $role ??= $viewer->roleIn($organization);
    $errors ??= new \Illuminate\Support\ViewErrorBag;
    $attachments = $task->attachments()->with('uploader')->get();
    $canWrite = (bool) $role?->canWrite();
    $canManage = (bool) $role?->canManage();
@endphp

<section class="card" id="files">
    <h2>{{ __('Files') }}</h2>

    @if ($attachments->isEmpty())
        <p class="empty">{{ __('No files attached yet.') }}</p>
    @else
        <ul class="m-0 flex list-none flex-col gap-3 p-0">
            @foreach ($attachments as $attachment)
                <li class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 border-b border-line pb-3 last:border-b-0 last:pb-0">
                    <div class="min-w-0">
                        @if ($attachment->url)
                            <a class="break-all" href="{{ $attachment->url }}" target="_blank" rel="noopener noreferrer">{{ $attachment->original_name }} ↗</a>
                        @else
                            <a class="break-all" href="{{ route('attachments.show', [$organization, $attachment]) }}" download>{{ $attachment->original_name }}</a>
                        @endif
                        <p class="muted m-0 text-sm">
                            {{ $attachment->url ? __('Link to :service', ['service' => \App\Support\Collaboration\AttachmentStore::linkService($attachment->url) ?? __('a file')]) : \App\Support\Collaboration\AttachmentStore::readableSize($attachment->size_bytes) }}
                            &middot; {{ $attachment->uploader?->name ?? __('Deleted user') }}
                            &middot; <time datetime="{{ $attachment->created_at->toIso8601String() }}">{{ \App\Support\Dates::format($attachment->created_at->timezone($viewer->timezone), time: true) }}</time>
                        </p>
                    </div>

                    @if ($canWrite && ($canManage || $attachment->uploaded_by === $viewer->id))
                        <form method="POST" action="{{ route('attachments.destroy', [$organization, $attachment]) }}"
                              onsubmit="return confirm(@js(__('Delete this file?')))">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="link-button danger">{{ __('Delete') }}</button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @if ($canWrite)
        <form method="POST" action="{{ route('attachments.store', [$organization, $project, $task]) }}"
              enctype="multipart/form-data" class="inline-form mt-4">
            @csrf
            <label>
                <span>{{ __('Upload a file') }} <span class="muted">{{ __('Images, PDF, Office documents, CSV, text or ZIP, up to 20 MB.') }}</span></span>
                <input type="file" name="file" id="attachment-file" required
                       accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.csv,.txt,.zip"
                       @error('file') aria-invalid="true" aria-describedby="attachment-file-error" @enderror>
                @error('file')
                    <small id="attachment-file-error" class="danger">{{ $message }}</small>
                @enderror
            </label>
            <button type="submit" class="button">{{ __('Upload') }}</button>
        </form>

        <details class="mt-3" @if ($errors->has('url')) open @endif>
            <summary>{{ __('Or add a link to a file in Google Drive, OneDrive, Dropbox or Box') }}</summary>
            <form method="POST" action="{{ route('attachments.link', [$organization, $project, $task]) }}" class="inline-form mt-2">
                @csrf
                <label>{{ __('Share link') }} <input type="url" name="url" required maxlength="2000" placeholder="https://drive.google.com/…" value="{{ old('url') }}"></label>
                <label><span>{{ __('Name') }} <span class="muted">{{ __('(optional)') }}</span></span> <input type="text" name="title" maxlength="200" value="{{ old('title') }}"></label>
                <button type="submit" class="button button-quiet">{{ __('Add link') }}</button>
            </form>
        </details>
    @endif
</section>
