<?php

declare(strict_types=1);

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\MarkdownConverter;

/** Builds the static showcase site into a directory and checks it. Failures are returned, never thrown. */
final class SiteBuilder
{
    private const MARKER = '<!-- DOCS:demo-script -->';
    private const DIAGRAMS = ['use-case.png', 'class-diagram.png'];
    private const TEXT_EXT = ['html', 'css', 'js', 'json', 'txt', 'md', 'svg'];
    private const BAD_EXT = ['php', 'sql', 'env'];
    private const BAD_SEGMENTS = ['.git', 'config', 'vendor'];
    private const LEAK_PATTERNS = [
        '~superadmin@~i',
        '~EcoSync@2026~i',
        '~github\.com/mahadi2002/ecosync~i',
        '~ghp_[A-Za-z0-9]{20,}~',
        '~ghs_[A-Za-z0-9]{20,}~',
        '~github_pat_[A-Za-z0-9_]{20,}~',
    ];
    /** The demo script names the demo login for presenters; the public site gets placeholders. */
    private const REDACT = [
        '~superadmin@[A-Za-z0-9.-]+~i' => 'the demo Super Admin email',
        '~EcoSync@2026~i' => 'the demo password',
    ];
    private const HEADERS = <<<'TXT'
/*
  Content-Security-Policy: default-src 'self'; img-src 'self' data:; frame-ancestors 'none'; base-uri 'self'; form-action 'self'
  X-Content-Type-Options: nosniff
  Referrer-Policy: no-referrer

TXT;

    /** @var list<string> */
    private array $errors = [];

    public function __construct(private string $root, private string $out)
    {
        $this->root = rtrim($root, '/');
        $this->out = rtrim($out, '/');
    }

    /** @return list<string> failure messages; empty means success */
    public function build(): array
    {
        $this->errors = [];
        if (!$this->outIsSafe()) {
            return ["refusing to build into {$this->out}: it is or holds the repo or site/src"];
        }
        $this->removeTree($this->out);
        mkdir($this->out, 0777, true);

        $src = $this->root . '/site/src';
        if (is_dir($src)) {
            $this->copyTree($src, $this->out);
        } else {
            $this->errors[] = 'site/src is missing';
        }

        foreach (self::DIAGRAMS as $file) {
            $from = $this->root . '/docs/diagrams/' . $file;
            if (!is_file($from)) {
                $this->errors[] = "docs/diagrams/$file is missing: merge PR #19 (SCRUM-14) first";
                continue;
            }
            if (!is_dir($this->out . '/img')) {
                mkdir($this->out . '/img', 0777, true);
            }
            copy($from, $this->out . '/img/' . $file);
        }

        $this->renderDocs();
        $this->check();
        file_put_contents($this->out . '/_headers', self::HEADERS);

        return $this->errors;
    }

    private function renderDocs(): void
    {
        $md = $this->root . '/docs/demo-script.md';
        $page = $this->out . '/docs.html';
        if (!is_file($md)) {
            $this->errors[] = 'docs/demo-script.md is missing';
            return;
        }
        if (!is_file($page)) {
            $this->errors[] = 'docs.html is missing from site/src';
            return;
        }
        $html = (string) file_get_contents($page);
        $count = substr_count($html, self::MARKER);
        if ($count !== 1) {
            $this->errors[] = "docs.html must contain " . self::MARKER . " exactly once, found $count";
            return;
        }
        $env = new Environment(['html_input' => 'strip', 'allow_unsafe_links' => false]);
        $env->addExtension(new CommonMarkCoreExtension());
        $env->addExtension(new GithubFlavoredMarkdownExtension());
        $markdown = (string) preg_replace(array_keys(self::REDACT), array_values(self::REDACT), (string) file_get_contents($md));
        $rendered = (new MarkdownConverter($env))->convert($markdown)->getContent();
        // The page already has its h1 and h2, so the script's headings start at h3.
        $rendered = (string) preg_replace_callback('~<(/?)h([1-4])\b~', static fn (array $m): string => '<' . $m[1] . 'h' . ((int) $m[2] + 2), $rendered);
        file_put_contents($page, str_replace(self::MARKER, $rendered, $html));
    }

    /** The output folder is emptied first, so it must not be the repo root, site/, or a folder above them. */
    private function outIsSafe(): bool
    {
        $abs = static function (string $p): string {
            $real = realpath($p);
            return rtrim($real !== false ? $real : $p, '/') . '/';
        };
        $out = $abs($this->out);
        foreach ([$this->root, $this->root . '/site/src'] as $keep) {
            if (str_starts_with($abs($keep), $out)) {
                return false;
            }
        }
        return $out !== '/';
    }

