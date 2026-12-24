<?php

namespace Tests\Feature;

use App\Mail\FizoResultMail;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class FizoResultApiTest extends TestCase
{
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'up1' => 'Упр. № 17 (Бег на 60 м)',
            're1' => '3',
            'bl1' => '100',
            'up2' => 'Упр. № 1 (Сгибание и разгибание рук в упоре лежа)',
            're2' => '22',
            'bl2' => '44',
            'up3' => 'Упр. № 23 (Бег на 400 м)',
            're3' => '1',
            'bl3' => '100',
            'up4' => "Упр. № 51 (Общее контрольное упражнение на специальной полосе\n препятствий для военнослужащих)\n ",
            're4' => '',
            'bl4' => '0',
            'up5' => 'Оценка за упражнение на ловкость (5,4,3,2)',
            're5' => '',
            'bl5' => '0',
            'bl' => '244',
            'oc' => '5',
            'lv' => 'высший уровень',
            'email' => 'newcrossing@gmail.com',
        ], $overrides);
    }

    public function testJsonRequestSendsMarkdownTableMail(): void
    {
        Mail::fake();

        $response = $this->postJson('/api/v1/fizo', ['json_rez' => $this->payload()]);

        $response->assertOk()->assertJson(['success' => true]);

        Mail::assertSent(FizoResultMail::class, function (FizoResultMail $mail) {
            return $mail->hasTo('newcrossing@gmail.com')
                && count($mail->data['exercises']) === 5
                && $mail->data['exercises'][0]['name'] === 'Упр. № 17 (Бег на 60 м)'
                && $mail->data['exercises'][0]['result'] === '3'
                && $mail->data['exercises'][0]['score'] === '100'
                && $mail->data['exercises'][3]['name'] === 'Упр. № 51 (Общее контрольное упражнение на специальной полосе препятствий для военнослужащих)'
                && $mail->data['bl'] === '244'
                && $mail->data['oc'] === '5'
                && $mail->data['lv'] === 'высший уровень';
        });
    }

    public function testJsonStringInJsonRezIsAccepted(): void
    {
        Mail::fake();

        $response = $this->postJson('/api/v1/fizo', [
            'json_rez' => json_encode($this->payload(), JSON_UNESCAPED_UNICODE),
        ]);

        $response->assertOk()->assertJson(['success' => true]);

        Mail::assertSent(FizoResultMail::class, function (FizoResultMail $mail) {
            return $mail->hasTo('newcrossing@gmail.com')
                && count($mail->data['exercises']) === 5
                && $mail->data['bl'] === '244';
        });
    }

    public function testInvalidJsonRezIsRejected(): void
    {
        Mail::fake();

        $response = $this->postJson('/api/v1/fizo', ['json_rez' => 'not json']);

        $response->assertStatus(422)->assertJson(['success' => false]);
        Mail::assertNothingSent();
    }

    public function testMailableRendersMarkdownTable(): void
    {
        $data = [
            'exercises' => [
                ['name' => 'Упр. № 17 (Бег на 60 м)', 'result' => '3', 'score' => '100'],
                ['name' => 'Упр. № 51 (Полоса препятствий)', 'result' => '', 'score' => '0'],
            ],
            'bl' => '244',
            'oc' => '5',
            'lv' => 'высший уровень',
        ];

        $html = (new FizoResultMail($data))->render();

        $this->assertStringContainsString('<table', $html);
        $this->assertStringContainsString('Бег на 60 м', $html);
        $this->assertStringContainsString('244', $html);
        $this->assertStringContainsString('высший уровень', $html);
    }

    public function testInvalidEmailIsRejected(): void
    {
        Mail::fake();

        $response = $this->postJson('/api/v1/fizo', [
            'json_rez' => $this->payload(['email' => 'not-an-email']),
        ]);

        $response->assertStatus(422)->assertJson(['success' => false]);
        Mail::assertNothingSent();
    }

    public function testExerciseValuesAreEscaped(): void
    {
        $data = [
            'exercises' => [
                ['name' => '<script>alert(1)</script>', 'result' => '1', 'score' => '1'],
            ],
            'bl' => '1',
            'oc' => '5',
            'lv' => 'высший уровень',
        ];

        $html = (new FizoResultMail($data))->render();

        $this->assertStringNotContainsString('<script>', $html);
    }
}
