<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Document;
use Tests\Concerns\CreatesTestSchema;
use Tests\TestCase;

class CommentTest extends TestCase
{
    use CreatesTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTestSchema();
    }

    private function validPayload(Document $doc, string $content = 'Хороший документ'): array
    {
        return [
            'commentable_type' => 'Document',
            'commentable_id' => $doc->id,
            'content' => $content,
        ];
    }

    public function testGuestCannotStoreComment(): void
    {
        $doc = Document::create(['name' => 'Тестовый документ']);

        $response = $this->post('/comments/store', $this->validPayload($doc));

        $response->assertRedirect('/login');
        $this->assertSame(0, Comment::count());
    }

    public function testUserCanStoreComment(): void
    {
        $user = $this->createUser();
        $doc = Document::create(['name' => 'Тестовый документ']);
        $referer = 'http://localhost/doc/' . $doc->id;

        $response = $this->actingAs($user)
            ->withHeader('referer', $referer)
            ->post('/comments/store', $this->validPayload($doc));

        $comment = Comment::first();

        $this->assertNotNull($comment);
        $this->assertSame($user->id, $comment->user_id);
        $this->assertSame(Document::class, $comment->commentable_type);
        $this->assertSame($doc->id, $comment->commentable_id);
        $response->assertRedirect($referer . '#comment' . $comment->id);
    }

    public function testExternalRefererDoesNotCauseOpenRedirect(): void
    {
        $user = $this->createUser();
        $doc = Document::create(['name' => 'Тестовый документ']);

        $response = $this->actingAs($user)
            ->withHeader('referer', 'https://evil.example/steal')
            ->post('/comments/store', $this->validPayload($doc));

        $comment = Comment::first();

        $this->assertNotNull($comment);
        $response->assertRedirect(url('/') . '#comment' . $comment->id);
        $this->assertStringNotContainsString(
            'evil.example',
            (string) $response->headers->get('Location')
        );
    }

    public function testDisallowedCommentableTypeIsRejected(): void
    {
        $user = $this->createUser();

        $response = $this->actingAs($user)->post('/comments/store', [
            'commentable_type' => 'User',
            'commentable_id' => $user->id,
            'content' => 'Попытка привязаться к пользователю',
        ]);

        $response->assertStatus(404);
        $this->assertSame(0, Comment::count());
    }

    public function testNonExistingDocumentIsRejected(): void
    {
        $user = $this->createUser();

        $response = $this->actingAs($user)->post('/comments/store', [
            'commentable_type' => 'Document',
            'commentable_id' => 999999,
            'content' => 'Комментарий',
        ]);

        $response->assertStatus(404);
        $this->assertSame(0, Comment::count());
    }

    public function testEmptyContentFailsValidation(): void
    {
        $user = $this->createUser();
        $doc = Document::create(['name' => 'Тестовый документ']);

        $response = $this->actingAs($user)->post('/comments/store', $this->validPayload($doc, ''));

        $response->assertSessionHasErrors('content');
        $this->assertSame(0, Comment::count());
    }

    public function testStoredContentIsSanitizedOnOutput(): void
    {
        $user = $this->createUser();
        $doc = Document::create(['name' => 'Тестовый документ']);
        $payload = '<p onclick="alert(1)">Привет</p>'
            . '<script>alert(document.cookie)</script>'
            . '<a href="javascript:alert(1)">click</a>';

        $this->actingAs($user)
            ->withHeader('referer', 'http://localhost/doc/' . $doc->id)
            ->post('/comments/store', $this->validPayload($doc, $payload));

        $content = Comment::first()->content;

        $this->assertStringContainsString('<p>Привет</p>', $content);
        $this->assertStringNotContainsString('<script', $content);
        $this->assertStringNotContainsString('onclick', $content);
        $this->assertStringNotContainsString('javascript:', $content);
    }
}
