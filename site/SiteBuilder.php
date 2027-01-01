<?php

declare(strict_types=1);

/** Builds the static showcase site into a directory and checks it. Failures are returned, never thrown. */
final class SiteBuilder
{
    private const PROGRESS_MARKER = '<!-- PROGRESS:body -->';
    private const FEATURES_MARKER = '<!-- FEATURES:list -->';
    private const FEATURE_STATUS = [
        'live' => ['b-live', 'Live'],
        'in_progress' => ['b-prog', 'In progress'],
        'soon' => ['b-soon', 'Coming soon'],
        'local' => ['b-local', 'Runs locally'],
    ];
    /** Statuses listed under "On the way"; the others are working today (live, or on the team laptop). */
    private const FEATURE_NEXT = ['in_progress', 'soon'];
    /** Columns of the feature grid on a wide screen; spans are worked out so no row is left with a gap. */
    private const FEATURE_COLUMNS = 3;
    private const TICKET_KEY = '~^SCRUM-\d+$~';
    /** Each SCRUM key on the progress page links to its Jira issue. */
    private const JIRA_BROWSE = 'https://ecosync-se262.atlassian.net/browse/';
    /** Dates on the progress page are shown in the team's time zone. */
    private const TIME_ZONE = 'Asia/Dhaka';
    /** Conventional-commit prefixes ("feat(site):", "docs+fix:"), and "SCRUM-68:" or "P4:", left off a change's line. */
    private const TITLE_PREFIX = '~^(?:(?:feat|fix|docs|test|tests|ci|chore|refactor|perf|style|build|revert)(?:\+(?:feat|fix|docs|test|tests|ci|chore|refactor|perf|style|build|revert))*(?:\([^)]*\))?!?|SCRUM-\d+|P\d+)\s*:\s*~i';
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
    /** App pages copied into dist/demo/ (a page that does not exist yet is skipped). */
    private const DEMO_PAGES = [
        'dashboard.html', 'zones.html', 'checkin.html', 'reports.html', 'planner.html', 'alerts.html', 'rules.html',
        // SCRUM-127: a visitor signs up, logs in and sets up a place of their own (kept in their browser).
        'login.html', 'signup.html', 'setup.html',
        // SCRUM-128: the monthly and yearly summaries and the public Eco Board, built from the recorded day.
        'monthly.html', 'yearly.html', 'ecoboard.html',
    ];
    /** Demo pages that load no api.js (the Eco Board reads its public API with fetch): demo-api.js goes in before their first script. */
    private const DEMO_PAGES_WITHOUT_API = ['ecoboard.html'];
    /** The demo copies of the app pages get these descriptions; the app's own pages are not changed. */
    private const DEMO_DESCRIPTIONS = [
        'dashboard.html' => 'The EcoSync dashboard on a recorded UIU weekday: grid carbon, power in use, rooms and devices. Press Play to run the day.',
        'zones.html' => 'The rooms and devices on the recorded EcoSync floor, with each device\'s rated power and state.',
        'checkin.html' => 'Check in to a room the way a student does with the QR code on the door. Demo only: nothing leaves your browser.',
        'reports.html' => 'The savings report for the recorded day: energy, CO2 and money saved with automation on, and the split per rule.',
        'alerts.html' => 'The alerts and activity feed for the recorded day: every rule decision and manual change with its time.',
        'planner.html' => 'The EcoSync what-if planner: tick rules, pick a kind of day, and see what they would save before turning them on.',
        'rules.html' => 'The eight EcoSync rules in priority order, each written as one sentence.',
        'login.html' => 'Sign in to the EcoSync demo with the account you made here, or continue with the demo account.',
        'signup.html' => 'Make a demo account for EcoSync. It stays in your browser: nothing is sent anywhere.',
        'setup.html' => 'Set up your own home, office or building in the EcoSync demo: rooms, appliances and an energy estimate.',
        'monthly.html' => 'The EcoSync monthly summary, built from the recorded day: energy, CO2, money and the split per device.',
        'yearly.html' => 'The EcoSync yearly summary, built from the recorded day: energy, CO2 and money month by month.',
        'ecoboard.html' => 'The public EcoSync Eco Board for a lobby screen: power in use, rooms in use, grid carbon and the greenest rooms.',
    ];
    /** The live site's address, for canonical links, social previews and the sitemap. */
    public const SITE_URL = 'https://ecosync.mahadihasantanmay.com';
    /** Pages listed in sitemap.xml when they exist (the 404 page and the demo copies of app pages are left out). */
    private const SITEMAP_PAGES = ['index.html', 'how-it-works.html', 'demo/index.html', 'faq.html', 'docs.html', 'progress.html'];
    private const SOCIAL_IMAGE = 'og-image.png';
    private const DEMO_DATA = ['timeline.json', 'refusals.json', 'checkin.json', 'extras.json'];
    /** SCRUM-127: what the set-up wizard needs, written by the build from the app's own classes (no database). */
    private const DEMO_SETUP_FILE = 'setup.json';
    /**
     * Vendored browser libraries a demo page may load, and where they go in dist/demo/.
     * They move out of a "vendor" folder because the output check refuses that name
     * (it stands for Composer's vendor/). Each one ships with its licence file.
     */
    private const DEMO_LIBS = [
        'assets/vendor/chartjs/chart.umd.js' => ['assets/lib/chart.umd.js', 'assets/vendor/chartjs/LICENSE.md', 'assets/lib/chart.LICENSE.md'],
        'assets/vendor/qrcode/qrcode.js' => ['assets/lib/qrcode.js', 'assets/vendor/qrcode/LICENSE.md', 'assets/lib/qrcode.LICENSE.md'],
    ];
    /** One line on a phone (SCRUM-105): the note about local changes only shows on wider screens (demo.css). */
    private const DEMO_BANNER = '<div class="demo-banner" role="region" aria-label="Demo notice"><strong>Demo:</strong> your data stays in this browser only. Sensor data is recorded.'
        . '<span class="demo-banner-note"> The clock and switches reset when you reload.</span>'
        . ' · <a href="../index.html">Back to site</a></div>';
    /**
     * A short note under the first heading of some demo pages, saying what the page is built from (SCRUM-127, SCRUM-128).
     * Plain text, escaped by the build.
     */
    private const DEMO_PAGE_NOTES = [
        'signup.html' => 'Demo: your account is approved at once and kept in this browser only. In the real app a link in your email opens the account. Do not use a real password here.',
        'login.html' => 'Demo: sign in with an account you made on this site, in this browser. Nothing is sent anywhere.',
        'setup.html' => 'Demo: your place is saved in this browser only. Its devices have no sensors, so they show on the dashboard without energy readings.',
        'monthly.html' => 'Demo: this month is built from the recorded day, the one day the online demo holds, so it is the only day with energy. Your switches are not counted.',
        'yearly.html' => 'Demo: this year is built from the recorded day, the one day the online demo holds, so only December has energy. Your switches are not counted.',
        'ecoboard.html' => 'Demo: the board follows the dashboard clock of the recorded day. Open the dashboard and press Play to move it.',
    ];
    /**
     * Small changes to the copied page scripts, so a page leads to a demo page instead of the app's start page
     * (index.php is not in the demo). Each search text must be found, so a change in the app fails the build.
     */
    private const DEMO_JS_REWRITES = [
        'login.js' => [
            "return './'; // index.php picks the page" => "return 'dashboard.html'; // demo: the dashboard (index.php is not in the demo)",
            "await Api.post('api/auth/demo.php');\n    window.location.assign('./');" => "await Api.post('api/auth/demo.php');\n    window.location.assign('dashboard.html');",
        ],
        'auth-story.js' => [
            // The recording has no Eco Board answer: the messages with figures are left out.
            "Api.get('api/public/ecoboard.php').catch(() => null)" => 'Promise.resolve(null)',
        ],
    ];
    /**
     * Empty-state words of the app pages, reworded for the replayed day (SCRUM-105): element id => text.
     * An id that is a data-empty holder gets its attribute replaced; the others get their text replaced.
     */
    private const DEMO_TEXTS = [
        'feed-empty' => 'Press Play to start the day. Rule decisions appear here.',
        'kpi-saved-sub' => 'Shown when the day has played to 23:59. Press Play to start it.',
    ];
    /** Elements of the app pages the demo drops: the weekly report is not part of the demo. */
    private const DEMO_DROP_IDS = ['weekly-link', 'intro'];
    private const HEADERS = <<<'TXT'
/*
  Content-Security-Policy: default-src 'self'; img-src 'self' data:; frame-ancestors 'none'; base-uri 'self'; form-action 'self'
  X-Content-Type-Options: nosniff
  Referrer-Policy: no-referrer
  Strict-Transport-Security: max-age=31536000
  X-Frame-Options: DENY
  Permissions-Policy: accelerometer=(), camera=(), geolocation=(), gyroscope=(), magnetometer=(), microphone=(), payment=(), usb=()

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
        if (DIRECTORY_SEPARATOR === '\\') {
            $path = str_replace('\\', '/', $path);
        }
        $onDrive = static fn (string $p): bool => DIRECTORY_SEPARATOR === '\\' && preg_match('~^[A-Za-z]:/~', $p) === 1;
        if ($path === '' || ($path[0] !== '/' && !$onDrive($path))) {
            $path = str_replace(DIRECTORY_SEPARATOR, '/', (string) getcwd()) . '/' . $path;
        }
        $kept = array_filter(explode('/', $path), static fn (string $seg): bool => $seg !== '' && $seg !== '.');
        return ($onDrive($path) ? '' : '/') . implode('/', $kept);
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
        $this->renderProgress();
        $this->renderFeatures();
        $this->buildDemo();
        $this->addHeadTags();
        $this->writeSitemap();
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
        $full = ($real !== false ? $real : $head) . $tail;
        if (DIRECTORY_SEPARATOR === '\\') {
            $full = str_replace('\\', '/', $full); // realpath() answers with backslashes on Windows
        }
        return rtrim($full, '/') . '/';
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
            $schedule = $this->readSchedule();
            if ($schedule === false) {
                return;
            }
            $body = self::progressHtml($data, (new DateTimeImmutable('now', new DateTimeZone(self::TIME_ZONE)))->format('Y-m-d'), $schedule, $this->readFeatures());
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
                return "{$f['id']} status must be live, local, in_progress or soon";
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
        $card = static function (array $f, int $span) use ($e, $badge): string {
            $classes = 'card feature span-' . $span . (in_array($f['status'], self::FEATURE_NEXT, true) ? ' soon' : '');
            $link = isset($f['link'])
                ? '<a href="' . $e($f['link']) . '">' . $e($f['link_text'] ?? 'Learn more') . '</a>'
                : '';
            return '<article class="' . $classes . '"><div class="feature-head"><h3>' . $e($f['name']) . '</h3>'
                . $badge($f['status']) . '</div><p>' . $e($f['text']) . '</p>' . $link . '</article>';
        };
        // On phones each grid is a row to swipe through (SCRUM-106: the home page was 17 phone screens long);
        // the wrapper is a focusable, labelled region so it can be scrolled from the keyboard too.
        $grid = static function (array $list, string $label) use ($card): string {
            $html = '';
            foreach (self::featureSpans(array_values($list)) as $i => $span) {
                $html .= $card(array_values($list)[$i], $span);
            }
            return '<p class="swipe-hint">Swipe for more</p><div class="swipe" tabindex="0" role="region" aria-label="' . $label . '">'
                . '<div class="features">' . $html . '</div></div>';
        };
        $now = array_filter($features, static fn (array $f): bool => !in_array($f['status'], self::FEATURE_NEXT, true));
        $next = array_filter($features, static fn (array $f): bool => in_array($f['status'], self::FEATURE_NEXT, true));
        $used = array_values(array_unique(array_column($features, 'status')));
        $legend = array_values(array_filter(array_keys(self::FEATURE_STATUS), static fn (string $s): bool => in_array($s, $used, true)));
        return '<div class="legend">' . implode('', array_map($badge, $legend)) . '</div>' . "\n"
            . $grid($now, 'Features working today') . "\n"
            . ($next === [] ? '' : '<h3 class="subhead">On the way</h3>' . "\n" . $grid($next, 'Features on the way'));
    }

    /**
     * Column span of each card in a grid of FEATURE_COLUMNS columns, placed in order: a wide card takes two
     * columns, and the last card of a row that would end with a gap grows to fill it, the last row included.
     * @param list<array<string, mixed>> $features
     * @return list<int>
     */
    public static function featureSpans(array $features): array
    {
        $spans = [];
        $col = 0; // columns already used in the current row
        foreach ($features as $i => $f) {
            $want = ($f['wide'] ?? false) === true ? min(2, self::FEATURE_COLUMNS) : 1;
            if ($col + $want > self::FEATURE_COLUMNS) {
                $spans[$i - 1] += self::FEATURE_COLUMNS - $col; // the row before had a gap: its last card fills it
                $col = 0;
            }
            $spans[$i] = $want;
            $col = ($col + $want) % self::FEATURE_COLUMNS;
        }
        if ($col !== 0 && $spans !== []) {
            $spans[count($spans) - 1] += self::FEATURE_COLUMNS - $col;
        }
        return $spans;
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

    /**
     * site/src/schedule.json: the sprints (to group merges by) and the key dates. Optional: null when there is
     * none, false (with an error added) when it is not valid.
     * @return array{sprints: list<array{name: string, start: string, end: string, goal: string}>, key_dates: list<array{date: string, label: string}>}|null|false
     */
    private function readSchedule(): array|null|false
    {
        $file = $this->root . '/site/src/schedule.json';
        if (!is_file($file)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($file), true);
        $problem = self::scheduleProblem($data);
        if ($problem !== null) {
            $this->errors[] = "schedule.json is not valid: $problem";
            return false;
        }
        usort($data['sprints'], static fn (array $a, array $b): int => strtotime($a['start']) <=> strtotime($b['start']));
        return $data;
    }

    /** features.json when it is valid (renderFeatures reports it otherwise), else null. @return list<array<string, mixed>>|null */
    private function readFeatures(): ?array
    {
        $file = $this->root . '/site/src/features.json';
        if (!is_file($file)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($file), true);
        return self::featuresProblem($data) === null ? $data : null;
    }

    /** Shape check for schedule.json; returns what is wrong, or null when it is fine. */
    private static function scheduleProblem(mixed $data): ?string
    {
        if (!is_array($data) || !is_array($data['sprints'] ?? null) || !array_is_list($data['sprints'])
            || !is_array($data['key_dates'] ?? null) || !array_is_list($data['key_dates'])) {
            return 'expected an object with a list of sprints and a list of key_dates';
        }
        foreach ($data['sprints'] as $i => $sp) {
            $n = $i + 1;
            if (!is_array($sp) || !is_string($sp['name'] ?? null) || trim($sp['name']) === '' || !is_string($sp['goal'] ?? null)) {
                return "sprint $n needs a name and a goal";
            }
            foreach (['start', 'end'] as $field) {
                if (!is_string($sp[$field] ?? null) || preg_match(self::DATE_PREFIX, $sp[$field]) !== 1 || strtotime($sp[$field]) === false) {
                    return "sprint $n needs a $field date";
                }
            }
            if (strtotime($sp['end']) < strtotime($sp['start'])) {
                return "sprint $n ends before it starts";
            }
        }
        foreach ($data['key_dates'] as $i => $d) {
            if (!is_array($d) || !is_string($d['date'] ?? null) || preg_match('~^\d{4}-\d{2}-\d{2}$~', $d['date']) !== 1
                || !is_string($d['label'] ?? null) || trim($d['label']) === '') {
                return 'key date ' . ($i + 1) . ' needs a date (YYYY-MM-DD) and a label';
            }
        }
        return null;
    }

    /**
     * A merged pull request's title as one plain line: no conventional-commit prefix and no "(SCRUM-...)"
     * note, since the keys are shown as links beside it. Falls back to the title as it is.
     */
    public static function plainTitle(string $title): string
    {
        $plain = (string) preg_replace(self::TITLE_PREFIX, '', $title);
        $plain = (string) preg_replace('~\s*\([^()]*\bSCRUM-\d+[^()]*\)~', '', $plain);
        $plain = trim((string) preg_replace('~\s+~', ' ', $plain));
        return $plain === '' ? $title : ucfirst($plain);
    }

    private static function day(string $iso, string $format): string
    {
        return (new DateTimeImmutable($iso))->setTimezone(new DateTimeZone(self::TIME_ZONE))->format($format);
    }

    /**
     * @param array{tickets: list<array{key: string, last_merged: string, titles: list<string>}>, other_count: int, merges?: list<array{number: int, merged_at: string, title: string, keys: list<string>}>} $data
     * @param array{sprints: list<array{name: string, start: string, end: string, goal: string}>, key_dates: list<array{date: string, label: string}>}|null $schedule
     * @param list<array<string, mixed>>|null $features
     */
    private static function progressHtml(array $data, string $builtOn, ?array $schedule = null, ?array $features = null): string
    {
        $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $keyLinks = static function (array $keys) use ($e): string {
            $html = '';
            foreach ($keys as $key) {
                $html .= '<a class="chip" href="' . $e(self::JIRA_BROWSE . $key) . '">' . $e($key) . '</a>';
            }
            return $html;
        };
        $merges = $data['merges'] ?? null;
        $html = self::progressSummary($merges === null ? null : count($merges) + $data['other_count'], $builtOn, $schedule, $features, $e);
        $html .= '<h2 id="merged">Work merged so far</h2>' . "\n"
            . '<p class="muted">Site built <time datetime="' . $e($builtOn) . '">' . $e($builtOn) . '</time>. '
            . 'Only merged pull requests count. Each ticket key opens the issue in the team\'s Jira.</p>' . "\n";
        if (($merges ?? $data['tickets']) === []) {
            $html .= '<p>No SCRUM ticket is named in a merged pull request yet.</p>' . "\n";
        }
        if ($merges !== null && $merges !== []) {
            // Merges are already newest first (site/recorder/ProgressRecorder.php); each goes to the sprint it was merged in.
            $groups = self::bySprint($merges, $schedule['sprints'] ?? []);
            foreach ($groups as $group) {
                $sprint = $group['sprint'];
                $list = '<ol class="changes">';
                foreach ($group['merges'] as $m) {
                    $list .= '<li><time datetime="' . $e(self::day($m['merged_at'], 'Y-m-d')) . '">' . $e(self::day($m['merged_at'], 'j M'))
                        . '</time><span class="what">' . $e(self::plainTitle($m['title'])) . '</span><span class="keys">'
                        . $keyLinks($m['keys']) . '</span></li>';
                }
                $list .= '</ol>';
                if ($sprint === null) {
                    $html .= $list . "\n";
                    continue;
                }
                [$badgeClass, $badgeText] = self::sprintState($sprint, $builtOn);
                $html .= '<section class="card sprint"><div class="sprint-head"><h3>' . $e($sprint['name']) . '</h3>'
                    . '<span class="badge ' . $badgeClass . '"><i aria-hidden="true"></i>' . $badgeText . '</span></div>'
                    . '<p class="muted small">' . $e(self::day($sprint['start'], 'j M Y')) . ' to ' . $e(self::day($sprint['end'], 'j M Y'))
                    . ($sprint['goal'] !== '' ? ' · ' . $e($sprint['goal']) : '') . '</p>' . $list . '</section>' . "\n";
            }
        } elseif ($merges === null) {
            // Older progress.json without per-merge data: one block per ticket.
            foreach ($data['tickets'] as $t) {
                $day = substr($t['last_merged'], 0, 10);
                $html .= '<section><h3>' . $e($t['key']) . '</h3>'
                    . '<p>Last merged <time datetime="' . $e($day) . '">' . $e($day) . '</time></p><ul>';
                foreach ($t['titles'] as $title) {
                    $html .= '<li>' . $e(self::plainTitle($title)) . '</li>';
                }
                $html .= '</ul></section>' . "\n";
            }
        }
        if ($data['other_count'] > 0) {
            $html .= '<p class="muted">+' . $data['other_count'] . ' other merges</p>' . "\n";
        }
        return $html;
    }

    /**
     * Merges in sprint groups, newest sprint first: a merge belongs to the last sprint that started before it
     * (merges before the first sprint go to the first). Without sprints, one group with no sprint.
     * @param list<array{number: int, merged_at: string, title: string, keys: list<string>}> $merges
     * @param list<array{name: string, start: string, end: string, goal: string}> $sprints sorted by start
     * @return list<array{sprint: array{name: string, start: string, end: string, goal: string}|null, merges: list<array{number: int, merged_at: string, title: string, keys: list<string>}>}>
     */
    private static function bySprint(array $merges, array $sprints): array
    {
        if ($sprints === []) {
            return [['sprint' => null, 'merges' => $merges]];
        }
        $groups = [];
        foreach ($merges as $m) {
            $at = strtotime($m['merged_at']);
            $index = 0;
            foreach ($sprints as $i => $sp) {
                if (strtotime($sp['start']) <= $at) {
                    $index = $i;
                }
            }
            $groups[$index][] = $m;
        }
        krsort($groups);
        $out = [];
        foreach ($groups as $index => $list) {
            $out[] = ['sprint' => $sprints[$index], 'merges' => $list];
        }
        return $out;
    }

    /** @param array{start: string, end: string} $sprint @return array{string, string} badge class and text */
    private static function sprintState(array $sprint, string $builtOn): array
    {
        if (self::day($sprint['end'], 'Y-m-d') < $builtOn) {
            return ['b-live', 'Done'];
        }
        if (self::day($sprint['start'], 'Y-m-d') > $builtOn) {
            return ['b-soon', 'Next'];
        }
        return ['b-prog', 'In progress'];
    }

    /**
     * The summary cards on top of the progress page: done, in progress, next and key dates.
     * Feature names come from features.json, dates from schedule.json; a card with nothing to say is left out.
     * @param int|null $merged pull requests merged, with or without a ticket key
     * @param array{sprints: list<array{name: string, start: string, end: string, goal: string}>, key_dates: list<array{date: string, label: string}>}|null $schedule
     * @param list<array<string, mixed>>|null $features
     */
    private static function progressSummary(?int $merged, string $builtOn, ?array $schedule, ?array $features, callable $e): string
    {
        $names = static function (array $list) use ($e): string {
            return '<ul>' . implode('', array_map(static fn (array $f): string => '<li>' . $e($f['name']) . '</li>', $list)) . '</ul>';
        };
        $cards = [];
        $working = $features === null ? [] : array_filter($features, static fn (array $f): bool => !in_array($f['status'], self::FEATURE_NEXT, true));
        if ($merged !== null || $working !== []) {
            $body = '';
            if ($merged !== null) {
                $body .= '<span class="num">' . $merged . '</span>pull requests merged';
            }
            if ($working !== []) {
                $body .= '<p>' . count($working) . ' features work in the app today.</p>';
            }
            $cards[] = ['Done', $body];
        }
        foreach (['in_progress' => 'In progress', 'soon' => 'Next'] as $status => $label) {
            $list = $features === null ? [] : array_values(array_filter($features, static fn (array $f): bool => $f['status'] === $status));
            if ($list !== []) {
                $cards[] = [$label, $names($list)];
            }
        }
        $dates = $schedule['key_dates'] ?? [];
        foreach ($schedule['sprints'] ?? [] as $sp) {
            if (self::day($sp['start'], 'Y-m-d') <= $builtOn && self::day($sp['end'], 'Y-m-d') >= $builtOn) {
                $dates[] = ['date' => self::day($sp['end'], 'Y-m-d'), 'label' => $sp['name'] . ' ends'];
            }
        }
        if ($dates !== []) {
            usort($dates, static fn (array $a, array $b): int => strcmp($a['date'], $b['date']));
            $list = '<ul class="dates">';
            foreach ($dates as $d) {
                $list .= '<li><time datetime="' . $e($d['date']) . '">' . $e((new DateTimeImmutable($d['date']))->format('j M Y'))
                    . '</time> ' . $e($d['label']) . '</li>';
            }
            $cards[] = ['Key dates', $list . '</ul>'];
        }
        if ($cards === []) {
            return '';
        }
        $html = '<h2 class="sr-only">Summary</h2><div class="summary-grid">';
        foreach ($cards as $i => [$title, $body]) {
            $html .= '<div class="card' . ($i === 0 ? ' card-band' : '') . '"><p class="eyebrow">' . $e($title) . '</p>' . $body . '</div>';
        }
        return $html . '</div>' . "\n";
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
            if (in_array($page, self::DEMO_PAGES_WITHOUT_API, true)) {
                // The Eco Board reads its public API with fetch(); demo-api.js answers that call too (SCRUM-128).
                $swapped = preg_replace('~(<script src="assets/js/[a-z0-9-]+\.js(?:\?[^"]*)?" defer></script>)~', '<script src="assets/demo-api.js" defer></script>' . "\n  " . '$1', $html, 1, $count);
            } else {
                $swapped = preg_replace('~<script src="assets/js/api\.js(?:\?[^"]*)?" defer></script>~', '<script src="assets/demo-api.js" defer></script>', $html, -1, $count);
            }
            if ($count !== 1 || $swapped === null) {
                $this->errors[] = "public/$page has no assets/js/api.js script to swap for demo-api.js";
                continue;
            }
            $html = $swapped;
            // A demo copy cannot be installed: no manifest, no service worker, no steps for it.
            $html = (string) preg_replace('~\s*<link rel="manifest" href="/manifest\.json">~', '', $html);
            $html = (string) preg_replace('~\s*<script src="/?assets/js/install\.js[^"]*" defer></script>~', '', $html);
            // Nor does it have accounts that are told about updates.
            $html = (string) preg_replace('~\s*<script src="/?assets/js/whats-new\.js[^"]*" defer></script>~', '', $html);
            $html = (string) preg_replace('~\s*<section class="card-form" id="install".*?</section>~s', '', $html);
            $html = $this->copyDemoLibs($page, $html);
            $this->copyDemoAssets($page, $html);

            $html = str_replace('</head>', '  <link rel="stylesheet" href="assets/demo.css">' . "\n</head>", $html);
            // A demo copy is not the app page itself: drop the app's canonical link (the live address).
            $html = (string) preg_replace('~\s*<link rel="canonical" href="[^"]*">~', '', $html);
            $html = (string) preg_replace('~<a class="brand" href="\./">~', '<a class="brand" href="../">', $html);
            // A nav link to an app page the demo does not hold (Users, and pages newer than the
            // recording) keeps its text but loses its href, so the demo has no broken links.
            $html = (string) preg_replace_callback(
                '~(<a\b[^>]*?)\s+href="([a-z0-9-]+\.html)"~',
                static fn (array $m): string => in_array($m[2], self::DEMO_PAGES, true) ? $m[0] : $m[1],
                $html
            );
            // CR-002: a demo visitor has no account to report a problem about, so the link goes.
            $html = (string) preg_replace('~\s*<a id="problems-link">[^<]*</a>~', '', $html);
            // CR-005 and CR-006: the demo has no plan page and no accounts to recover either.
            $html = (string) preg_replace('~\s*<p class="switch"><a id="forgot">[^<]*</a></p>~', '', $html);
            // The user manual (a PDF of the app itself) is not part of the demo.
            $html = (string) preg_replace('~ or read the <a href="user-manual\.pdf[^"]*">[^<]*</a>~', '', $html);
            $html = (string) preg_replace('~\s*<a class="profile-link">[^<]*</a>~', '', $html);
            $html = (string) preg_replace('~\s*<a class="button secondary" id="(?:place|share)-link">[^<]*</a>~', '', $html);
            $html = (string) preg_replace('~\s*<div class="sample-box" id="building-box">.*?</div>~s', '', $html);
            $html = (string) preg_replace(
                '~<button\b[^>]*\bid="logout"[^>]*>.*?</button>~s',
                '<a class="profile-link" id="logout" href="../">Leave demo</a>',
                $html
            );
            $html = $this->demoWording($html);
            if ($page === 'checkin.html') {
                $html = $this->demoRoomList($html);
            }
            if (isset(self::DEMO_PAGE_NOTES[$page])) {
                $note = '<p class="demo-note">' . htmlspecialchars(self::DEMO_PAGE_NOTES[$page], ENT_QUOTES | ENT_HTML5) . '</p>';
                $html = (string) preg_replace('~(<h1\b[^>]*>[^<]*</h1>)~', '$1' . "\n    " . $note, $html, 1);
            }
            $html = (string) preg_replace('~(<body\b[^>]*>)~', '$1' . "\n  " . self::DEMO_BANNER, $html, 1);
            $this->makeDir($this->out . '/demo');
            file_put_contents($this->out . "/demo/$page", $html);
            $built++;
        }
        if ($built > 0) {
            $this->writeSetupData($dataOut);
            $this->copyDemoFonts();
            foreach (['assets/demo-api.js', 'assets/demo.css'] as $file) {
                if (!is_file($this->out . "/demo/$file")) {
                    $this->errors[] = "site/src/demo/$file is missing";
                }
            }
        }
    }