    private function check(): void
    {
        $files = [];
        $this->walk($this->out, '', $files);
        foreach ($files as $rel) {
            $segments = explode('/', $rel);
            $name = end($segments);
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (in_array($ext, self::BAD_EXT, true) || str_starts_with($name, '.env')) {
                $this->errors[] = "forbidden file in output: $rel";
            }
            foreach (array_slice($segments, 0, -1) as $seg) {
                if (in_array(strtolower($seg), self::BAD_SEGMENTS, true)) {
                    $this->errors[] = "forbidden path in output: $rel";
                    break;
                }
            }
            if ($name === '.git') {
                $this->errors[] = "forbidden path in output: $rel";
            }
            if (!in_array($ext, self::TEXT_EXT, true)) {
                continue;
            }
            $body = (string) file_get_contents($this->out . '/' . $rel);
            foreach (self::LEAK_PATTERNS as $re) {
                if (preg_match($re, $body)) {
                    $this->errors[] = "forbidden content in $rel: matches $re";
                }
            }
            if ($ext === 'html') {
                $this->checkLinks($rel, $body);
            }
        }
    }

    private function checkLinks(string $rel, string $html): void
    {
        if (!preg_match_all('~<[a-z][^>]*?\s(href|src)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))~i', $html, $m, PREG_SET_ORDER)) {
            return;
        }
        foreach ($m as $hit) {
            $isSrc = strtolower($hit[1]) === 'src';
            $isAnchor = (bool) preg_match('~^<a[\s]~i', $hit[0]);
            $url = html_entity_decode(trim($hit[2] !== '' ? $hit[2] : ($hit[3] ?? '') . ($hit[4] ?? '')));
            if ($url === '' || $url[0] === '#' || preg_match('~^data:~i', $url)) {
                continue;
            }
            if (preg_match('~^(https?:)?//~i', $url)) {
                if ($isSrc || !$isAnchor) {
                    $this->errors[] = "$rel: external " . $hit[1] . " not allowed: $url";
                }
                continue;
            }
            if (preg_match('~^mailto:~i', $url) && !$isSrc) {
                continue;
            }
            if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $url)) {
                $this->errors[] = "$rel: disallowed URL scheme: $url";
                continue;
            }
            $path = preg_replace('~[?#].*$~', '', $url);
            if ($path === '') {
                continue;
            }
            $path = rawurldecode($path);
            $base = $path[0] === '/' ? '' : (dirname($rel) === '.' ? '' : dirname($rel));
            $target = $this->normalize($base . '/' . $path);
            if ($target === null) {
                $this->errors[] = "$rel: link escapes output: $url";
                continue;
            }
            if (str_ends_with($path, '/') || $target === '') {
                $target = ltrim($target . '/index.html', '/');
            }
            if (!is_file($this->out . '/' . $target)) {
                $this->errors[] = "$rel: broken link to $url";
            }
        }
    }

    private function normalize(string $p): ?string
    {
        $parts = [];
        foreach (explode('/', $p) as $seg) {
            if ($seg === '' || $seg === '.') {
                continue;
            }
            if ($seg === '..') {
                if ($parts === []) {
                    return null;
                }
                array_pop($parts);
                continue;
            }
            $parts[] = $seg;
        }
        return implode('/', $parts);
    }

    /** @param list<string> $files */
    private function walk(string $dir, string $rel, array &$files): void
    {
        foreach (scandir($dir) ?: [] as $e) {
            if ($e === '.' || $e === '..') {
                continue;
            }
            $r = $rel === '' ? $e : "$rel/$e";
            if (is_dir("$dir/$e") && !is_link("$dir/$e")) {
                // Directories are listed too so empty forbidden directories are caught by name.
                if (in_array(strtolower($e), self::BAD_SEGMENTS, true)) {
                    $this->errors[] = "forbidden path in output: $r/";
                }
                $this->walk("$dir/$e", $r, $files);
            } else {
                $files[] = $r;
            }
        }
    }

    private function copyTree(string $from, string $to): void
    {
        if (!is_dir($to)) {
            mkdir($to, 0777, true);
        }
        foreach (scandir($from) ?: [] as $e) {
            if ($e === '.' || $e === '..') {
                continue;
            }
            is_dir("$from/$e") ? $this->copyTree("$from/$e", "$to/$e") : copy("$from/$e", "$to/$e");
        }
    }

    private function removeTree(string $p): void
    {
        if (is_link($p) || is_file($p)) {
            unlink($p);
            return;
        }
        if (!is_dir($p)) {
            return;
        }
        foreach (scandir($p) ?: [] as $e) {
            if ($e !== '.' && $e !== '..') {
                $this->removeTree("$p/$e");
            }
        }
        rmdir($p);
    }
}
