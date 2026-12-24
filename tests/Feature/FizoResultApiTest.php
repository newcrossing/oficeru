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

    private function postFromCalculator(array $data)
    {
        return $this->withHeader('Origin', 'https://fizo2023.oficeru.ru')
            ->postJson('/api/v1/fizo', $data);
    }

    public function testJsonRequestSendsMarkdownTableMail(): void
    {
        Mail::fake();

        $response = $this->postFromCalculator(['json_rez' => $this->payload()]);

        $response->assertOk()->assertJson(['success' => true]);

        Mail::assertQueued(FizoResultMail::class, function (FizoResultMail $mail) {
            return $mail->hasTo('newcrossing@gmail.com')
                && count($mail->data['exercises']) === 3
                && $mail->data['exercises'][0]['name'] === 'Упр. № 17 (Бег на 60 м)'
                && $mail->data['exercises'][0]['result'] === '3'
                && $mail->data['exercises'][0]['score'] === '100'
                && $mail->data['exercises'][2]['name'] === 'Упр. № 23 (Бег на 400 м)'
                && !in_array('Оценка за упражнение на ловкость (5,4,3,2)', array_column($mail->data['exercises'], 'name'), true)
                && $mail->data['bl'] === '244'
                && $mail->data['oc'] === '5'
                && $mail->data['lv'] === 'высший уровень'
                && preg_match('/^\d{2}\.\d{2}\.\d{4}$/', $mail->data['date']) === 1;
        });
    }

    public function testJsonStringInJsonRezIsAccepted(): void
    {
        Mail::fake();

        $response = $this->postFromCalculator([
            'json_rez' => json_encode($this->payload(), JSON_UNESCAPED_UNICODE),
        ]);

        $response->assertOk()->assertJson(['success' => true]);

        Mail::assertQueued(FizoResultMail::class, function (FizoResultMail $mail) {
            return $mail->hasTo('newcrossing@gmail.com')
                && count($mail->data['exercises']) === 3
                && $mail->data['bl'] === '244';
        });
    }

    public function testInvalidJsonRezIsRejected(): void
    {
        Mail::fake();

        $response = $this->postFromCalculator(['json_rez' => 'not json']);

        $response->assertStatus(422)->assertJson(['success' => false]);
        Mail::assertNothingQueued();
    }

    public function testRequestFromForeignOriginIsRejected(): void
    {
        Mail::fake();

        $response = $this->withHeader('Origin', 'https://evil.example')
            ->postJson('/api/v1/fizo', ['json_rez' => $this->payload()]);

        $response->assertStatus(403)->assertJson(['success' => false]);
        Mail::assertNothingQueued();
    }

    public function testRequestWithoutOriginAndRefererIsRejected(): void
    {
        Mail::fake();

        $response = $this->postJson('/api/v1/fizo', ['json_rez' => $this->payload()]);

        $response->assertStatus(403)->assertJson(['success' => false]);
        Mail::assertNothingQueued();
    }

    public function testRequestWithAllowedRefererIsAccepted(): void
    {
        Mail::fake();

        $response = $this->withHeader('Referer', 'https://fizo2023.oficeru.ru/index.php?foo=bar')
            ->postJson('/api/v1/fizo', ['json_rez' => $this->payload()]);

        $response->assertOk()->assertJson(['success' => true]);
        Mail::assertQueued(FizoResultMail::class);
    }

    public function testRequestWithInsecureRefererIsRejected(): void
    {
        Mail::fake();

        $response = $this->withHeader('Referer', 'http://fizo2023.oficeru.ru/')
            ->postJson('/api/v1/fizo', ['json_rez' => $this->payload()]);

        $response->assertStatus(403)->assertJson(['success' => false]);
        Mail::assertNothingQueued();
    }

    public function testMailableRendersMarkdownTable(): void
    {
        $data = [
            'date' => '24.12.2026',
            'exercises' => [
                ['name' => 'Упр. № 17 (Бег на 60 м)', 'result' => '3', 'score' => '100'],
                ['name' => 'Упр. № 51 (Полоса препятствий)', 'result' => '1', 'score' => '0'],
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
        $this->assertStringContainsString('24.12.2026', $html);

        $tableStart = strpos($html, 'class="table"');
        $this->assertNotFalse($tableStart);
        $tableHtml = substr($html, $tableStart, strpos($html, '</table>', $tableStart) - $tableStart + 8);

        $this->assertStringNotContainsString('Оценка', $tableHtml);
        $this->assertStringNotContainsString('Уровень', $tableHtml);
        $this->assertStringContainsString('Оценка: 5', preg_replace('/\s+/', ' ', strip_tags($html)));
        $this->assertStringContainsString('Уровень: высший уровень', preg_replace('/\s+/', ' ', strip_tags($html)));
        $this->assertStringContainsString('font-size: 20px', $html);
        $this->assertMatchesRegularExpression('/class="header".*?https:\/\/fizo2023\.oficeru\.ru.*?Физо\.Офицеру\.ру/s', $html);
    }

    public function testInvalidEmailIsRejected(): void
    {
        Mail::fake();

        $response = $this->postFromCalculator([
            'json_rez' => $this->payload(['email' => 'not-an-email']),
        ]);

        $response->assertStatus(422)->assertJson(['success' => false]);
        Mail::assertNothingQueued();
    }

    public function testCorsPreflightAllowsFizoCalculatorOrigin(): void
    {
        $response = $this->withHeaders([
            'Origin' => 'https://fizo2023.oficeru.ru',
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'content-type',
        ])->options('/api/v1/fizo');

        $response->assertHeader('Access-Control-Allow-Origin', '*');
    }

    public function testExerciseValuesAreEscaped(): void
    {
        $data = [
            'date' => '24.12.2026',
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
