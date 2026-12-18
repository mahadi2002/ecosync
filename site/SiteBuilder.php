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
    private const PROGRESS_MARKER = '<!-- PROGRESS:body -->';
    private const FEATURES_MARKER = '<!-- FEATURES:list -->';
    private const FEATURE_STATUS = [
        'live' => ['b-live', 'Live'],
        'in_progress' => ['b-prog', 'In progress'],
        'soon' => ['b-soon', 'Coming soon'],
    ];
    private const TICKET_KEY = '~^SCRUM-\d+$~';
    private const DATE_PREFIX = '~^\d{4}-\d{2}-\d{2}~';
    private const REQUIRED_DIAGRAMS = ['use-case.png', 'class-diagram.png'];
    /** Not searched for leaked text: images only. Every other file is. */
    private const BINARY_EXT = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'ico', 'avif', 'woff2'];
    private const BAD_EXT = ['php', 'sql', 'env'];
    private const BAD_SEGMENTS = ['.git', 'config', 'vendor'];
    private const LEAK_PATTERNS = [
        '~superadmin@~i',
        '~[A-Za-z0-9.+-]+@ecosync\.local~i',
        '~(EcoSync|Operator)@2026~i',
        '~github\.com/mahadi2002/ecosync~i',
        '~ghp_[A-Za-z0-9]{20,}~',
        '~ghs_[A-Za-z0-9]{20,}~',
        '~github_pat_[A-Za-z0-9_]{20,}~',
    ];
    /** The demo script names the demo logins for presenters; the public site gets placeholders. */
    private const REDACT = [
        '~superadmin@[A-Za-z0-9.-]+~i' => 'the demo Super Admin email',
        '~[A-Za-z0-9.+-]+@ecosync\.local~i' => 'the demo account email',
        '~\b(EcoSync|Operator)@2026\b~i' => 'the demo password',
    ];
    /** App pages copied into dist/demo/ (a page that does not exist yet is skipped). */
    private const DEMO_PAGES = ['dashboard.html', 'zones.html', 'checkin.html', 'reports.html', 'alerts.html', 'rules.html'];
    private const DEMO_DATA = ['timeline.json', 'refusals.json', 'checkin.json', 'extras.json'];
    /**
     * Vendored browser libraries a demo page may load, and where they go in dist/demo/.
     * They move out of a "vendor" folder because the output check refuses that name
     * (it stands for Composer's vendor/). Each one ships with its licence file.
     */
    private const DEMO_LIBS = [
        'assets/vendor/chartjs/chart.umd.js' => ['assets/lib/chart.umd.js', 'assets/vendor/chartjs/LICENSE.md', 'assets/lib/chart.LICENSE.md'],
    ];
    private const DEMO_BANNER = '<div class="demo-banner" role="region" aria-label="Demo notice"><strong>Demo on a recorded day.</strong> '
        . 'Changes stay in your browser and reset when you reload. <a href="../index.html">Back to the EcoSync site</a></div>';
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
        $this->root = self::spelledOut($root);
        $this->out = self::spelledOut($out);
    }

    /** Absolute path from the current folder, with "." and empty segments dropped ("..", if any, kept). */
    private static function spelledOut(string $path): string
    {
        if ($path === '' || $path[0] !== '/') {
            $path = getcwd() . '/' . $path;
        }
        $kept = array_filter(explode('/', $path), static fn (string $seg): bool => $seg !== '' && $seg !== '.');
        return '/' . implode('/', $kept);
    }

    /** @return list<string> failure messages; empty means success */
    public function build(): array
    {
        $this->errors = [];
        return $this->withoutDeployToken($this->run());
    }

    /** @return list<string> */
    private function run(): array
    {
        $src = $this->root . '/site/src';
        if (is_link($src)) {
            return ['site/src must be a real folder, not a symlink'];
        }
        if (!is_dir($src)) {
            return ['site/src is missing'];
        }
        if (!$this->outIsSafe()) {
            return ["refusing to build into {$this->out}: inside the repo only site/dist may be used, with no .. in the path"];
        }
        $this->findSymlinks($src, 'site/src');
        if ($this->errors !== []) {
            return $this->errors; // nothing is deleted or copied while the source is unsafe
        }

        $this->removeTree($this->out);
        $this->makeDir($this->out);
        if ($this->errors !== []) {
            return $this->errors;
        }
        $this->copyTree($src, $this->out);
        $this->copyDiagrams();
        $this->renderDocs();
        $this->renderProgress();
        $this->renderFeatures();
        $this->buildDemo();
        $this->check();
        file_put_contents($this->out . '/_headers', self::HEADERS);

        return $this->errors;
    }

    /**
     * Messages quote file names and URLs, which could hold the deploy token: blank it out.
     * @param list<string> $errors
     * @return list<string>
     */
    private function withoutDeployToken(array $errors): array
    {
        $token = (string) getenv('CLOUDFLARE_API_TOKEN');
        if (strlen($token) < 8) {
            return $errors;
        }
        return array_map(static fn (string $e): string => str_replace($token, '[deploy token]', $e), $errors);
    }

    /** The output folder is emptied first: outside the repo anything goes, inside it only site/dist. */
    private function outIsSafe(): bool
    {
        foreach (explode('/', $this->out) as $segment) {
            if ($segment === '..') {
                return false; // spelled-out paths only, so the prefix checks below can't be walked around
            }
        }
        $root = $this->absolute($this->root);
        $out = $this->absolute($this->out);
        $src = $this->absolute($this->root . '/site/src');
        if ($out === '/' || str_starts_with($root, $out) || str_starts_with($out, $src)) {
            return false; // the repo itself, a folder above it, or inside the source
        }
        if (!str_starts_with($out, $root)) {
            return true;
        }
        return str_starts_with($out, $root . 'site/dist/');
    }

    /** Absolute path with a trailing slash; resolves the longest existing part through realpath. */
    private function absolute(string $path): string
    {
        $tail = '';
        $head = $path;
        while (realpath($head) === false && $head !== dirname($head)) {
            $tail = '/' . basename($head) . $tail;
            $head = dirname($head);
        }
        $real = realpath($head);
        return rtrim(($real !== false ? $real : $head) . $tail, '/') . '/';
    }

    private function findSymlinks(string $dir, string $rel): void
    {
        foreach (scandir($dir) ?: [] as $e) {
            if ($e === '.' || $e === '..') {
                continue;
            }
            if (is_link("$dir/$e")) {
                $this->errors[] = "symlink not allowed in the site source: $rel/$e";
            } elseif (is_dir("$dir/$e")) {
                $this->findSymlinks("$dir/$e", "$rel/$e");
            }
        }
    }

    private function copyDiagrams(): void
    {
        $dir = $this->root . '/docs/diagrams';
        foreach (self::REQUIRED_DIAGRAMS as $file) {
            if (!is_file("$dir/$file")) {
                $this->errors[] = "docs/diagrams/$file is missing: merge PR #19 (SCRUM-14) first";
            }
        }
        $pngs = glob("$dir/*.png") ?: [];
        if ($pngs === []) {
            return;
        }
        $this->makeDir($this->out . '/img');
        foreach ($pngs as $from) {
            if (is_link($from)) {
                $this->errors[] = 'symlink not allowed in docs/diagrams: ' . basename($from);
                continue;
            }
            $this->copyFile($from, $this->out . '/img/' . basename($from));
        }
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
        // Presenter-only notes stay in the repo: a "## Things not to claim" section is left out up to the next "## " heading.
        $markdown = (string) preg_replace('~^## Things not to claim\b.*?(?=^## |\z)~ms', '', $markdown);
        $rendered = (new MarkdownConverter($env))->convert($markdown)->getContent();
        // The page already has its h1 and h2, so the script's headings start at h3 (h6 at most).
        $rendered = (string) preg_replace_callback(
            '~<(/?)h([1-6])\b~',
            static fn (array $m): string => '<' . $m[1] . 'h' . min((int) $m[2] + 2, 6),
            $rendered
        );
        // Wide tables scroll in their own box, and every scroll box can be reached and scrolled by keyboard.
        $table = 0;
        $rendered = (string) preg_replace_callback(
            '~<table>~',
            static function () use (&$table): string {
                $table++;
                return '<div class="tbl-wrap" tabindex="0" role="region" aria-label="Table ' . $table . '">' . "\n<table>";
            },
            $rendered
        );
        $rendered = str_replace('</table>', "</table>\n</div>", $rendered);
        $rendered = str_replace('<pre>', '<pre tabindex="0">', $rendered);
        file_put_contents($page, str_replace(self::MARKER, $rendered, $html));
    }

    /**
     * Fills progress.html from progress.json at the repo root (written by site/recorder/progress.php).
     * A missing file is not an error: the page says progress is not available yet. A malformed one fails the build.
     */
    private function renderProgress(): void
    {
        $page = $this->out . '/progress.html';
        if (!is_file($page)) {
            $this->errors[] = 'progress.html is missing from site/src';
            return;
        }
        $html = (string) file_get_contents($page);
        $count = substr_count($html, self::PROGRESS_MARKER);
        if ($count !== 1) {
            $this->errors[] = 'progress.html must contain ' . self::PROGRESS_MARKER . " exactly once, found $count";
            return;
        }
        $file = $this->root . '/progress.json';
        if (!is_file($file)) {
            $body = '<p class="note">Progress is not available yet.</p>';
        } else {
            $data = json_decode((string) file_get_contents($file), true);
            $problem = self::progressProblem($data);
            if ($problem !== null) {
                $this->errors[] = "progress.json is not valid: $problem";
                return;
            }
            $body = self::progressHtml($data, gmdate('Y-m-d'));
        }
        file_put_contents($page, str_replace(self::PROGRESS_MARKER, $body, $html));
    }

    /**
     * Fills the landing page's features marker from site/src/features.json.
     * No features.json: nothing to do (the page is left as it is). With one, index.html must hold the marker once.
     */
    private function renderFeatures(): void
    {
        $file = $this->root . '/site/src/features.json';
        if (!is_file($file)) {
            return;
        }
        $page = $this->out . '/index.html';
        if (!is_file($page)) {
            return;
        }
        $html = (string) file_get_contents($page);
        $count = substr_count($html, self::FEATURES_MARKER);
        if ($count !== 1) {
            $this->errors[] = 'index.html must contain ' . self::FEATURES_MARKER . " exactly once, found $count";
            return;
        }
        $data = json_decode((string) file_get_contents($file), true);
        $problem = self::featuresProblem($data);
        if ($problem !== null) {
            $this->errors[] = "features.json is not valid: $problem";
            return;
        }
        file_put_contents($page, str_replace(self::FEATURES_MARKER, self::featuresHtml($data), $html));
    }

    /** Shape check for features.json; returns what is wrong, or null when it is fine. */
    private static function featuresProblem(mixed $data): ?string
    {
        if (!is_array($data) || !array_is_list($data)) {
            return 'expected a list of features (or the file is not JSON)';
        }
        $seen = [];
        foreach ($data as $i => $f) {
            $n = $i + 1;
            if (!is_array($f)) {
                return "feature $n is not an object";
            }
            if (!is_string($f['id'] ?? null) || preg_match('~^[a-z0-9-]+$~', $f['id']) !== 1) {
                return "feature $n needs an id of a-z, 0-9 and -";
            }
            if (isset($seen[$f['id']])) {
                return "id {$f['id']} is used twice";
            }
            $seen[$f['id']] = true;
            foreach (['name', 'text'] as $field) {
                if (!is_string($f[$field] ?? null) || trim($f[$field]) === '') {
                    return "{$f['id']} needs a non-empty $field";
                }
            }
            if (!is_string($f['status'] ?? null) || !isset(self::FEATURE_STATUS[$f['status']])) {
                return "{$f['id']} status must be live, in_progress or soon";
            }
            if (array_key_exists('link', $f)) {
                if (!is_string($f['link']) || $f['link'] === ''
                    || preg_match('~^[a-z][a-z0-9+.-]*:~i', $f['link']) === 1
                    || str_contains($f['link'], '//') || str_contains($f['link'], '\\')
                    || str_starts_with($f['link'], '/')) {
                    return "{$f['id']} link must be a relative path with no scheme and no //";
                }
            }
            if (array_key_exists('link_text', $f) && (!is_string($f['link_text']) || trim($f['link_text']) === '')) {
                return "{$f['id']} link_text must be a non-empty string";
            }
            if (array_key_exists('wide', $f) && !is_bool($f['wide'])) {
                return "{$f['id']} wide must be true or false";
            }
        }
        return null;
    }

    /** @param list<array<string, mixed>> $features */
    private static function featuresHtml(array $features): string
    {
        $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $badge = static fn (string $status): string => '<span class="badge ' . self::FEATURE_STATUS[$status][0]
            . '"><i aria-hidden="true"></i>' . self::FEATURE_STATUS[$status][1] . '</span>';
        $card = static function (array $f) use ($e, $badge): string {
            $classes = 'card feature' . (($f['wide'] ?? false) === true ? ' wide' : '') . ($f['status'] === 'live' ? '' : ' soon');
            $link = isset($f['link'])
                ? '<a href="' . $e($f['link']) . '">' . $e($f['link_text'] ?? 'Learn more') . '</a>'
                : '';
            return '<article class="' . $classes . '"><div class="feature-head"><h3>' . $e($f['name']) . '</h3>'
                . $badge($f['status']) . '</div><p>' . $e($f['text']) . '</p>' . $link . '</article>';
        };
        $live = array_filter($features, static fn (array $f): bool => $f['status'] === 'live');
        $next = array_filter($features, static fn (array $f): bool => $f['status'] !== 'live');
        return '<div class="legend">' . $badge('live') . $badge('in_progress') . $badge('soon') . '</div>' . "\n"
            . '<div class="features">' . implode('', array_map($card, $live)) . '</div>' . "\n"
            . '<h3 class="subhead">On the way</h3>' . "\n"
            . '<div class="features">' . implode('', array_map($card, $next)) . '</div>';
    }

    /** Shape check for progress.json; returns what is wrong, or null when it is fine. */
    private static function progressProblem(mixed $data): ?string
    {
        if (!is_array($data) || !isset($data['tickets'], $data['other_count']) || !is_array($data['tickets'])) {
            return 'expected an object with tickets and other_count';
        }
        if (!is_int($data['other_count']) || $data['other_count'] < 0) {
            return 'other_count must be a count of 0 or more';
        }
        foreach ($data['tickets'] as $t) {
            if (!is_array($t) || !is_string($t['key'] ?? null) || preg_match(self::TICKET_KEY, $t['key']) !== 1) {
                return 'every ticket needs a SCRUM-<number> key';
            }
            if (!is_string($t['last_merged'] ?? null) || preg_match(self::DATE_PREFIX, $t['last_merged']) !== 1) {
                return "{$t['key']} needs a last_merged date";
            }
            if (!is_array($t['titles'] ?? null) || array_filter($t['titles'], 'is_string') !== $t['titles']) {
                return "{$t['key']} needs a list of title strings";
            }
        }
        if (array_key_exists('merges', $data)) {
            return self::mergesProblem($data['merges']);
        }
        return null;
    }

    /** Shape check for the optional per-pull-request list in progress.json. */
    private static function mergesProblem(mixed $merges): ?string
    {
        if (!is_array($merges) || !array_is_list($merges)) {
            return 'merges must be a list';
        }
        $numbers = [];
        foreach ($merges as $m) {
            if (!is_array($m) || !is_int($m['number'] ?? null) || $m['number'] < 1) {
                return 'every merge needs a pull request number of 1 or more';
            }
            if (isset($numbers[$m['number']])) {
                return "pull request {$m['number']} is listed twice";
            }
            $numbers[$m['number']] = true;
            if (!is_string($m['merged_at'] ?? null) || preg_match(self::DATE_PREFIX, $m['merged_at']) !== 1) {
                return "pull request {$m['number']} needs a merged_at date";
            }
            if (!is_string($m['title'] ?? null)) {
                return "pull request {$m['number']} needs a title string";
            }
            if (!is_array($m['keys'] ?? null) || $m['keys'] === [] || !array_is_list($m['keys'])) {
                return "pull request {$m['number']} needs a list of SCRUM keys";
            }
            foreach ($m['keys'] as $key) {
                if (!is_string($key) || preg_match(self::TICKET_KEY, $key) !== 1) {
                    return "pull request {$m['number']} has a key that is not SCRUM-<number>";
                }
            }
        }
        return null;
    }

    /** @param array{tickets: list<array{key: string, last_merged: string, titles: list<string>}>, other_count: int} $data */
    private static function progressHtml(array $data, string $builtOn): string
    {
        $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '<h2>Work merged so far</h2>' . "\n"
            . '<p>Site built <time datetime="' . $e($builtOn) . '">' . $e($builtOn) . '</time>. Only merged pull requests count.</p>' . "\n";
        $merges = $data['merges'] ?? null;
        if (($merges ?? $data['tickets']) === []) {
            $html .= '<p>No SCRUM ticket is named in a merged pull request yet.</p>' . "\n";
        }
        if ($merges !== null && $merges !== []) {
            // One entry per merged pull request, already newest first (site/recorder/ProgressRecorder.php).
            $html .= '<ol class="timeline">';
            foreach ($merges as $m) {
                $day = substr($m['merged_at'], 0, 10);
                $html .= '<li><time datetime="' . $e($day) . '">' . $e($day) . '</time>' . $e($m['title']) . '<div class="keys">';
                foreach ($m['keys'] as $key) {
                    $html .= '<span class="chip">' . $e($key) . '</span>';
                }
                $html .= '</div></li>';
            }
            $html .= '</ol>' . "\n";
        } elseif ($merges === null) {
            // Older progress.json without per-merge data: one block per ticket.
            foreach ($data['tickets'] as $t) {
                $day = substr($t['last_merged'], 0, 10);
                $html .= '<section><h3>' . $e($t['key']) . '</h3>'
                    . '<p>Last merged <time datetime="' . $e($day) . '">' . $e($day) . '</time></p><ul>';
                foreach ($t['titles'] as $title) {
                    $html .= '<li>' . $e($title) . '</li>';
                }
                $html .= '</ul></section>' . "\n";
            }
        }
        if ($data['other_count'] > 0) {
            $html .= '<p>+' . $data['other_count'] . ' other merges</p>' . "\n";
        }
        return $html;
    }

    /** The recorded demo: the app's own pages and JS, with demo-api.js in place of api.js (SCRUM-68). */
    private function buildDemo(): void
    {
        $dataOut = $this->out . '/demo/data';
        foreach (self::DEMO_DATA as $file) {
            $from = $this->root . "/site/demo-data/$file";
            if (!is_file($from) || is_link($from)) {
                $this->errors[] = "site/demo-data/$file is missing: run php site/recorder/record.php --out=site/demo-data";
                continue;
            }
            $body = (string) file_get_contents($from);
            if (json_decode($body) === null && trim($body) !== 'null') {
                $this->errors[] = "site/demo-data/$file is not valid JSON";
                continue;
            }
            if (str_contains($body, '@')) {
                $this->errors[] = "site/demo-data/$file contains an @: the recording must hold no email address";
                continue;
            }
            $this->makeDir($dataOut);
            $this->copyFile($from, "$dataOut/$file");
        }

        $built = 0;
        foreach (self::DEMO_PAGES as $page) {
            $from = $this->root . "/public/$page";
            if (!is_file($from)) {
                continue;
            }
            if (is_link($from)) {
                $this->errors[] = "symlink not allowed: public/$page";
                continue;
            }
            $html = (string) file_get_contents($from);
            $swapped = preg_replace('~<script src="assets/js/api\.js" defer></script>~', '<script src="assets/demo-api.js" defer></script>', $html, -1, $count);
            if ($count !== 1 || $swapped === null) {
                $this->errors[] = "public/$page has no assets/js/api.js script to swap for demo-api.js";
                continue;
            }
            $html = $swapped;
            $html = $this->copyDemoLibs($page, $html);
            $this->copyDemoAssets($page, $html);

            $html = str_replace('</head>', '  <link rel="stylesheet" href="assets/demo.css">' . "\n</head>", $html);
            $html = (string) preg_replace('~<a class="brand" href="\./">~', '<a class="brand" href="../">', $html);
            // A nav link to an app page the demo does not hold (Users, and pages newer than the
            // recording) keeps its text but loses its href, so the demo has no broken links.
            $html = (string) preg_replace_callback(
                '~(<a\b[^>]*?)\s+href="([a-z0-9-]+\.html)"~',
                static fn (array $m): string => in_array($m[2], self::DEMO_PAGES, true) ? $m[0] : $m[1],
                $html
            );
            $html = (string) preg_replace(
                '~<button\b[^>]*\bid="logout"[^>]*>.*?</button>~s',
                '<a class="button secondary" id="logout" href="../">Leave demo</a>',
                $html
            );
            $html = (string) preg_replace('~(<body\b[^>]*>)~', '$1' . "\n  " . self::DEMO_BANNER, $html, 1);
            $this->makeDir($this->out . '/demo');
            file_put_contents($this->out . "/demo/$page", $html);
            $built++;
        }
        if ($built > 0) {
            $this->copyDemoFonts();
            foreach (['assets/demo-api.js', 'assets/demo.css'] as $file) {
                if (!is_file($this->out . "/demo/$file")) {
                    $this->errors[] = "site/src/demo/$file is missing";
                }
            }
        }
    }

    /** Copies the allowed vendored libraries a demo page loads and points its script tags at the copies. */
    private function copyDemoLibs(string $page, string $html): string
    {
        preg_match_all('~src="(assets/vendor/[^"]+)"~', $html, $found);
        foreach (array_unique($found[1]) as $src) {
            if (!isset(self::DEMO_LIBS[$src])) {
                $this->errors[] = "public/$src is not an allowed demo library (needed by $page)";
                continue;
            }
            [$to, $license, $licenseTo] = self::DEMO_LIBS[$src];
            foreach ([[$src, $to], [$license, $licenseTo]] as [$fromRel, $toRel]) {
                $from = $this->root . "/public/$fromRel";
                if (!is_file($from) || is_link($from)) {
                    $this->errors[] = "public/$fromRel is missing (needed by $page)";
                    continue 2;
                }
                $this->makeDir(dirname($this->out . "/demo/$toRel"));
                $this->copyFile($from, $this->out . "/demo/$toRel");
            }
            $html = str_replace('src="' . $src . '"', 'src="' . $to . '"', $html);
        }
        return $html;
    }

    /**
     * The app's stylesheet loads its fonts from ../fonts/ (SCRUM-95), which is demo/assets/fonts/ in the demo.
     * Only the font files and their OFL licences are copied.
     */
    private function copyDemoFonts(): void
    {
        $from = $this->root . '/public/assets/fonts';
        if (!is_dir($from)) {
            return;
        }
        foreach (scandir($from) ?: [] as $name) {
            if (preg_match('~^([a-z0-9-]+\.woff2|OFL-[a-z0-9-]+\.txt)$~', $name) !== 1 || is_link("$from/$name")) {
                continue;
            }
            $this->makeDir($this->out . '/demo/assets/fonts');
            $this->copyFile("$from/$name", $this->out . "/demo/assets/fonts/$name");
        }
    }

    /** Copies the scripts and style sheets a demo page names, except api.js. */
    private function copyDemoAssets(string $page, string $html): void
    {
        preg_match_all('~(?:src|href)="assets/(js|css)/([A-Za-z0-9_.-]+\.(?:js|css))"~', $html, $found, PREG_SET_ORDER);
        foreach ($found as [, $kind, $name]) {
            if ($name === 'api.js') {
                continue;
            }
            $from = $this->root . "/public/assets/$kind/$name";
            if (!is_file($from) || is_link($from)) {
                $this->errors[] = "public/assets/$kind/$name is missing (needed by $page)";
                continue;
            }
            $this->makeDir($this->out . "/demo/assets/$kind");
            $this->copyFile($from, $this->out . "/demo/assets/$kind/$name");
        }
    }

    private function check(): void
    {
        // regex => label shown in the error; the deploy token's value is never printed.
        $patterns = array_combine(self::LEAK_PATTERNS, self::LEAK_PATTERNS);
        $deployToken = (string) getenv('CLOUDFLARE_API_TOKEN');
        if (strlen($deployToken) >= 8) {
            $patterns['~' . preg_quote($deployToken, '~') . '~'] = 'the deploy token';
        }
        $files = [];
        $this->walk($this->out, '', $files);
        foreach ($files as $rel) {
            $segments = explode('/', $rel);
            $name = end($segments);
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (in_array($ext, self::BAD_EXT, true) || str_starts_with($name, '.env') || $name === '.git') {
                $this->errors[] = "forbidden file in output: $rel";
            }
            foreach (array_slice($segments, 0, -1) as $seg) {
                if (in_array(strtolower($seg), self::BAD_SEGMENTS, true)) {
                    $this->errors[] = "forbidden path in output: $rel";
                    break;
                }
            }
            if (in_array($ext, self::BINARY_EXT, true)) {
                continue;
            }
            $body = (string) file_get_contents($this->out . '/' . $rel);
            $this->scan($rel, $body, $patterns);
            if ($ext === 'html' || $ext === 'css') {
                $plain = str_replace('\\', '', html_entity_decode($body, ENT_QUOTES | ENT_HTML5));
                if (preg_match('~(url\(|@import)\s*[\'"]?\s*(https?:)?//~i', $plain)) {
                    $this->errors[] = "$rel: external url() or @import not allowed";
                }
            }
            if ($ext === 'html') {
                $this->scan("$rel (decoded)", html_entity_decode($body, ENT_QUOTES | ENT_HTML5), $patterns);
                $this->checkLinks($rel, $body, $patterns);
            }
        }
    }

    /** @param array<string, string> $patterns regex => label */
    private function scan(string $where, string $text, array $patterns): void
    {
        foreach ($patterns as $re => $label) {
            if (preg_match($re, $text)) {
                $this->errors[] = "forbidden content in $where: matches $label";
            }
        }
    }

    /** @param array<string, string> $patterns */
    private function checkLinks(string $rel, string $html, array $patterns): void
    {
        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        foreach ((new DOMXPath($doc))->query('//*[@href or @src or @srcset]') ?: [] as $el) {
            if (!$el instanceof DOMElement) {
                continue;
            }
            $isAnchor = strtolower($el->tagName) === 'a';
            if ($el->hasAttribute('srcset')) {
                $srcset = trim($el->getAttribute('srcset'));
                $candidates = preg_match('~^data:~i', $srcset) ? [$srcset] : explode(',', $srcset);
                foreach ($candidates as $candidate) {
                    $url = trim(explode(' ', trim($candidate))[0] ?? '');
                    if ($url !== '') {
                        $this->checkUrl($rel, 'srcset', $url, false, $patterns);
                    }
                }
            }
            foreach (['href', 'src'] as $attr) {
                if ($el->hasAttribute($attr)) {
                    $this->checkUrl($rel, $attr, trim($el->getAttribute($attr)), $isAnchor && $attr === 'href', $patterns);
                }
            }
        }
    }

    /** @param array<string, string> $patterns */
    private function checkUrl(string $rel, string $attr, string $url, bool $isAnchorHref, array $patterns): void
    {
        $this->scan("$rel ($attr $url)", $url, $patterns);
        $this->scan("$rel ($attr, decoded)", rawurldecode($url), $patterns);
        if ($url === '' || $url[0] === '#') {
            return;
        }
        if (preg_match('~^data:~i', $url)) {
            if ($attr !== 'src') {
                $this->errors[] = "$rel: data: URL not allowed in $attr";
            }
            return;
        }
        if (preg_match('~^(https?:)?//~i', $url)) {
            if (!$isAnchorHref) {
                $this->errors[] = "$rel: external $attr not allowed: $url";
            }
            return;
        }
        if (preg_match('~^mailto:~i', $url) && $isAnchorHref) {
            return;
        }
        if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $url)) {
            $this->errors[] = "$rel: disallowed URL scheme: $url";
            return;
        }
        $path = (string) preg_replace('~[?#].*$~', '', $url);
        if ($path === '') {
            return;
        }
        $path = rawurldecode($path);
        $base = $path[0] === '/' ? '' : (dirname($rel) === '.' ? '' : dirname($rel));
        $target = $this->normalize($base . '/' . $path);
        if ($target === null) {
            $this->errors[] = "$rel: link escapes output: $url";
            return;
        }
        if (str_ends_with($path, '/') || $target === '') {
            $target = ltrim($target . '/index.html', '/');
        }
        if (!is_file($this->out . '/' . $target)) {
            $this->errors[] = "$rel: broken link to $url";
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
        $this->makeDir($to);
        foreach (scandir($from) ?: [] as $e) {
            if ($e === '.' || $e === '..') {
                continue;
            }
            is_dir("$from/$e") ? $this->copyTree("$from/$e", "$to/$e") : $this->copyFile("$from/$e", "$to/$e");
        }
    }

    private function copyFile(string $from, string $to): void
    {
        if (!@copy($from, $to)) {
            $this->errors[] = "could not copy $from";
        }
    }

    private function makeDir(string $dir): void
    {
        if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
            $this->errors[] = "could not create $dir";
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
