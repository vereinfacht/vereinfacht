<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Club;
use App\Models\Media;
use App\Models\TemporaryUpload;
use App\Http\Controllers\Controller;
use App\Http\Requests\UploadMediaRequest;
use LaravelJsonApi\Laravel\Http\Controllers\Actions\Store;
use LaravelJsonApi\Laravel\Http\Controllers\Actions\Update;
use LaravelJsonApi\Laravel\Http\Controllers\Actions\Destroy;
use LaravelJsonApi\Laravel\Http\Controllers\Actions\FetchOne;
use LaravelJsonApi\Laravel\Http\Controllers\Actions\FetchMany;
use LaravelJsonApi\Laravel\Http\Controllers\Actions\FetchRelated;
use LaravelJsonApi\Laravel\Http\Controllers\Actions\FetchRelationship;
use LaravelJsonApi\Laravel\Http\Controllers\Actions\AttachRelationship;
use LaravelJsonApi\Laravel\Http\Controllers\Actions\DetachRelationship;
use LaravelJsonApi\Laravel\Http\Controllers\Actions\UpdateRelationship;

class MediaController extends Controller
{

    use FetchMany;
    use FetchOne;
    use Store;
    use Update;
    use Destroy;
    use FetchRelated;
    use FetchRelationship;
    use UpdateRelationship;
    use AttachRelationship;
    use DetachRelationship;

    public function upload(UploadMediaRequest $request)
    {
        if (!$request->hasFile('file')) {
            return response()->json(['error' => 'No file attached'], 400);
        }

        // The acting club is always taken from the session; a client-supplied
        // clubId is only accepted when it matches.
        $clubId = getPermissionsTeamId();

        if (!$clubId || ($request->filled('clubId') && (int) $request->input('clubId') !== (int) $clubId)) {
            return response()->json([
                'error' => 'Unauthorized',
                'message' => 'You can only upload media for your own club.'
            ], 403);
        }

        $temporaryOwner = new TemporaryUpload();
        $temporaryOwner->id = 0;
        $temporaryOwner->exists = true;

        $actor = auth()->user();
        $file = $request->file('file');

        $media = $temporaryOwner
            ->addMediaFromRequest('file')
            // Keep the client's base name for display, but derive the extension
            // from the file content so it always matches what was validated.
            ->usingFileName(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME) . '.' . $file->guessExtension())
            ->withCustomProperties([
                'uploaded_by_type' => get_class($actor),
                'uploaded_by_id' => $actor->getKey(),
            ])
            ->withProperties(['club_id' => $clubId])
            ->toMediaCollection($request->input('collectionName'));

        return response()->json([
            'data' => [
                'type' => 'media',
                'id' => (string) $media->id,
            ],
        ], 201, ['Content-Type' => 'application/vnd.api+json']);
    }


    public function download(Media $media)
    {
        $this->authorizeMedia($media);

        return response()->file($media->getPath(), ['X-Content-Type-Options' => 'nosniff']);
    }

    public function preview(Media $media)
    {
        $this->authorizeMedia($media);

        return response()->file($media->getPath('preview'), ['X-Content-Type-Options' => 'nosniff']);
    }

    /**
     * Access requires both: the media belongs to the caller's club, and either
     * the attached model is viewable or it is the caller's own pending upload.
     */
    private function authorizeMedia(Media $media): void
    {
        $user = auth()->user();

        $belongsToCaller = $user instanceof Club
            ? $user->getKey() === $media->club_id
            : $media->club_id === getPermissionsTeamId();

        abort_unless($belongsToCaller, 403);

        if ($media->isTemporaryUpload()) {
            abort_unless($media->wasUploadedBy($user), 403);

            return;
        }

        abort_unless($user->can('view', $media->model), 403);
    }
}
