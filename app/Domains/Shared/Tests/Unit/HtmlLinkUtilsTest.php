<?php

declare(strict_types=1);

use App\Domains\Shared\Support\HtmlLinkUtils;
use Tests\TestCase;

uses(TestCase::class);

describe('HtmlLinkUtils::stripExternalLinks', function () {
    it('returns null for null input', function () {
        expect(HtmlLinkUtils::stripExternalLinks(null))->toBeNull();
    });

    it('returns empty string for empty input', function () {
        expect(HtmlLinkUtils::stripExternalLinks(''))->toBe('');
    });

    it('preserves internal links (same host as app.url)', function () {
        config(['app.url' => 'https://example.com']);
        $html = '<p>Visit <a href="https://example.com/stories/my-story-1">this story</a> now.</p>';
        $result = HtmlLinkUtils::stripExternalLinks($html);
        expect($result)->toContain('<a href="https://example.com/stories/my-story-1">');
        expect($result)->toContain('this story</a>');
    });

    it('strips external links but keeps their text content', function () {
        config(['app.url' => 'https://example.com']);
        $html = '<p>Check <a href="https://evil.com/phishing">this link</a> out.</p>';
        $result = HtmlLinkUtils::stripExternalLinks($html);
        expect($result)->not->toContain('<a ');
        expect($result)->not->toContain('evil.com');
        expect($result)->toContain('this link');
        expect($result)->toContain('Check ');
        expect($result)->toContain(' out.');
    });

    it('preserves relative links', function () {
        config(['app.url' => 'https://example.com']);
        $html = '<p><a href="/stories/my-story-1">relative link</a></p>';
        $result = HtmlLinkUtils::stripExternalLinks($html);
        expect($result)->toContain('<a href="/stories/my-story-1">');
        expect($result)->toContain('relative link</a>');
    });

    it('preserves anchor links', function () {
        config(['app.url' => 'https://example.com']);
        $html = '<p><a href="#section">anchor</a></p>';
        $result = HtmlLinkUtils::stripExternalLinks($html);
        expect($result)->toContain('<a href="#section">');
    });

    it('strips links with no href', function () {
        config(['app.url' => 'https://example.com']);
        $html = '<p><a>no href</a></p>';
        $result = HtmlLinkUtils::stripExternalLinks($html);
        expect($result)->not->toContain('<a>');
        expect($result)->toContain('no href');
    });

    it('handles mixed internal and external links', function () {
        config(['app.url' => 'https://example.com']);
        $html = '<p><a href="https://example.com/page">internal</a> and <a href="https://other.com">external</a></p>';
        $result = HtmlLinkUtils::stripExternalLinks($html);
        expect($result)->toContain('<a href="https://example.com/page">internal</a>');
        expect($result)->not->toContain('other.com');
        expect($result)->toContain('external');
    });

    it('preserves child formatting inside stripped external links', function () {
        config(['app.url' => 'https://example.com']);
        $html = '<p><a href="https://evil.com"><strong>bold text</strong></a></p>';
        $result = HtmlLinkUtils::stripExternalLinks($html);
        expect($result)->not->toContain('<a ');
        expect($result)->toContain('<strong>bold text</strong>');
    });

    it('is case-insensitive on host comparison', function () {
        config(['app.url' => 'https://Example.COM']);
        $html = '<p><a href="https://example.com/page">link</a></p>';
        $result = HtmlLinkUtils::stripExternalLinks($html);
        expect($result)->toContain('<a href="https://example.com/page">link</a>');
    });
});

// libxml 2.14+ (Ubuntu 26.04) dropped loose text with the old `<?xml encoding ?>` prefix.
describe('HtmlLinkUtils keeps the whole fragment', function () {
    it('keeps plain text with no element', function () {
        expect(HtmlLinkUtils::addTargetBlankToExternalLinks('Une description'))->toContain('Une description');
        expect(HtmlLinkUtils::stripExternalLinks('Une description'))->toContain('Une description');
    });

    it('keeps text on both sides of a top-level element', function () {
        $result = HtmlLinkUtils::addTargetBlankToExternalLinks('avant<br>après');
        expect($result)->toContain('avant')->toContain('<br>')->toContain('après');
    });

    it('keeps accented text as UTF-8 and adds no prefix or wrapper', function () {
        config(['app.url' => 'https://example.com']);
        $result = HtmlLinkUtils::addTargetBlankToExternalLinks('<p>Élan <a href="https://other.org">là</a></p>');
        expect($result)->toBe('<p>Élan <a href="https://other.org" target="_blank" rel="noopener noreferrer">là</a></p>');
    });
});
