<?php

namespace App\Http\Controllers;

use App\Helpers\Activity;
use App\Models\Content;
use App\Models\Document;
use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class CommentController extends Controller
{
    /**
     * Модели, к которым разрешено оставлять комментарии
     */
    private const ALLOWED_COMMENTABLES = [
        'Document' => Document::class,
        'Post' => Post::class,
        'Content' => Content::class,
    ];

    public function store(Request $request)
    {
        $request->validate([
            'commentable_type' => 'required|string',
            'commentable_id' => 'required|integer',
            'content' => 'required|string|max:10000',
        ]);

        $type = $request->input('commentable_type');
        if (!isset(self::ALLOWED_COMMENTABLES[$type])) {
            abort(404, 'Model not found');
        }

        $class = self::ALLOWED_COMMENTABLES[$type];
        $model = $class::find($request->input('commentable_id'));
        if (!$model) {
            abort(404, 'Model not found');
        }

        $comment = $model->comments()->create([
            'user_id' => auth()->id(),
            'content' => $request->input('content'),
        ]);

        $redirect = $this->getSafeReferer($request) . '#comment' . $comment->id;

        Activity::add("Комментарий: <a target='_blank' href='" . e($redirect) . "'>ссылка</a>", Activity::SUCCESS);
        Log::info('Комментарий: ' . $redirect);

        return redirect($redirect);
    }

    /**
     * Возвращает Referer только если он ведёт на наш же сайт,
     * иначе откатываемся на главную
     */
    private function getSafeReferer(Request $request): string
    {
        $referer = $request->headers->get('referer');

        if (is_string($referer) && $referer !== '') {
            $host = parse_url($referer, PHP_URL_HOST);

            if ($host !== null) {
                // абсолютный URL: домен должен совпадать с нашим
                if (strtolower($host) === strtolower($request->getHost())) {
                    return $referer;
                }
            } elseif (strpos($referer, '/') === 0 && strpos($referer, '//') !== 0) {
                // относительный путь
                return $referer;
            }
        }

        return url('/');
    }
}
