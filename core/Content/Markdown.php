<?php

declare(strict_types=1);

namespace Milagu\Core\Content;

use Milagu\Core\Contract\ViewContext;

/**
 * Safe minimal pure-PHP Markdown renderer.
 * Raw HTML is escaped by default and javascript:/data: links are blocked.
 */
final class Markdown
{
    public static function render(string $source): string
    {
        $source = str_replace(["\r\n", "\r"], "\n", $source);
        $lines = explode("\n", $source);
        $html = [];
        $inCode = false;
        $codeLang = '';
        $codeBuf = [];
        $inList = false;

        $flushList = function () use (&$inList, &$html): void {
            if ($inList) {
                $html[] = '</ul>';
                $inList = false;
            }
        };

        foreach ($lines as $line) {
            if (preg_match('/^```([a-zA-Z0-9_-]*)\s*$/', $line, $m) === 1) {
                $flushList();
                if (!$inCode) {
                    $inCode = true;
                    $codeLang = $m[1];
                    $codeBuf = [];
                } else {
                    $cls = $codeLang !== '' ? ' class="language-' . self::esc($codeLang) . '"' : '';
                    $html[] = '<pre><code' . $cls . '>' . self::esc(implode("\n", $codeBuf)) . '</code></pre>';
                    $inCode = false;
                    $codeLang = '';
                    $codeBuf = [];
                }
                continue;
            }

            if ($inCode) {
                $codeBuf[] = $line;
                continue;
            }

            $trimmed = trim($line);
            if ($trimmed === '') {
                $flushList();
                continue;
            }

            if (preg_match('/^(#{1,6})\s+(.+)$/', $trimmed, $m) === 1) {
                $flushList();
                $lvl = strlen($m[1]);
                $html[] = "<h{$lvl}>" . self::inline($m[2]) . "</h{$lvl}>";
                continue;
            }

            if (preg_match('/^>\s*(.+)$/', $trimmed, $m) === 1) {
                $flushList();
                $html[] = '<blockquote>' . self::inline($m[1]) . '</blockquote>';
                continue;
            }

            if (preg_match('/^[-*]\s+(.+)$/', $trimmed, $m) === 1) {
                if (!$inList) {
                    $html[] = '<ul>';
                    $inList = true;
                }
                $html[] = '<li>' . self::inline($m[1]) . '</li>';
                continue;
            }

            $flushList();
            $html[] = '<p>' . self::inline($trimmed) . '</p>';
        }

        if ($inCode) {
            $html[] = '<pre><code>' . self::esc(implode("\n", $codeBuf)) . '</code></pre>';
        }
        $flushList();

        return implode("\n", $html);
    }

    private static function inline(string $text): string
    {
        $escaped = self::esc($text);

        // Inline code
        $escaped = (string) preg_replace('/`([^`]+)`/', '<code>$1</code>', $escaped);
        // Bold & italic
        $escaped = (string) preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $escaped);
        $escaped = (string) preg_replace('/\*([^*]+)\*/', '<em>$1</em>', $escaped);
        // Links (reuse ViewContext::isSafeUrl: blocks javascript:, data:, vbscript:, //, and control chars)
        $escaped = (string) preg_replace_callback(
            '/\[([^\]]+)\]\(([^)]+)\)/',
            function (array $m): string {
                $label = $m[1];
                $url = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (ViewContext::isSafeUrl($url)) {
                    $trimmed = trim($url);
                    $lower = strtolower($trimmed);
                    $rel = (str_starts_with($lower, 'https://') || str_starts_with($lower, 'http://'))
                        ? ' rel="noopener noreferrer"'
                        : '';
                    return '<a href="' . self::esc($trimmed) . '"' . $rel . '>' . $label . '</a>';
                }
                return $label;
            },
            $escaped
        );

        return $escaped;
    }

    private static function esc(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
