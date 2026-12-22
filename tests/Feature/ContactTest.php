<?php

namespace Tests\Feature;

use App\Mail\ContactMail;
use App\Models\Activity;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesTestSchema;
use Tests\TestCase;

class ContactTest extends TestCase
{
    use CreatesTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTestSchema();
        Mail::fake();
        // в тестах не генерируем картинку капчи
        config(['captcha.disable' => true]);
    }

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Иван Иванов',
            'email' => 'ivan@example.test',
            'text' => 'Текст сообщения',
            'captcha' => '12345',
        ], $overrides);
    }

    public function testValidSubmissionQueuesMailAndLogsActivity(): void
    {
        $response = $this->post('/contact', $this->validPayload());

        $response->assertRedirect(route('contact.ok'));
        Mail::assertQueued(ContactMail::class, function (ContactMail $mail) {
            return $mail->hasTo(config('mail.contact_address'))
                && $mail->data['name'] === 'Иван Иванов'
                && $mail->data['email'] === 'ivan@example.test'
                && $mail->data['text'] === 'Текст сообщения';
        });

        $activity = Activity::first();
        $this->assertNotNull($activity);
        $this->assertStringContainsString('ivan@example.test', $activity->subject);
    }

    public function testTooLongTextIsRejected(): void
    {
        $response = $this->post('/contact', $this->validPayload([
            'text' => str_repeat('a', 5001),
        ]));

        $response->assertSessionHasErrors('text');
        Mail::assertNothingQueued();
    }

    public function testTooLongNameIsRejected(): void
    {
        $response = $this->post('/contact', $this->validPayload([
            'name' => str_repeat('a', 256),
        ]));

        $response->assertSessionHasErrors('name');
        Mail::assertNothingQueued();
    }

    public function testInvalidEmailIsRejected(): void
    {
        $response = $this->post('/contact', $this->validPayload([
            'email' => 'not-an-email',
        ]));

        $response->assertSessionHasErrors('email');
        Mail::assertNothingQueued();
    }

    public function testWrongCaptchaIsRejected(): void
    {
        config(['captcha.disable' => false]);

        $response = $this->post('/contact', $this->validPayload([
            'captcha' => 'wrong-value',
        ]));

        $response->assertSessionHasErrors('captcha');
        Mail::assertNothingQueued();
    }

    public function testEmailIsEscapedInActivityLog(): void
    {
        // quoted local part — валидный по RFC email с HTML внутри
        $email = '"<img src=x onerror=alert(1)>"@example.test';

        $response = $this->post('/contact', $this->validPayload(['email' => $email]));

        $response->assertSessionHasNoErrors();

        $activity = Activity::first();
        $this->assertNotNull($activity);
        $this->assertStringNotContainsString('<img', $activity->subject);
        $this->assertStringContainsString('&lt;img', $activity->subject);
    }
}
