{{--
    The comments on a task. Included by the task page.
    Expects: $organization, $project, $task, $role. Loads the comments itself.
--}}
@php
    $viewer = auth()->user();
    $role ??= $viewer->roleIn($organization);
    $errors ??= new \Illuminate\Support\ViewErrorBag;
    $comments = $task->comments()->with('author')->get();
    $mentions = \App\Support\Collaboration\Mentions::for($organization);
    $canWrite = (bool) $role?->canWrite();
    $canManage = (bool) $role?->canManage();
@endphp

<section class="card" id="comments">
    <h2>{{ __('Comments') }}</h2>

    @if ($comments->isEmpty())
        <p class="empty">{{ __('No comments yet.') }}</p>
    @else
        <ol class="m-0 flex list-none flex-col gap-4 p-0">
            @foreach ($comments as $comment)
                @php
                    $isAuthor = $comment->user_id === $viewer->id;
                    $canEdit = $canWrite && $isAuthor;
                    $canDelete = $canWrite && ($isAuthor || $canManage);
                    $editErrors = $errors->getBag('comment_'.$comment->id);
                @endphp
                <li id="comment-{{ $comment->id }}" class="border-b border-line pb-4 last:border-b-0 last:pb-0"
                    @if ($canEdit) x-data="{ editing: @js($editErrors->any()) }" @endif>
                    <p class="m-0 flex flex-wrap items-baseline gap-x-2 text-sm">
                        <strong>{{ $comment->author?->name ?? __('Deleted user') }}</strong>
                        <time class="muted" datetime="{{ $comment->created_at->toIso8601String() }}">{{ \App\Support\Dates::format($comment->created_at->timezone($viewer->timezone), time: true) }}</time>
                        @if ($comment->edited_at)
                            <span class="muted" title="{{ \App\Support\Dates::format($comment->edited_at->timezone($viewer->timezone), time: true) }}">({{ __('edited') }})</span>
                        @endif
                    </p>

                    <div class="mt-1 break-words" @if ($canEdit) x-show="! editing" @endif>{{ $mentions->html($comment->body) }}</div>

                    @if ($canEdit)
                        <form method="POST" action="{{ route('comments.update', [$organization, $project, $task, $comment]) }}"
                              class="stack mt-2" x-show="editing" x-cloak>
                            @csrf
                            @method('PUT')
                            <label>
                                {{ __('Edit comment') }}
                                <textarea name="body" rows="3" maxlength="5000" required
                                          @if ($editErrors->has('body')) aria-invalid="true" aria-describedby="comment-{{ $comment->id }}-error" @endif>{{ $editErrors->any() ? old('body', $comment->body) : $comment->body }}</textarea>
                                @if ($editErrors->has('body'))
                                    <small id="comment-{{ $comment->id }}-error" class="danger">{{ $editErrors->first('body') }}</small>
                                @endif
                            </label>
                            <div class="actions">
                                <button type="submit" class="button">{{ __('Save') }}</button>
                                <button type="button" class="link-button" x-on:click="editing = false">{{ __('Cancel') }}</button>
                            </div>
                        </form>
                    @endif

                    @if ($canEdit || $canDelete)
                        <div class="actions mt-2 text-sm" @if ($canEdit) x-show="! editing" @endif>
                            @if ($canEdit)
                                <button type="button" class="link-button" x-on:click="editing = true; $nextTick(() => $root.querySelector('textarea').focus())">{{ __('Edit') }}</button>
                            @endif
                            @if ($canDelete)
                                <form method="POST" action="{{ route('comments.destroy', [$organization, $project, $task, $comment]) }}"
                                      onsubmit="return confirm(@js(__('Delete this comment?')))">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="link-button danger">{{ __('Delete') }}</button>
                                </form>
                            @endif
                        </div>
                    @endif
                </li>
            @endforeach
        </ol>
    @endif

    @if ($canWrite)
        <form method="POST" action="{{ route('comments.store', [$organization, $project, $task]) }}" class="stack mt-4">
            @csrf
            <label>
                <span>{{ __('Add a comment') }} <span class="muted">{{ __('Type @ and a name to mention a member.') }}</span></span>
                <textarea name="body" id="comment-body" rows="3" maxlength="5000" required
                          @error('body') aria-invalid="true" aria-describedby="comment-body-error" @enderror>{{ old('body') }}</textarea>
                @error('body')
                    <small id="comment-body-error" class="danger">{{ $message }}</small>
                @enderror
            </label>
            <div class="actions">
                <button type="submit" class="button">{{ __('Comment') }}</button>
            </div>
        </form>
    @endif
</section>
