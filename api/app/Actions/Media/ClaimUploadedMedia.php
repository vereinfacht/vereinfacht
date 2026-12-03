<?php

namespace App\Actions\Media;

use App\Models\Media;
use App\Models\TemporaryUpload;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LaravelJsonApi\Core\Document\Error;
use LaravelJsonApi\Core\Exceptions\JsonApiException;

/**
 * Attaches previously uploaded media to a model.
 *
 * A media item may only be claimed when it was uploaded by the acting user,
 * belongs to the acting club, and is either still unattached (a temporary
 * upload) or already attached to the same target model.
 */
class ClaimUploadedMedia
{
    /**
     * @param  array<int|string>  $mediaIds
     */
    public static function query(array $mediaIds, int $clubId, Model $actor, ?Model $target = null): Builder
    {
        return Media::query()
            ->whereIn('id', $mediaIds)
            ->where(function (Builder $query) use ($clubId, $actor, $target) {
                $query->where(function (Builder $query) use ($clubId, $actor) {
                    $query->where(fn(Builder $q) => $q
                        ->whereNull('model_type')
                        ->orWhere('model_type', TemporaryUpload::class))
                        ->where('club_id', $clubId)
                        ->where('custom_properties->uploaded_by_type', get_class($actor))
                        ->where('custom_properties->uploaded_by_id', $actor->getKey());
                });

                if ($target?->exists) {
                    $query->orWhere(fn(Builder $q) => $q
                        ->where('model_type', $target::class)
                        ->where('model_id', $target->getKey()));
                }
            });
    }

    /**
     * Attach the given media to $target, or fail the whole save if any of them is not claimable.
     *
     * @param  array<int|string>  $mediaIds
     */
    public static function execute(array $mediaIds, Model $target, ?int $clubId, ?Model $actor): void
    {
        $ids = collect($mediaIds)
            ->filter(fn($id) => filled($id))
            ->map(fn($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if (empty($ids)) {
            return;
        }

        if (!$clubId || !$actor) {
            throw self::invalidReference();
        }

        $claimableIds = self::query($ids, $clubId, $actor, $target)
            ->lockForUpdate()
            ->pluck('id')
            ->map(fn($id) => (int) $id)
            ->all();

        if (count($claimableIds) !== count($ids)) {
            throw self::invalidReference();
        }

        Media::whereIn('id', $claimableIds)->update([
            'model_type' => $target::class,
            'model_id' => $target->getKey(),
        ]);
    }

    public static function invalidReference(): JsonApiException
    {
        return new JsonApiException(Error::fromArray([
            'status' => 422,
            'detail' => 'One or more media references are invalid.',
        ]));
    }
}
