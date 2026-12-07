<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use finfo;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Filesystem\LocalFilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ProfileAvatarTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAADElEQVQImWNgYGAAAAAEAAGjChXjAAAAAElFTkSuQmCC';

    private LocalFilesystemAdapter $publicDisk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->publicDisk = Storage::fake('public');
    }

    #[DataProvider('supportedImages')]
    public function test_supported_avatars_can_be_uploaded_and_are_shared_with_the_frontend(string $name, string $image): void
    {
        $user = User::factory()->create();
        $file = $this->upload($name, base64_decode($image));

        $this->actingAs($user)->post(route('profile.update'), [
            '_method' => 'PATCH',
            'name' => $user->name,
            'email' => $user->email,
            'avatar' => $file,
        ])->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));

        $path = 'avatars/'.$user->id.'/'.$file->hashName();
        $url = $this->publicDisk->url($path);

        $this->publicDisk->assertExists($path);
        $this->assertSame($url, $user->refresh()->avatar_url);
        $this->assertSame($path, $user->getRawOriginal('avatar_url'));
        $this->assertDatabaseHas('users', ['id' => $user->id, 'avatar_url' => $path]);
        $this->assertNotNull($user->email_verified_at);

        $this->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.avatar_url', $url)
            ->where('auth.user.avatar', $url));
    }

    /** @return array<string, array{string, string}> */
    public static function supportedImages(): array
    {
        return [
            'png' => ['avatar.png', self::PNG],
            'jpeg' => ['avatar.jpg', '/9j/4AAQSkZJRgABAQEAYABgAAD//gA+Q1JFQVRPUjogZ2QtanBlZyB2MS4wICh1c2luZyBJSkcgSlBFRyB2ODApLCBkZWZhdWx0IHF1YWxpdHkK/9sAQwAIBgYHBgUIBwcHCQkICgwUDQwLCwwZEhMPFB0aHx4dGhwcICQuJyAiLCMcHCg3KSwwMTQ0NB8nOT04MjwuMzQy/9sAQwEJCQkMCwwYDQ0YMiEcITIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIy/8AAEQgAAQABAwEiAAIRAQMRAf/EAB8AAAEFAQEBAQEBAAAAAAAAAAABAgMEBQYHCAkKC//EALUQAAIBAwMCBAMFBQQEAAABfQECAwAEEQUSITFBBhNRYQcicRQygZGhCCNCscEVUtHwJDNicoIJChYXGBkaJSYnKCkqNDU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6g4SFhoeIiYqSk5SVlpeYmZqio6Slpqeoqaqys7S1tre4ubrCw8TFxsfIycrS09TV1tfY2drh4uPk5ebn6Onq8fLz9PX29/j5+v/EAB8BAAMBAQEBAQEBAQEAAAAAAAABAgMEBQYHCAkKC//EALURAAIBAgQEAwQHBQQEAAECdwABAgMRBAUhMQYSQVEHYXETIjKBCBRCkaGxwQkjM1LwFWJy0QoWJDThJfEXGBkaJicoKSo1Njc4OTpDREVGR0hJSlNUVVZXWFlaY2RlZmdoaWpzdHV2d3h5eoKDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uLj5OXm5+jp6vLz9PX29/j5+v/aAAwDAQACEQMRAD8A+f6KKKAP/9k='],
            'webp' => ['avatar.webp', 'UklGRiQAAABXRUJQVlA4IBgAAAAwAQCdASoBAAEAAUAmJaQAA3AA/v02aAA='],
        ];
    }

    public function test_profiles_without_an_avatar_share_null_instead_of_a_broken_url(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('profile.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.avatar_url', null)
                ->where('auth.user.avatar', null));
    }

    public function test_replacing_an_avatar_removes_the_previous_file(): void
    {
        $user = User::factory()->create();
        $previousPath = $this->existingAvatar($user);
        $file = $this->image();

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'avatar' => $file,
        ])->assertSessionHasNoErrors();

        $this->publicDisk->assertMissing($previousPath);
        $this->publicDisk->assertExists('avatars/'.$user->id.'/'.$file->hashName());
        $this->assertCount(1, $this->publicDisk->allFiles());
    }

    #[DataProvider('storedAvatarFormats')]
    public function test_avatar_urls_use_the_current_public_url_for_relative_and_legacy_values(bool $legacy): void
    {
        $this->publicDisk = Storage::fake('public', ['url' => 'https://new-app.test/shop/storage']);
        $user = User::factory()->create();
        $path = $this->existingAvatar($user);
        $storedValue = $legacy ? 'https://old-app.test/old-shop/storage/'.$path : $path;
        $user->forceFill(['avatar_url' => $storedValue])->save();
        $url = 'https://new-app.test/shop/storage/'.$path;

        $this->actingAs($user)->get(route('profile.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.avatar_url', $url)
                ->where('auth.user.avatar', $url));

        $this->assertSame($storedValue, $user->refresh()->getRawOriginal('avatar_url'));
        $this->publicDisk->assertExists($path);
    }

    /** @return array<string, array{bool}> */
    public static function storedAvatarFormats(): array
    {
        return ['relative path' => [false], 'legacy absolute URL' => [true]];
    }

    public function test_replacing_a_legacy_avatar_after_the_app_url_changes_removes_the_old_file(): void
    {
        $this->publicDisk = Storage::fake('public', ['url' => 'https://new-app.test/storage']);
        $user = User::factory()->create();
        $previousPath = $this->existingAvatar($user);
        $user->forceFill(['avatar_url' => 'https://old-app.test/storage/'.$previousPath])->save();
        $file = $this->image();

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'avatar' => $file,
        ])->assertSessionHasNoErrors();

        $path = 'avatars/'.$user->id.'/'.$file->hashName();
        $this->publicDisk->assertMissing($previousPath);
        $this->publicDisk->assertExists($path);
        $this->assertSame($path, $user->refresh()->getRawOriginal('avatar_url'));
        $this->assertSame('https://new-app.test/storage/'.$path, $user->avatar_url);
        $this->assertCount(1, $this->publicDisk->allFiles());
    }

    public function test_replacing_an_avatar_does_not_follow_a_path_into_another_users_directory(): void
    {
        $other = User::factory()->create();
        $otherPath = $this->existingAvatar($other);
        $user = User::factory()->create();
        $user->forceFill(['avatar_url' => 'avatars/'.$user->id.'/../'.$other->id.'/previous.png'])->save();

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'avatar' => $this->image(),
        ])->assertSessionHasNoErrors();

        $this->publicDisk->assertExists($otherPath);
    }

    public function test_updating_profile_information_without_a_new_avatar_keeps_the_existing_file(): void
    {
        $user = User::factory()->create();
        $previousPath = $this->existingAvatar($user);
        $previousUrl = $user->avatar_url;

        foreach ([[], ['avatar' => null]] as $avatarInput) {
            $this->actingAs($user)->patch(route('profile.update'), [
                'name' => 'Updated Name',
                'email' => $user->email,
                ...$avatarInput,
            ])->assertSessionHasNoErrors();

            $this->assertSame($previousUrl, $user->refresh()->avatar_url);
            $this->publicDisk->assertExists($previousPath);
        }

        $this->assertCount(1, $this->publicDisk->allFiles());
    }

    #[DataProvider('unsupportedImages')]
    public function test_invalid_or_unsupported_images_leave_the_profile_and_old_avatar_unchanged(string $name, string $content): void
    {
        $user = User::factory()->create();
        $previousPath = $this->existingAvatar($user);
        $previousName = $user->name;
        $previousEmail = $user->email;
        $previousUrl = $user->avatar_url;

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => 'Should Not Save',
            'email' => 'should-not-save@example.com',
            'avatar' => $this->upload($name, $content),
        ])->assertSessionHasErrors('avatar');

        $this->assertSame($previousName, $user->refresh()->name);
        $this->assertSame($previousEmail, $user->email);
        $this->assertSame($previousUrl, $user->avatar_url);
        $this->publicDisk->assertExists($previousPath);
        $this->assertCount(1, $this->publicDisk->allFiles());
    }

    /** @return array<string, array{string, string}> */
    public static function unsupportedImages(): array
    {
        return [
            'text disguised as jpeg' => ['avatar.jpg', 'This is not an image.'],
            'svg' => ['avatar.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"><rect width="1" height="1"/></svg>'],
            'gif' => ['avatar.gif', base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7')],
        ];
    }

    public function test_avatars_larger_than_two_megabytes_are_rejected(): void
    {
        $user = User::factory()->create();
        $previousPath = $this->existingAvatar($user);
        $previousUrl = $user->avatar_url;

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'avatar' => $this->image()->size(2049),
        ])->assertSessionHasErrors('avatar');

        $this->assertSame($previousUrl, $user->refresh()->avatar_url);
        $this->publicDisk->assertExists($previousPath);
        $this->assertCount(1, $this->publicDisk->allFiles());
    }

    public function test_an_avatar_at_the_two_megabyte_limit_is_accepted(): void
    {
        $user = User::factory()->create();
        $file = $this->image()->size(2048);

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'avatar' => $file,
        ])->assertSessionHasNoErrors();

        $this->publicDisk->assertExists('avatars/'.$user->id.'/'.$file->hashName());
    }

    public function test_profile_validation_failure_does_not_store_the_new_avatar(): void
    {
        $user = User::factory()->create();
        $previousPath = $this->existingAvatar($user);
        $previousUrl = $user->avatar_url;

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => 'not-an-email',
            'avatar' => $this->image(),
        ])->assertSessionHasErrors('email');

        $this->assertSame($previousUrl, $user->refresh()->avatar_url);
        $this->assertNotNull($user->email_verified_at);
        $this->publicDisk->assertExists($previousPath);
        $this->assertCount(1, $this->publicDisk->allFiles());
    }

    public function test_a_storage_failure_does_not_change_the_profile_or_old_avatar(): void
    {
        $user = User::factory()->create();
        $previousPath = $this->existingAvatar($user);
        $previousUrl = $user->avatar_url;
        $previousName = $user->name;
        $failingDisk = Mockery::mock(FilesystemAdapter::class);
        $failingDisk->shouldReceive('putFileAs')->once()->andReturn(false);
        $failingDisk->shouldReceive('url')->with($previousPath)->andReturn($previousUrl);
        Storage::shouldReceive('disk')->with('public')->andReturn($failingDisk);

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => 'Should Not Save',
            'email' => $user->email,
            'avatar' => $this->image(),
        ])->assertSessionHasErrors('avatar');

        $this->assertSame($previousName, $user->refresh()->name);
        $this->assertSame($previousUrl, $user->avatar_url);
        $this->publicDisk->assertExists($previousPath);
        $this->assertCount(1, $this->publicDisk->allFiles());
    }

    public function test_a_database_failure_removes_the_new_upload_and_keeps_the_old_avatar(): void
    {
        $user = User::factory()->create();
        $previousPath = $this->existingAvatar($user);
        $previousUrl = $user->avatar_url;
        $previousName = $user->name;

        User::saving(function (User $profile): void {
            if ($profile->isDirty('avatar_url')) {
                throw new RuntimeException('Simulated profile save failure.');
            }
        });

        $this->withoutExceptionHandling();

        try {
            $this->actingAs($user)->patch(route('profile.update'), [
                'name' => 'Should Not Save',
                'email' => $user->email,
                'avatar' => $this->image(),
            ]);

            $this->fail('Expected the profile save to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated profile save failure.', $exception->getMessage());
        }

        $this->assertSame($previousName, $user->refresh()->name);
        $this->assertSame($previousUrl, $user->avatar_url);
        $this->publicDisk->assertExists($previousPath);
        $this->assertCount(1, $this->publicDisk->allFiles());
    }

    public function test_replacing_an_avatar_never_deletes_files_belonging_to_another_user(): void
    {
        $otherUser = User::factory()->create();
        $otherPath = $this->existingAvatar($otherUser);
        $user = User::factory()->create();
        $user->forceFill(['avatar_url' => $otherUser->avatar_url])->save();

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'avatar' => $this->image(),
        ])->assertSessionHasNoErrors();

        $this->publicDisk->assertExists($otherPath);
        $this->assertNotSame($otherUser->avatar_url, $user->refresh()->avatar_url);
    }

    public function test_guests_cannot_upload_avatars(): void
    {
        $this->patch(route('profile.update'), [
            'name' => 'Guest',
            'email' => 'guest@example.com',
            'avatar' => $this->image(),
        ])->assertRedirect(route('login'));

        $this->assertSame([], $this->publicDisk->allFiles());
    }

    #[DataProvider('lockedStatuses')]
    public function test_locked_accounts_cannot_change_their_avatar(string $status): void
    {
        $user = User::factory()->create();
        $previousPath = $this->existingAvatar($user);
        $previousUrl = $user->avatar_url;
        $user->forceFill(['status' => $status])->save();

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'avatar' => $this->image(),
        ])->assertForbidden();

        $this->assertSame($previousUrl, $user->refresh()->avatar_url);
        $this->publicDisk->assertExists($previousPath);
        $this->assertCount(1, $this->publicDisk->allFiles());
    }

    /** @return array<string, array{string}> */
    public static function lockedStatuses(): array
    {
        return [
            'inactive' => [User::STATUS_INACTIVE],
            'suspended' => [User::STATUS_SUSPENDED],
            'banned' => [User::STATUS_BANNED],
        ];
    }

    private function image(): File
    {
        return $this->upload('avatar.png', base64_decode(self::PNG));
    }

    private function upload(string $name, string $content): File
    {
        $mimeType = (new finfo(FILEINFO_MIME_TYPE))->buffer($content);

        if ($mimeType === false) {
            throw new RuntimeException('Unable to determine the MIME type of the test upload.');
        }

        return UploadedFile::fake()->createWithContent($name, $content)
            ->mimeType($mimeType);
    }

    private function existingAvatar(User $user): string
    {
        $path = 'avatars/'.$user->id.'/previous.png';
        $this->publicDisk->put($path, base64_decode(self::PNG));
        $user->forceFill(['avatar_url' => $path])->save();

        return $path;
    }
}