    /**
     * Every page gets the icon links, and every page with a title and a description gets the social preview tags;
     * pages that search engines may index also get a canonical link. Demo copies of app pages get a description.
     * A tag the page already has is not added twice. Links are relative (from the 404 page: from the site root).
     */
    private function addHeadTags(): void
    {
        $files = [];
        $this->walk($this->out, '', $files);
        $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        foreach ($files as $rel) {
            if (!str_ends_with($rel, '.html')) {
                continue;
            }
            $path = $this->out . '/' . $rel;
            $html = (string) file_get_contents($path);
            if (!str_contains($html, '</head>')) {
                continue;
            }
            $up = $rel === '404.html' ? '/' : str_repeat('../', substr_count($rel, '/'));
            $tags = [];
            $page = substr($rel, 5);
            if (str_starts_with($rel, 'demo/') && isset(self::DEMO_DESCRIPTIONS[$page])
                && preg_match('~<meta\s+name="description"~', $html) !== 1) {
                $tags[] = '<meta name="description" content="' . $e(self::DEMO_DESCRIPTIONS[$page]) . '">';
                $html = str_replace('</head>', implode("\n", $tags) . "\n</head>", $html);
                $tags = [];
            }
            if (is_file($this->out . '/favicon.svg') && !str_contains($html, 'rel="icon"')) {
                $tags[] = '<link rel="icon" href="' . $up . 'favicon.svg" type="image/svg+xml">';
                foreach (['favicon-32.png' => '<link rel="icon" href="%sfavicon-32.png" sizes="32x32" type="image/png">',
                    'apple-touch-icon.png' => '<link rel="apple-touch-icon" href="%sapple-touch-icon.png">',
                    'site.webmanifest' => '<link rel="manifest" href="%ssite.webmanifest">'] as $file => $tag) {
                    if (is_file($this->out . '/' . $file)) {
                        $tags[] = sprintf($tag, $up);
                    }
                }
                $tags[] = '<meta name="theme-color" content="#FACC15">';
            }
            $indexable = !preg_match('~<meta\s+name="robots"\s+content="[^"]*noindex~i', $html);
            if ($indexable && !str_contains($html, 'rel="canonical"')) {
                $tags[] = '<link rel="canonical" href="' . $e(self::canonicalUrl($rel)) . '">';
            }
            $title = preg_match('~<title>(.*?)</title>~s', $html, $t) === 1 ? html_entity_decode(trim($t[1]), ENT_QUOTES | ENT_HTML5) : '';
            $description = preg_match('~<meta\s+name="description"\s+content="([^"]*)"~', $html, $d) === 1
                ? html_entity_decode($d[1], ENT_QUOTES | ENT_HTML5) : '';
            if ($title !== '' && $description !== '' && !str_contains($html, 'property="og:title"')) {
                $tags[] = '<meta property="og:type" content="website">';
                $tags[] = '<meta property="og:site_name" content="EcoSync">';
                $tags[] = '<meta property="og:title" content="' . $e($title) . '">';
                $tags[] = '<meta property="og:description" content="' . $e($description) . '">';
                if ($indexable) {
                    $tags[] = '<meta property="og:url" content="' . $e(self::canonicalUrl($rel)) . '">';
                }
                if (is_file($this->out . '/' . self::SOCIAL_IMAGE)) {
                    $tags[] = '<meta property="og:image" content="' . self::SITE_URL . '/' . self::SOCIAL_IMAGE . '">';
                    $tags[] = '<meta property="og:image:width" content="1200">';
                    $tags[] = '<meta property="og:image:height" content="630">';
                    $tags[] = '<meta property="og:image:alt" content="EcoSync: use less energy, and use it when the grid is cleaner">';
                    $tags[] = '<meta name="twitter:card" content="summary_large_image">';
                } else {
                    $tags[] = '<meta name="twitter:card" content="summary">';
                }
            }
            if ($tags !== []) {
                $html = str_replace('</head>', implode("\n", $tags) . "\n</head>", $html);
            }
            file_put_contents($path, $html);
        }
    }

