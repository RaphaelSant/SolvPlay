<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesEvents;
use Tests\TestCase;

class ProfilePhotoTest extends TestCase
{
    use MakesEvents, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        Storage::fake('public');
    }

    private function send(User $u, array $extra)
    {
        return $this->actingAs($u)->from(route('profile.edit'))
            ->patch(route('profile.update'), array_merge(['name' => $u->name, 'email' => $u->email], $extra));
    }

    public function test_phone_sized_photo_is_accepted(): void
    {
        $u = User::factory()->create();
        $photo = UploadedFile::fake()->image('IMG_0001.jpg', 4032, 3024)->size(3000);

        $this->send($u, ['avatar' => $photo])->assertSessionHasNoErrors();
        $this->assertNotNull($u->fresh()->avatar_path);
        Storage::disk('public')->assertExists($u->fresh()->avatar_path);
    }

    public function test_too_big_photo_shows_portuguese_message(): void
    {
        $u = User::factory()->create();
        $photo = UploadedFile::fake()->image('enorme.jpg', 800, 600)->size(9000);

        $this->send($u, ['avatar' => $photo])->assertSessionHasErrors(['avatar' => 'A foto é muito grande (máximo de 8 MB).']);
    }

    public function test_validation_messages_are_translated(): void
    {
        $u = User::factory()->create();
        $this->send($u, ['name' => ''])->assertSessionHasErrors(['name' => 'O campo nome é obrigatório.']);
    }
}
