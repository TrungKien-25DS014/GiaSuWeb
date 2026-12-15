<?php

namespace App\Services;

use App\Models\Post;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class CommunityPostService
{
    public function create(User $author, string $content, array $files): Post
    {
        $storedPaths = [];

        try {
            $post = DB::transaction(function () use ($author, $content, $files, &$storedPaths) {
                $post = Post::create([
                    'author_id' => $author->id,
                    'content' => $content,
                    'status' => 'pending',
                ]);

                $this->storeAttachments($post, $files, $storedPaths);

                return $post;
            });
        } catch (Throwable $exception) {
            $this->deleteStoredFiles($storedPaths);
            throw $exception;
        }

        return $post->load('attachments');
    }

    public function update(Post $post, User $author, string $content, array $files, array $removeIds): Post
    {
        abort_unless($post->author_id === $author->id, 403);

        $storedPaths = [];
        $removedPaths = [];

        try {
            DB::transaction(function () use ($post, $content, $files, $removeIds, &$storedPaths, &$removedPaths) {
                $post = Post::whereKey($post->id)->lockForUpdate()->firstOrFail();
                $attachmentsToRemove = $post->attachments()->whereIn('id', $removeIds)->get();
                abort_if($attachmentsToRemove->count() !== count(array_unique($removeIds)), 422, 'Tệp đính kèm không hợp lệ.');

                $removedPaths = $attachmentsToRemove->pluck('path')->all();
                $attachmentsToRemove->each->delete();

                $post->update([
                    'content' => $content,
                    'status' => 'pending',
                ]);

                $remaining = $post->attachments()->count();
                abort_if($remaining + count($files) > 10, 422, 'Mỗi bài đăng tối đa 10 tệp đính kèm.');
                $this->storeAttachments($post, $files, $storedPaths);
            });
        } catch (Throwable $exception) {
            $this->deleteStoredFiles($storedPaths);
            throw $exception;
        }

        $this->deleteStoredFiles($removedPaths);

        return $post->fresh('attachments');
    }

    public function delete(Post $post, User $author): void
    {
        abort_unless($post->author_id === $author->id, 403);

        $paths = $post->attachments()->pluck('path')->all();
        DB::transaction(fn () => $post->delete());
        $this->deleteStoredFiles($paths);
    }

    private function storeAttachments(Post $post, array $files, array &$storedPaths): void
    {
        foreach ($files as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }

            $path = $file->store('community/'.$post->id, 'local');
            if (! $path) {
                throw new \RuntimeException('Không thể lưu tệp đính kèm.');
            }

            $storedPaths[] = $path;
            $originalName = preg_replace('/[\x00-\x1F\x7F]/u', '', $file->getClientOriginalName()) ?? 'attachment';
            $post->attachments()->create([
                'path' => $path,
                'original_name' => Str::limit(basename(str_replace('\\', '/', $originalName)), 255, ''),
                'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                'size' => $file->getSize(),
            ]);
        }
    }

    private function deleteStoredFiles(array $paths): void
    {
        foreach (array_filter($paths) as $path) {
            if (! Storage::disk('local')->delete($path)) {
                Log::warning('Không xóa được tệp đính kèm bài cộng đồng.', ['path' => $path]);
            }
        }
    }
}
