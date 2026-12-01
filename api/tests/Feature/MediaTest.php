<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Club;
use App\Models\User;
use App\Models\Media;
use App\Models\Receipt;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class MediaTest extends TestCase
{
    use DatabaseTransactions;

    public function test_user_cannot_upload_media_for_other_club(): void
    {
        $club = Club::factory()->create();
        $otherClub = Club::factory()->create();

        $user = User::factory()->create();
        setPermissionsTeamId($club);
        $user->assignRole('club admin');

        $file = UploadedFile::fake()->create('receipt.pdf', 100, 'application/pdf');

        $response = $this
            ->actingAs($user)
            ->postJson('/api/v1/upload/media', [
                'collectionName' => 'receipts',
                'clubId' => $otherClub->id,
                'file' => $file,
            ]);

        $response->assertForbidden();
    }

    public function test_user_can_upload_media_for_own_club(): void
    {
        $club = Club::factory()->create();

        $user = User::factory()->create();
        setPermissionsTeamId($club);
        $user->assignRole('club admin');

        $file = UploadedFile::fake()->create('receipt.pdf', 100, 'application/pdf');

        $response = $this
            ->actingAs($user)
            ->postJson('/api/v1/upload/media', [
                'collectionName' => 'receipts',
                'clubId' => $club->id,
                'file' => $file,
            ]);

        $response->assertCreated();
        $response->assertJsonStructure([
            'data' => [
                'type',
                'id',
            ],
        ]);
    }

    public function test_unauthenticated_user_cannot_upload_media(): void
    {
        $club = Club::factory()->create();
        $file = UploadedFile::fake()->create('receipt.pdf', 100, 'application/pdf');

        $response = $this->postJson('/api/v1/upload/media', [
            'collectionName' => 'receipts',
            'clubId' => $club->id,
            'file' => $file,
        ]);

        $response->assertUnauthorized();
    }

    public function test_user_can_download_media_for_own_club(): void
    {
        $club = Club::factory()->create();
        $user = User::factory()->create();
        setPermissionsTeamId($club);
        $user->assignRole('club admin');

        $receipt = Receipt::factory()->create(['club_id' => $club->id]);
        $media = $this->createMediaForReceipt($receipt, $club->id);

        $response = $this
            ->actingAs($user)
            ->get("/api/v1/media/{$media->id}/download");

        $response->assertOk();
        $this->assertNotEmpty($response->headers->get('content-type'));
    }

    public function test_user_cannot_download_media_for_other_club(): void
    {
        $club = Club::factory()->create();
        $otherClub = Club::factory()->create();
        $user = User::factory()->create();

        setPermissionsTeamId($club);
        $user->assignRole('club admin');

        $receipt = Receipt::factory()->create(['club_id' => $otherClub->id]);
        $media = $this->createMediaForReceipt($receipt, $otherClub->id);

        $response = $this
            ->actingAs($user)
            ->get("/api/v1/media/{$media->id}/download");

        $response->assertForbidden();
    }

    public function test_unauthenticated_user_cannot_download_media(): void
    {
        $club = Club::factory()->create();
        $receipt = Receipt::factory()->create(['club_id' => $club->id]);
        $media = $this->createMediaForReceipt($receipt, $club->id);

        $response = $this->getJson("/api/v1/media/{$media->id}/download");

        $response->assertUnauthorized();
    }

    public function test_user_can_preview_media_for_own_club(): void
    {
        $club = Club::factory()->create();
        $user = User::factory()->create();
        setPermissionsTeamId($club);
        $user->assignRole('club admin');

        $receipt = Receipt::factory()->create(['club_id' => $club->id]);
        $media = $this->createMediaForReceipt($receipt, $club->id, withPreview: true);

        $response = $this
            ->actingAs($user)
            ->get("/api/v1/media/{$media->id}/preview");

        $response->assertOk();
        $this->assertNotEmpty($response->headers->get('content-type'));
    }

    public function test_user_cannot_preview_media_for_other_club(): void
    {
        $club = Club::factory()->create();
        $otherClub = Club::factory()->create();
        $user = User::factory()->create();

        setPermissionsTeamId($club);
        $user->assignRole('club admin');

        $receipt = Receipt::factory()->create(['club_id' => $otherClub->id]);
        $media = $this->createMediaForReceipt($receipt, $otherClub->id, withPreview: true);

        $response = $this
            ->actingAs($user)
            ->get("/api/v1/media/{$media->id}/preview");

        $response->assertForbidden();
    }

    public function test_unauthenticated_user_cannot_preview_media(): void
    {
        $club = Club::factory()->create();
        $receipt = Receipt::factory()->create(['club_id' => $club->id]);
        $media = $this->createMediaForReceipt($receipt, $club->id, withPreview: true);

        $response = $this->getJson("/api/v1/media/{$media->id}/preview");

        $response->assertUnauthorized();
    }

    private function createMediaForReceipt(Receipt $receipt, int $clubId, bool $withPreview = false): Media
    {
        $media = Media::create([
            'model_type' => Receipt::class,
            'model_id' => $receipt->id,
            'club_id' => $clubId,
            'collection_name' => 'receipts',
            'name' => 'receipt',
            'file_name' => 'fake-receipt.pdf',
            'mime_type' => 'application/pdf',
            'disk' => 'private',
            'conversions_disk' => 'private',
            'size' => 100,
            'manipulations' => [],
            'custom_properties' => [],
            'generated_conversions' => $withPreview ? ['preview' => true] : [],
            'responsive_images' => [],
            'order_column' => 1,
            'uuid' => \Illuminate\Support\Str::uuid(),
        ]);

        Storage::disk('private')->put(
            "{$clubId}/receipts/{$media->id}/{$media->file_name}",
            'fake pdf content'
        );

        if ($withPreview) {
            $fileNameWithoutExtension = pathinfo($media->file_name, PATHINFO_FILENAME);
            Storage::disk('private')->put(
                "{$clubId}/receipts/{$media->id}/conversions/{$fileNameWithoutExtension}-preview.jpg",
                'fake preview content'
            );
        }

        return $media;
    }

    public function test_upload_records_uploader_and_club(): void
    {
        $club = Club::factory()->create();
        $user = User::factory()->create();
        setPermissionsTeamId($club);
        $user->assignRole('club admin');

        $file = UploadedFile::fake()->create('receipt.pdf', 100, 'application/pdf');

        $response = $this
            ->actingAs($user)
            ->postJson('/api/v1/upload/media', [
                'collectionName' => 'receipts',
                'clubId' => $club->id,
                'file' => $file,
            ]);

        $response->assertCreated();

        $media = Media::findOrFail($response->json('data.id'));
        $this->assertEquals($club->id, $media->club_id);
        $this->assertEquals(get_class($user), $media->custom_properties['uploaded_by_type']);
        $this->assertEquals($user->id, $media->custom_properties['uploaded_by_id']);
    }

    public function test_user_cannot_download_media_owned_by_other_club_even_if_attached_to_own_receipt(): void
    {
        $club = Club::factory()->create();
        $otherClub = Club::factory()->create();
        $user = User::factory()->create();

        setPermissionsTeamId($club);
        $user->assignRole('club admin');

        $receipt = Receipt::factory()->create(['club_id' => $club->id]);
        $media = $this->createMediaForReceipt($receipt, $otherClub->id);

        $response = $this
            ->actingAs($user)
            ->get("/api/v1/media/{$media->id}/download");

        $response->assertForbidden();
    }

    public function test_upload_rejects_files_larger_than_10_mb(): void
    {
        [$club, $user] = $this->clubAdmin();

        $file = UploadedFile::fake()->create('receipt.pdf', 10241, 'application/pdf');

        $this
            ->actingAs($user)
            ->postJson('/api/v1/upload/media', [
                'collectionName' => 'receipts',
                'clubId' => $club->id,
                'file' => $file,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    }

    public function test_upload_derives_file_extension_from_content(): void
    {
        [$club, $user] = $this->clubAdmin();

        // PNG content with a mismatching (but allowed) client extension.
        // A real file is needed: fake uploads report their mime type from the name.
        $path = tempnam(sys_get_temp_dir(), 'upload');
        file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
        $file = new UploadedFile($path, 'evil.jpg', null, null, true);

        $response = $this
            ->actingAs($user)
            ->postJson('/api/v1/upload/media', [
                'collectionName' => 'receipts',
                'clubId' => $club->id,
                'file' => $file,
            ]);

        $response->assertCreated();

        $media = Media::findOrFail($response->json('data.id'));
        $this->assertSame('evil.png', $media->file_name);
    }

    public function test_upload_is_rate_limited(): void
    {
        [$club, $user] = $this->clubAdmin();

        foreach (range(1, 30) as $_) {
            $this
                ->actingAs($user)
                ->postJson('/api/v1/upload/media', ['collectionName' => 'receipts'])
                ->assertUnprocessable();
        }

        $this
            ->actingAs($user)
            ->postJson('/api/v1/upload/media', ['collectionName' => 'receipts'])
            ->assertTooManyRequests();
    }

    public function test_download_sends_nosniff_header(): void
    {
        [$club, $user] = $this->clubAdmin();

        $receipt = Receipt::factory()->create(['club_id' => $club->id]);
        $media = $this->createMediaForReceipt($receipt, $club->id);

        $this
            ->actingAs($user)
            ->get("/api/v1/media/{$media->id}/download")
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_uploader_can_download_own_temporary_upload(): void
    {
        [$club, $user] = $this->clubAdmin();

        $media = $this->createTemporaryMedia($club->id, $user);

        $this
            ->actingAs($user)
            ->get("/api/v1/media/{$media->id}/download")
            ->assertOk();
    }

    public function test_other_user_cannot_download_temporary_upload(): void
    {
        [$club, $uploader] = $this->clubAdmin();

        $otherUser = User::factory()->create();
        $otherUser->assignRole('club admin');

        $media = $this->createTemporaryMedia($club->id, $uploader);

        $this
            ->actingAs($otherUser)
            ->get("/api/v1/media/{$media->id}/download")
            ->assertForbidden();
    }

    public function test_user_cannot_delete_media_without_permission_to_update_its_receipt(): void
    {
        $club = Club::factory()->create();
        setPermissionsTeamId($club);

        $user = User::factory()->create();
        $user->givePermissionTo('delete media');

        $receipt = Receipt::factory()->create(['club_id' => $club->id]);
        $media = $this->createMediaForReceipt($receipt, $club->id);

        $this
            ->actingAs($user)
            ->jsonApi()
            ->delete("/api/v1/media/{$media->id}")
            ->assertForbidden();

        $this->assertModelExists($media);
    }

    public function test_club_admin_can_delete_media_of_own_receipt(): void
    {
        [$club, $user] = $this->clubAdmin();

        $receipt = Receipt::factory()->create(['club_id' => $club->id]);
        $media = $this->createMediaForReceipt($receipt, $club->id);

        $this
            ->actingAs($user)
            ->jsonApi()
            ->delete("/api/v1/media/{$media->id}")
            ->assertNoContent();

        $this->assertModelMissing($media);
    }

    /**
     * @return array{0: Club, 1: User}
     */
    private function clubAdmin(): array
    {
        $club = Club::factory()->create();
        $user = User::factory()->create();
        setPermissionsTeamId($club);
        $user->assignRole('club admin');

        return [$club, $user];
    }

    private function createTemporaryMedia(int $clubId, User $uploader): Media
    {
        $media = Media::create([
            'model_type' => \App\Models\TemporaryUpload::class,
            'model_id' => 0,
            'club_id' => $clubId,
            'collection_name' => 'receipts',
            'name' => 'receipt',
            'file_name' => 'pending-receipt.pdf',
            'mime_type' => 'application/pdf',
            'disk' => 'private',
            'conversions_disk' => 'private',
            'size' => 100,
            'manipulations' => [],
            'custom_properties' => [
                'uploaded_by_type' => get_class($uploader),
                'uploaded_by_id' => $uploader->id,
            ],
            'generated_conversions' => [],
            'responsive_images' => [],
            'order_column' => 1,
            'uuid' => \Illuminate\Support\Str::uuid(),
        ]);

        Storage::disk('private')->put(
            "{$clubId}/receipts/{$media->id}/{$media->file_name}",
            'fake pdf content'
        );

        return $media;
    }
}
