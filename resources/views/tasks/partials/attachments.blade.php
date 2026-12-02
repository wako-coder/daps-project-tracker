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
                        <a class="break-all" href="{{ route('attachments.show', [$organization, $attachment]) }}" download>{{ $attachment->original_name }}</a>
                        <p class="muted m-0 text-sm">
                            {{ \App\Support\Collaboration\AttachmentStore::readableSize($attachment->size_bytes) }}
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
    @endif
</section>
