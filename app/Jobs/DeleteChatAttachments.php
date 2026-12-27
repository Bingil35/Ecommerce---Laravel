<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class DeleteChatAttachments implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $backoff = 60;

    /** @param list<string> $paths */
    public function __construct(public array $paths) {}

    public function handle(): void
    {
        $disk = Storage::disk('local');
        foreach ($this->paths as $path) {
            if (! preg_match('#^chat/[a-zA-Z0-9]+\.[a-zA-Z0-9]+$#D', $path)) {
                throw new RuntimeException('Invalid chat attachment path.');
            }
            if (! $disk->delete($path) && $disk->exists($path)) {
                throw new RuntimeException('Unable to delete chat attachment.');
            }
        }
    }
}
