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
        $validator = Validator::make($request->all(), [
            'email' => 'required|email|max:255',
        ]);

        if ($validator->fails()) {
            Log::notice('Ошибка отправки результатов ФИЗО', $validator->errors()->all());

            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $email = (string) $request->input('email');

        $data = [
            'exercises' => $this->collectExercises($request),
            'bl' => $this->clean($request->input('bl')),
            'oc' => $this->clean($request->input('oc')),
            'lv' => $this->clean($request->input('lv')),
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
     * Собирает упражнения из полей upN / reN / blN.
     *
     * @param Request $request
     * @return array
     */
    private function collectExercises(Request $request): array
    {
        $exercises = [];

        foreach ($request->all() as $key => $value) {
            if (preg_match('/^up(\d+)$/', (string) $key, $matches)) {
                $number = $matches[1];

                $exercises[(int) $number] = [
                    'name' => $this->clean($value),
                    'result' => $this->clean($request->input('re' . $number)),
                    'score' => $this->clean($request->input('bl' . $number)),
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
