<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\MediaCollections\Models\Media as BaseMedia;

class Media extends BaseMedia
{
    public function getOriginalUrlAttribute(): string
    {
        return route('media.download', ['media' => $this->id]);
    }

    public function getPreviewConversionUrlAttribute(): string
    {
        return route('media.preview', ['media' => $this->id]);
    }

    /**
     * Uploaded but not yet attached to a model. TemporaryUpload has no table,
     * so $this->model must not be resolved for these.
     */
    public function isTemporaryUpload(): bool
    {
        return !$this->model_type || $this->model_type === TemporaryUpload::class;
    }

    public function wasUploadedBy(?Model $actor): bool
    {
        return $actor !== null
            && $this->getCustomProperty('uploaded_by_type') === get_class($actor)
            && (string) $this->getCustomProperty('uploaded_by_id') === (string) $actor->getKey();
    }
}