    /** The address a page is known by: Cloudflare Pages serves "x.html" as "/x" and "dir/index.html" as "/dir/". */
    public static function canonicalUrl(string $rel): string
    {
        if ($rel === 'index.html' || str_ends_with($rel, '/index.html')) {
            return self::SITE_URL . '/' . substr($rel, 0, -strlen('index.html'));
        }
        return self::SITE_URL . '/' . (string) preg_replace('~\.html$~', '', $rel);
    }

    /** sitemap.xml lists the site's own pages that exist, by their canonical address. */
    private function writeSitemap(): void
    {
        $urls = '';
        foreach (self::SITEMAP_PAGES as $rel) {
            if (is_file($this->out . '/' . $rel)) {
                $urls .= '  <url><loc>' . htmlspecialchars(self::canonicalUrl($rel), ENT_XML1) . "</loc></url>\n";
            }
        }
        file_put_contents(
            $this->out . '/sitemap.xml',
            '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n" . $urls . "</urlset>\n"
        );
    }

    /** Rewords the empty states for the replayed day and drops what the demo does not hold (SCRUM-105). */
    private function demoWording(string $html): string
    {
        foreach (self::DEMO_TEXTS as $id => $text) {
            $safe = htmlspecialchars($text, ENT_QUOTES | ENT_HTML5);
            $html = (string) preg_replace_callback(
                '~(<[a-z0-9]+\b[^>]*\bid="' . preg_quote($id, '~') . '"[^>]*>)([^<]*)(</[a-z0-9]+>)~',
                static function (array $m) use ($safe): string {
                    if (str_contains($m[1], 'data-empty="')) {
                        return (string) preg_replace('~data-empty="[^"]*"~', 'data-empty="' . $safe . '"', $m[1]) . $m[2] . $m[3];
                    }
                    return $m[1] . $safe . $m[3];
                },
                $html
            );
        }
        foreach (self::DEMO_DROP_IDS as $id) {
            $html = (string) preg_replace('~\n?[ \t]*<(p|a)\b[^>]*\bid="' . preg_quote($id, '~') . '"[^>]*>.*?</\1>\s?~s', '', $html);
        }
        return $html;
    }

