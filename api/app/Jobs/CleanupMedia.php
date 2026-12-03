<?php

namespace App\Jobs;

use App\Models\Media;
use App\Models\TemporaryUpload;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class CleanupMedia implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        //
    }

    public function handle(): void
    {
        // Delete temporary uploads older than 24 hours
        Media::where('created_at', '<', now()->subDay())
            ->where('model_type', TemporaryUpload::class)
            ->each(function (Media $media) {
                $media->delete();
            });
    }
}
