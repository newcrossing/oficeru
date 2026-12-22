<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Tests\Concerns\CreatesTestSchema;
use Tests\TestCase;

class CkeditorUploadTest extends TestCase
{
    use CreatesTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTestSchema();
    }

    public function testGuestCannotUpload(): void
    {
        $response = $this->post('/ckeditor/upload', [
            'upload' => UploadedFile::fake()->image('photo.jpg'),
        ]);

        $response->assertStatus(403);
    }

    public function testRegularUserCannotUpload(): void
    {
        $user = $this->createUser();
        $this->assignRole($user, 'user');

        $response = $this->actingAs($user)->post('/ckeditor/upload', [
            'upload' => UploadedFile::fake()->image('photo.jpg'),
        ]);

        $response->assertStatus(403);
    }

    public function testAdminCanUploadImage(): void
    {
        $admin = $this->createUser();
        $this->assignRole($admin, 'admin');

        $response = $this->actingAs($admin)->post('/ckeditor/upload', [
            'upload' => UploadedFile::fake()->image('photo.jpg', 10, 10),
            'CKEditorFuncNum' => 1,
        ]);

        $response->assertOk();
        $response->assertSee('callFunction(1,', false);

        // json_encode экранирует слэши, поэтому разэкранируем перед разбором
        $content = stripslashes($response->getContent());
        $this->assertSame(1, preg_match('~/images/([A-Za-z0-9]{40}\.[a-z]+)~', $content, $matches));

        $path = public_path('images/' . $matches[1]);
        $this->assertFileExists($path);

        @unlink($path);
    }

    public function testAdminCannotUploadPhpFile(): void
    {
        $admin = $this->createUser();
        $this->assignRole($admin, 'admin');

        $before = glob(public_path('images/*.php')) ?: [];

        $response = $this->actingAs($admin)->post('/ckeditor/upload', [
            'upload' => UploadedFile::fake()->create('shell.php', 10, 'text/x-php'),
            'CKEditorFuncNum' => 1,
        ]);

        $response->assertStatus(302);
        $response->assertSessionHasErrors('upload');

        $after = glob(public_path('images/*.php')) ?: [];
        $this->assertSame($before, $after);
    }
}
