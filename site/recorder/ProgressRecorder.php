<?php

declare(strict_types=1);

/**
 * Turns the merged pull requests of a GitHub repo into progress data (site/ARCHITECTURE.md, Progress).
 * Pure functions, except fetchClosedPulls which takes the HTTP call as a parameter so tests never hit the network.
 */
final class ProgressRecorder
{
    public const MAX_PAGES = 5;
    public const PER_PAGE = 100;
    private const KEY = '~\bSCRUM-\d+\b~';

    /**
     * Closed PRs into merged-only progress: tickets newest first, and a count of merges with no SCRUM key.
     * @param list<mixed> $pulls pull request objects as the REST API returns them
     * @return array{built_at: string, tickets: list<array{key: string, last_merged: string, titles: list<string>}>, other_count: int, merges: list<array{number: int, merged_at: string, title: string, keys: list<string>}>}
     */
    public static function summarize(array $pulls, string $builtAt): array
    {
        /** @var array<string, list<array{at: int, iso: string, title: string}>> $byKey */
        $byKey = [];
        $other = 0;
        $merges = [];
        foreach ($pulls as $pr) {
            if (!is_array($pr) || !isset($pr['merged_at']) || !is_string($pr['merged_at'])) {
                continue; // closed but not merged
            }
            $at = strtotime($pr['merged_at']);
            if ($at === false) {
                continue;
            }
            $rawTitle = is_string($pr['title'] ?? null) ? $pr['title'] : '';
            preg_match_all(self::KEY, $rawTitle, $m);
            $keys = array_values(array_unique($m[0]));
            if ($keys === []) {
                $other++;
                continue;
            }
            $entry = ['at' => $at, 'iso' => $pr['merged_at'], 'title' => self::sanitizeTitle($rawTitle)];
            foreach ($keys as $key) {
                $byKey[$key][] = $entry;
            }
            usort($keys, 'strnatcmp');
            $merges[] = [
                'number' => is_int($pr['number'] ?? null) ? $pr['number'] : 0,
                'merged_at' => $pr['merged_at'],
                'title' => $entry['title'],
                'keys' => $keys,
                '_at' => $at,
            ];
        }

        $tickets = [];
        foreach ($byKey as $key => $entries) {
            usort($entries, static fn (array $a, array $b): int => $b['at'] <=> $a['at']);
            $tickets[] = [
                'key' => (string) $key,
                'last_merged' => $entries[0]['iso'],
                'titles' => array_map(static fn (array $e): string => $e['title'], $entries),
                '_at' => $entries[0]['at'],
            ];
        }
        usort($tickets, static fn (array $a, array $b): int => $b['_at'] <=> $a['_at'] ?: strnatcmp($a['key'], $b['key']));
        $tickets = array_map(
            static fn (array $t): array => ['key' => $t['key'], 'last_merged' => $t['last_merged'], 'titles' => $t['titles']],
            $tickets
        );

        usort($merges, static fn (array $a, array $b): int => [$b['_at'], $b['number']] <=> [$a['_at'], $a['number']]);
        $merges = array_map(static function (array $m): array {
            unset($m['_at']);
            return $m;
        }, $merges);

        return ['built_at' => $builtAt, 'tickets' => $tickets, 'other_count' => $other, 'merges' => $merges];
    }

    /** First line only, with emails and URLs removed, whitespace collapsed. Escaping for HTML happens at build time. */
    public static function sanitizeTitle(string $title): string
    {
        $first = explode("\n", str_replace("\r", "\n", $title))[0];
        $first = (string) preg_replace('~[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}~', ' ', $first);
        $first = (string) preg_replace('~(https?://|www\.)\S*~i', ' ', $first);
        $first = (string) preg_replace('~[\x00-\x1F\x7F]+~', ' ', $first);
        $clean = trim((string) preg_replace('~\s+~', ' ', $first));
        return $clean === '' ? '(no title)' : $clean;
    }

    /**
     * Every closed PR of the repo into main, up to MAX_PAGES pages of PER_PAGE.
     * $getJson(url, headers) returns one decoded page (a list). The token, if any, goes only in the Authorization header.
     * @param callable(string, list<string>): mixed $getJson
     * @return list<mixed>
     */
    public static function fetchClosedPulls(string $repo, ?string $token, callable $getJson): array
    {
        if (preg_match('~^[A-Za-z0-9._-]+/[A-Za-z0-9._-]+$~', $repo) !== 1) {
            throw new \InvalidArgumentException('repo must look like owner/name');
        }
        $all = [];
        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $headers = [
                'Accept: application/vnd.github+json',
                'X-GitHub-Api-Version: 2022-11-28',
                'User-Agent: ecosync-site-recorder',
            ];
            if ($token !== null && $token !== '') {
                $headers[] = 'Authorization: Bearer ' . $token;
            }
            $url = 'https://api.github.com/repos/' . $repo . '/pulls?state=closed&base=main&per_page='
                . self::PER_PAGE . '&page=' . $page;
            $batch = $getJson($url, $headers);
            if (!is_array($batch) || !array_is_list($batch)) {
                throw new \RuntimeException('GitHub did not return a list of pull requests');
            }
            array_push($all, ...$batch);
            if (count($batch) < self::PER_PAGE) {
                break;
            }
        }
        return $all;
    }
}
