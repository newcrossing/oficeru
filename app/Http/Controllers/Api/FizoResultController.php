<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\FizoResultMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;

class FizoResultController extends Controller
{
    private const ALLOWED_ORIGIN = 'https://fizo2023.oficeru.ru';

    /**
     * Принимает JSON с результатами сдачи нормативов (ФИЗО)
     * и отправляет их табличным письмом на указанный e-mail.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function send(Request $request)
    {
        if (!$this->isAllowedOrigin($request)) {
            Log::warning('Отклонён запрос отправки результатов ФИЗО с недопустимого источника', [
                'origin' => $request->headers->get('Origin'),
                'referer' => $request->headers->get('Referer'),
                'ip' => $request->ip(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Доступ запрещён',
            ], 403);
        }

        $payload = $this->payload($request);

        $validator = Validator::make($payload, [
            'email' => 'required|email|max:255',
        ]);

        if ($validator->fails()) {
            Log::notice('Ошибка отправки результатов ФИЗО', $validator->errors()->all());

            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $email = (string) $payload['email'];

        $data = [
            'date' => now()->format('d.m.Y'),
            'exercises' => $this->collectExercises($payload),
            'bl' => $this->clean($payload['bl'] ?? null),
            'oc' => $this->clean($payload['oc'] ?? null),
            'lv' => $this->clean($payload['lv'] ?? null),
        ];

        try {
            Mail::to($email)->queue(new FizoResultMail($data));
        } catch (\Throwable $e) {
            Log::error(sprintf('Не удалось отправить результаты ФИЗО на %s: %s', $email, $e->getMessage()));

            return response()->json([
                'success' => false,
                'message' => 'Не удалось отправить письмо',
            ], 500);
        }

        Log::info(sprintf('Поставлена в очередь отправка результатов ФИЗО на %s', $email));

        return response()->json(['success' => true]);
    }

    /**
     * Проверяет, что запрос пришёл с сайта https://fizo2023.oficeru.ru.
     * Браузер передаёт Origin (для AJAX) и/или Referer.
     *
     * @param Request $request
     * @return bool
     */
    private function isAllowedOrigin(Request $request): bool
    {
        $origin = $request->headers->get('Origin');

        if (is_string($origin) && trim($origin) !== '') {
            return $this->normalizeOrigin($origin) === self::ALLOWED_ORIGIN;
        }

        $referer = $request->headers->get('Referer');

        if (is_string($referer) && trim($referer) !== '') {
            return $this->normalizeOrigin($referer) === self::ALLOWED_ORIGIN;
        }

        return false;
    }

    /**
     * Приводит Origin или Referer к виду scheme://host[:port].
     *
     * @param string $url
     * @return string
     */
    private function normalizeOrigin(string $url): string
    {
        $parts = parse_url(trim($url));

        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return '';
        }

        $origin = strtolower($parts['scheme']) . '://' . strtolower($parts['host']);

        if (isset($parts['port'])) {
            $origin .= ':' . $parts['port'];
        }

        return $origin;
    }

    /**
     * Достаёт данные из переменной json_rez (массив или JSON-строка).
     * Если json_rez отсутствует — использует корневые поля запроса.
     *
     * @param Request $request
     * @return array
     */
    private function payload(Request $request): array
    {
        if ($request->exists('json_rez')) {
            $jsonRez = $request->input('json_rez');

            if (is_string($jsonRez)) {
                $jsonRez = json_decode($jsonRez, true);
            }

            return is_array($jsonRez) ? $jsonRez : [];
        }

        return $request->all();
    }

    /**
     * Собирает упражнения из полей upN / reN / blN.
     * Упражнения с пустым результатом пропускаются.
     *
     * @param array $payload
     * @return array
     */
    private function collectExercises(array $payload): array
    {
        $exercises = [];

        foreach ($payload as $key => $value) {
            if (preg_match('/^up(\d+)$/', (string) $key, $matches)) {
                $number = $matches[1];
                $result = $this->clean($payload['re' . $number] ?? null);

                if ($result === '') {
                    continue;
                }

                $exercises[(int) $number] = [
                    'name' => $this->clean($value),
                    'result' => $result,
                    'score' => $this->clean($payload['bl' . $number] ?? null),
                ];
            }
        }

        ksort($exercises);

        return array_values($exercises);
    }

    /**
     * Убирает лишние пробелы и переводы строк, чтобы значение не ломало таблицу Markdown.
     *
     * @param mixed $value
     * @return string
     */
    private function clean($value): string
    {
        if (!is_scalar($value)) {
            return '';
        }

        return trim((string) preg_replace('/\s+/u', ' ', (string) $value));
    }
}
