<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Comment extends Model
{
    use HasFactory;
    use SoftDeletes;

    /**
     * Разрешённые теги в содержимом комментария
     */
    private const ALLOWED_TAGS = ['p', 'br', 'b', 'strong', 'i', 'em', 'u', 's', 'strike', 'sub', 'sup', 'ol', 'ul', 'li', 'blockquote', 'a'];

    protected $fillable = [
        'user_id',
        'content',
        'updated_at',
        'deleted_at'
    ];

    /**
     * Санитизация содержимого при чтении: убирает скрипты,
     * обработчики событий и опасные ссылки (защищает и старые записи)
     */
    public function getContentAttribute($value): string
    {
        return self::sanitizeContent((string) $value);
    }

    public static function sanitizeContent(string $html): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }

        // оставляем только разрешённые теги
        $html = strip_tags($html, '<' . implode('><', self::ALLOWED_TAGS) . '>');

        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new \DOMXPath($dom);

        // снимаем все атрибуты (onclick, style и т.п.)
        foreach ($xpath->query('//*') as $node) {
            /** @var \DOMElement $node */
            $isLink = $node->nodeName === 'a';
            $href = $isLink ? $node->getAttribute('href') : null;

            while ($node->attributes->length) {
                $node->removeAttribute($node->attributes->item(0)->name);
            }

            // у ссылок оставляем только безопасный href
            if ($isLink && $href !== '' && preg_match('~^(https?://|mailto:|#|/(?!/))~i', $href)) {
                $node->setAttribute('href', $href);
                $node->setAttribute('rel', 'nofollow noopener noreferrer');
            }
        }

        $wrapper = $dom->getElementsByTagName('div')->item(0);
        $result = '';
        if ($wrapper) {
            foreach ($wrapper->childNodes as $child) {
                $result .= $dom->saveHTML($child);
            }
        }

        return trim($result);
    }

    public function commentable()
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
