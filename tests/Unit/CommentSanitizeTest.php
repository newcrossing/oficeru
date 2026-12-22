<?php

namespace Tests\Unit;

use App\Models\Comment;
use PHPUnit\Framework\TestCase;

class CommentSanitizeTest extends TestCase
{
    public function testStripsScriptTags(): void
    {
        $result = Comment::sanitizeContent('<p>Hello</p><script>alert(document.cookie)</script>');

        $this->assertStringNotContainsString('<script', $result);
        $this->assertStringContainsString('<p>Hello</p>', $result);
    }

    public function testStripsEventHandlerAttributes(): void
    {
        $result = Comment::sanitizeContent('<p onclick="alert(1)" onmouseover="evil()">Text</p>');

        $this->assertStringNotContainsString('onclick', $result);
        $this->assertStringNotContainsString('onmouseover', $result);
        $this->assertStringContainsString('<p>Text</p>', $result);
    }

    public function testStripsJavascriptHref(): void
    {
        $result = Comment::sanitizeContent('<a href="javascript:alert(1)" onclick="evil()">link</a>');

        $this->assertStringNotContainsString('javascript:', $result);
        $this->assertStringNotContainsString('onclick', $result);
        $this->assertStringContainsString('<a>link</a>', $result);
    }

    public function testStripsEntityEncodedJavascriptHref(): void
    {
        $result = Comment::sanitizeContent('<a href="jav&#x61;script:alert(1)">link</a>');

        $this->assertStringNotContainsString('href', $result);
        $this->assertStringContainsString('<a>link</a>', $result);
    }

    public function testStripsDataUriHref(): void
    {
        $result = Comment::sanitizeContent('<a href="data:text/html,<script>alert(1)</script>">link</a>');

        $this->assertStringNotContainsString('data:', $result);
        $this->assertStringNotContainsString('<script', $result);
    }

    public function testKeepsAllowedFormatting(): void
    {
        $html = '<b>bold</b> <i>italic</i> <ul><li>item</li></ul> <blockquote>quote</blockquote>';

        $this->assertSame($html, Comment::sanitizeContent($html));
    }

    public function testKeepsSafeLinksWithRel(): void
    {
        $result = Comment::sanitizeContent('<a href="/doc/1">internal</a>');

        $this->assertStringContainsString('href="/doc/1"', $result);
        $this->assertStringContainsString('rel="nofollow noopener noreferrer"', $result);
    }

    public function testRemovesDangerousTags(): void
    {
        $result = Comment::sanitizeContent('<svg onload=alert(1)></svg><img src=x onerror=alert(1)><iframe src="//evil"></iframe>');

        $this->assertStringNotContainsString('<svg', $result);
        $this->assertStringNotContainsString('<img', $result);
        $this->assertStringNotContainsString('<iframe', $result);
        $this->assertStringNotContainsString('onload', $result);
        $this->assertStringNotContainsString('onerror', $result);
    }

    public function testReturnsEmptyStringForEmptyInput(): void
    {
        $this->assertSame('', Comment::sanitizeContent(''));
        $this->assertSame('', Comment::sanitizeContent('   '));
    }
}
