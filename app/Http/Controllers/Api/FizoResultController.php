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
    /**
     * Принимает JSON с результатами сдачи нормативов (ФИЗО)
     * и отправляет их табличным письмом на указанный e-mail.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function send(Request $request)
    {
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
            'exercises' => $this->collectExercises($payload),
            'bl' => $this->clean($payload['bl'] ?? null),
            'oc' => $this->clean($payload['oc'] ?? null),
            'lv' => $this->clean($payload['lv'] ?? null),
        ];

        try {
            Mail::to($email)->send(new FizoResultMail($data));
        } catch (\Throwable $e) {
            Log::error(sprintf('Не удалось отправить результаты ФИЗО на %s: %s', $email, $e->getMessage()));

            return response()->json([
                'success' => false,
                'message' => 'Не удалось отправить письмо',
            ], 500);
        }

        Log::info(sprintf('Отправлены результаты ФИЗО на %s', $email));

        return response()->json(['success' => true]);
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

                $exercises[(int) $number] = [
                    'name' => $this->clean($value),
                    'result' => $this->clean($payload['re' . $number] ?? null),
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