    /**
     * The demo check-in page lists the rooms of the recording as links (SCRUM-105), so it is useful
     * opened without a room code and a visitor can switch rooms. Built from checkin.json, escaped.
     */
    private function demoRoomList(string $html): string
    {
        $data = json_decode((string) @file_get_contents($this->root . '/site/demo-data/checkin.json'), true);
        $tokens = is_array($data) && is_array($data['tokens'] ?? null) ? $data['tokens'] : [];
        $items = '';
        foreach ($tokens as $token => $name) {
            if (!is_string($token) || preg_match('~^[A-Za-z0-9]{1,64}$~', $token) !== 1 || !is_string($name)) {
                $this->errors[] = 'site/demo-data/checkin.json: a room token must be letters and digits with a name';
                continue;
            }
            $items .= '<li><a href="checkin.html?token=' . $token . '">' . htmlspecialchars($name, ENT_QUOTES | ENT_HTML5) . '</a></li>';
        }
        if ($items === '') {
            return $html;
        }
        $list = '<nav class="demo-rooms" aria-labelledby="demo-rooms-title"><h2 id="demo-rooms-title">Rooms in the demo</h2>'
            . '<ul>' . $items . '</ul></nav>';
        return (string) preg_replace('~(\s*</main>)~', "\n    " . $list . '$1', $html, 1);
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
        preg_match_all('~(?:src|href)="assets/(js|css)/([A-Za-z0-9_.-]+\.(?:js|css))(?:\?[^"]*)?"~', $html, $found, PREG_SET_ORDER);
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
            if (isset(self::DEMO_JS_REWRITES[$name])) {
                $this->writeRewritten($from, $this->out . "/demo/assets/$kind/$name", self::DEMO_JS_REWRITES[$name]);
                continue;
            }
            $this->copyFile($from, $this->out . "/demo/assets/$kind/$name");
        }
    }

    /** @param array<string, string> $changes search => replacement; each search text must be in the file exactly once */
    private function writeRewritten(string $from, string $to, array $changes): void
    {
        $body = (string) file_get_contents($from);
        foreach ($changes as $search => $replace) {
            if (substr_count($body, $search) !== 1) {
                $this->errors[] = 'public/assets/js/' . basename($from) . ' changed: the demo build cannot find "' . strtok($search, "\n") . '" (see DEMO_JS_REWRITES)';
                continue;
            }
            $body = str_replace($search, $replace, $body);
        }
        file_put_contents($to, $body);
    }

    /**
     * SCRUM-127: the set-up wizard's options and the appliance catalogue, from the app's own classes,
     * so the demo offers the same place types, limits and appliances as the app. Prices and carbon
     * factor come from the seed, as on a fresh install.
     */
    private function writeSetupData(string $dataOut): void
    {
        if (!class_exists(\App\Services\SetupService::class) || !class_exists(\App\Devices\ApplianceCatalogue::class)) {
            $this->errors[] = 'the app classes are not loaded: run composer install (or composer dump-autoload)';
            return;
        }
        $seed = (string) @file_get_contents(dirname(__DIR__) . '/database/seed.sql');
        $setting = static function (string $key, float $default) use ($seed): float {
            return preg_match("~\\('" . preg_quote($key, '~') . "',\\s*'([0-9.]+)'~", $seed, $m) === 1 ? (float) $m[1] : $default;
        };
        $text = static fn (string $key, string $default): string => preg_match("~\\('" . $key . "',\\s*'([0-9:]+)'~", $seed, $m) === 1 ? $m[1] : $default;
        // The rows of the tariffs table: place type, class, name, flat, off-peak and peak price.
        preg_match_all("~\\('([A-Z_]+)',\\s*'([A-Z]+-[A-Z0-9]+)',\\s*'[^']*',\\s*([0-9.]+),\\s*([0-9.]+),\\s*([0-9.]+),~", $seed, $rows, PREG_SET_ORDER);
        $tariffs = [];
        foreach ($rows as $r) {
            $tariffs[$r[1]] = ['code' => $r[2], 'flat' => (float) $r[3], 'off_peak' => (float) $r[4], 'peak' => (float) $r[5]];
        }
        if ($tariffs === []) {
            $this->errors[] = 'database/seed.sql has no rows for the tariffs table: the demo has no prices';
        }
        $data = [
            'options' => [
                'place_types' => \App\Services\SetupService::PLACE_TYPES,
                'scopes' => \App\Services\SetupService::SCOPES,
                'unit_types' => \App\Services\SiteService::UNIT_TYPES,
                'room_types' => \App\Services\ZoneService::ALLOWED_TYPES,
                'days_per_month' => \App\Devices\EnergyEstimate::DAYS_PER_MONTH,
                'limits' => [
                    'floors' => \App\Services\SetupService::MAX_FLOORS,
                    'units_per_floor' => \App\Services\SetupService::MAX_UNITS_PER_FLOOR,
                    'rooms_per_unit' => \App\Services\SetupService::MAX_ROOMS_PER_UNIT,
                    'appliances_per_room' => \App\Services\SetupService::MAX_APPLIANCES_PER_ROOM,
                    'count' => \App\Services\SetupService::MAX_COUNT,
                    'hours' => \App\Services\SetupService::MAX_HOURS,
                    'devices' => \App\Services\SetupService::MAX_DEVICES,
                ],
            ],
            'tariffs' => $tariffs,
            'peak' => ['start' => $text('peak_start', '17:00'), 'end' => $text('peak_end', '23:00')],
            'carbon_factor_kg_per_kwh' => $setting('carbon_factor_kg_per_kwh', 0.55),
            'catalogue' => (new \App\Devices\ApplianceCatalogue())->toArray(),
        ];
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
        if ($json === false || str_contains($json, '@')) {
            $this->errors[] = 'the demo set-up data could not be written (or holds an @)';
            return;
        }
        $this->makeDir($dataOut);
        file_put_contents("$dataOut/" . self::DEMO_SETUP_FILE, $json);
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
            if (strtolower($el->tagName) === 'link' && strtolower($el->getAttribute('rel')) === 'canonical') {
                $this->checkCanonical($rel, trim($el->getAttribute('href')), $patterns);
                continue;
            }
            foreach (['href', 'src'] as $attr) {
                if ($el->hasAttribute($attr)) {
                    $this->checkUrl($rel, $attr, trim($el->getAttribute($attr)), $isAnchor && $attr === 'href', $patterns);
                }
            }
        }
    }

    /**
     * A canonical link is the one absolute address allowed outside an anchor: it must be this site's own,
     * and the page it names must be in the build.
     * @param array<string, string> $patterns
     */
    private function checkCanonical(string $rel, string $url, array $patterns): void
    {
        $this->scan("$rel (canonical $url)", $url, $patterns);
        if (!str_starts_with($url, self::SITE_URL . '/') || preg_match('~[?#\\\\]|\.\.~', $url) === 1) {
            $this->errors[] = "$rel: canonical link must be on " . self::SITE_URL . ": $url";
            return;
        }
        $path = substr($url, strlen(self::SITE_URL . '/'));
        $target = $path === '' || str_ends_with($path, '/') ? $path . 'index.html' : $path . '.html';
        if (!is_file($this->out . '/' . $target)) {
            $this->errors[] = "$rel: canonical link to a missing page: $url";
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
