<?php

namespace App\Support\Collaboration;

use App\Models\Attachment;
use App\Models\Expense;
use App\Models\Organization;
use App\Models\Task;
use App\Models\User;
use App\Support\Audit;
use App\Support\Billing\PlanLimits;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Keeps uploaded files on the attachments disk (config tracker.attachments_disk),
 * which is private: a file is only ever reached through a download route that
 * has checked the organization.
 */
final class AttachmentStore
{
    /** File types accepted, checked against the file's content (Laravel's "mimes" rule). */
    public const TYPES = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'csv', 'txt', 'zip'];

    public const MAX_KILOBYTES = 20 * 1024;

    /**
     * The validation rules for one uploaded file (add "required" or "nullable").
     * "mimes" looks at the file's content, not at the name the client gave it.
     *
     * @return list<string>
     */
    public static function rules(): array
    {
        return ['file', 'mimes:'.implode(',', self::TYPES), 'max:'.self::MAX_KILOBYTES];
    }

    /**
     * Save an already validated upload and its row together; the file is
     * removed again if the row fails. $task is what the file belongs to: a
     * task, or an expense (the file is then its receipt).
     */
    public static function put(Task|Expense $task, UploadedFile $file, User $uploader): Attachment
    {
        PlanLimits::for(Organization::findOrFail($task->organization_id))->ensureCanStore((int) $file->getSize());

        $disk = (string) config('tracker.attachments_disk');

        // The name on disk is ours alone: a random id plus the extension that
        // belongs to the detected type. The client's file name is never used.
        $path = Storage::disk($disk)->putFileAs(
            "org-{$task->organization_id}/".($task instanceof Expense ? 'expenses' : 'tasks')."/{$task->getKey()}",
            $file,
            Str::uuid().'.'.$file->extension(),
        );

        if (! is_string($path)) {
            throw new RuntimeException('The uploaded file could not be stored.');
        }

        try {
            return DB::transaction(function () use ($task, $file, $uploader, $disk, $path) {
                $attachment = $task->attachments()->create([
                    'organization_id' => $task->organization_id,
                    'project_id' => $task->project_id,
                    'uploaded_by' => $uploader->getKey(),
                    'disk' => $disk,
                    'path' => $path,
                    'original_name' => self::displayName($file->getClientOriginalName()),
                    'mime' => Str::limit((string) $file->getMimeType(), 100, ''),
                    'size_bytes' => (int) $file->getSize(),
                ]);

                Audit::record($task->organization_id, 'attachment.uploaded', $attachment, ['size_bytes' => $attachment->size_bytes], $attachment->original_name, $task->project_id);

                return $attachment;
            });
        } catch (Throwable $e) {
            Storage::disk($disk)->delete($path);

            throw $e;
        }
    }

    /** Where a link may point: the cloud file services people use. */
    public const LINK_HOSTS = [
        'drive.google.com' => 'Google Drive', 'docs.google.com' => 'Google Docs', 'onedrive.live.com' => 'OneDrive',
        '1drv.ms' => 'OneDrive', 'sharepoint.com' => 'SharePoint', 'dropbox.com' => 'Dropbox', 'www.dropbox.com' => 'Dropbox',
        'box.com' => 'Box', 'app.box.com' => 'Box',
    ];

    /** The service a link points to, or null if it is not one we accept. */
    public static function linkService(string $url): ?string
    {
        $parts = parse_url($url);
        if (($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $host = strtolower($parts['host']);
        foreach (self::LINK_HOSTS as $domain => $service) {
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                return $service;
            }
        }

        return null;
    }

    /** Attach a link to a file kept in a cloud service. Nothing is uploaded or counted against storage. */
    public static function link(Task $task, string $url, ?string $title, User $by): Attachment
    {
        return DB::transaction(function () use ($task, $url, $title, $by) {
            $attachment = $task->attachments()->create([
                'organization_id' => $task->organization_id,
                'project_id' => $task->project_id,
                'uploaded_by' => $by->getKey(),
                'disk' => 'link',
                'path' => null,
                'url' => $url,
                'original_name' => self::displayName(filled($title) ? $title : (self::linkService($url) ?? __('Link'))),
                'mime' => 'text/uri-list',
                'size_bytes' => 0,
            ]);

            Audit::record($task->organization_id, 'attachment.linked', $attachment, ['url' => $url], $attachment->original_name, $task->project_id);

            return $attachment;
        });
    }

    /** Delete the row and then its file. */
    public static function delete(Attachment $attachment): void
    {
        DB::transaction(function () use ($attachment) {
            $attachment->delete();

            Audit::record($attachment->organization_id, 'attachment.deleted', $attachment, [], $attachment->original_name, $attachment->project_id);
        });

        if ($attachment->path !== null) {
            self::disk($attachment)->delete($attachment->path);
        }
    }

    /**
     * Delete every receipt of an expense. The files go once the surrounding
     * transaction (the one that deletes the expense) has been committed.
     */
    public static function deleteAllOf(Expense $expense): void
    {
        $attachments = $expense->attachments()->get();

        DB::transaction(function () use ($attachments) {
            foreach ($attachments as $attachment) {
                $attachment->delete();

                Audit::record($attachment->organization_id, 'attachment.deleted', $attachment, [], $attachment->original_name, $attachment->project_id);
            }
        });

        DB::afterCommit(function () use ($attachments) {
            foreach ($attachments->whereNotNull('path') as $attachment) {
                self::disk($attachment)->delete($attachment->path);
            }
        });
    }

    /**
     * Send the file as a download, never as something the browser may show or
     * run on our own site.
     */
    public static function download(Attachment $attachment): Response
    {
        // A link leaves for the service that keeps the file.
        if ($attachment->url !== null) {
            return redirect()->away($attachment->url);
        }

        $disk = self::disk($attachment);
        $disposition = self::disposition($attachment);

        if (config("filesystems.disks.{$attachment->disk}.driver") === 's3') {
            return redirect()->away($disk->temporaryUrl($attachment->path, now()->addMinutes(5), [
                'ResponseContentDisposition' => $disposition,
                'ResponseContentType' => 'application/octet-stream',
            ]));
        }

        abort_unless($disk->exists($attachment->path), 404);

        return $disk->response($attachment->path, null, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => $disposition,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** A size as people read it: "340 KB", "1.2 MB". */
    public static function readableSize(int $bytes): string
    {
        return match (true) {
            $bytes >= 1024 ** 3 => round($bytes / 1024 ** 3, 1).' GB',
            $bytes >= 1024 ** 2 => round($bytes / 1024 ** 2, 1).' MB',
            $bytes >= 1024 => round($bytes / 1024).' KB',
            default => $bytes.' B',
        };
    }

    private static function disk(Attachment $attachment): Filesystem
    {
        return Storage::disk($attachment->disk);
    }

    /** The client's file name, for display only: no path, no control characters, at most 255 characters. */
    private static function displayName(string $name): string
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', '', basename(str_replace('\\', '/', $name))));

        return mb_substr($name === '' ? 'file' : $name, 0, 255);
    }

    /**
     * "attachment; filename=..." with the name the file was uploaded under:
     * a plain ASCII name for old browsers plus the real one, encoded.
     */
    private static function disposition(Attachment $attachment): string
    {
        $name = self::displayName($attachment->original_name);
        $ascii = trim((string) preg_replace('/[^A-Za-z0-9._ ()-]+/', '_', Str::ascii($name)), ' .');

        return HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name, $ascii === '' ? 'file' : $ascii);
    }
}
