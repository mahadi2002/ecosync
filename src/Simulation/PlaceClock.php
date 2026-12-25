<?php
declare(strict_types=1);

namespace App\Simulation;

use App\AppMode;
use App\Repositories\SiteRepository;

/**
 * Which clock a place follows (CR-007). There are two, the two rows of sim_state:
 *  - UIU (id 1): the simulated day of the UIU building, the default site. Its owner plays, pauses and resets it.
 *  - REAL (id 2): the real time of day, for every other place. Nobody can play, pause or reset it.
 * With APP_MODE=live the building runs on the real time too, so then every place follows the first row.
 *
 * places() and idSql() are SQL made of fixed text and integers only, so they are safe inside a query.
 */
final class PlaceClock
{
    public const UIU = 1;
    public const REAL = 2;

    /** @param bool $shared live mode: this one clock is for every place */
    private function __construct(public readonly int $id, private readonly bool $shared)
    {
    }

    /** The building's clock. $live: null reads APP_MODE; in live mode it is the clock of every place. */
    public static function uiu(?bool $live = null): self
    {
        return new self(self::UIU, $live ?? AppMode::isLive());
    }

    public static function real(): self
    {
        return new self(self::REAL, false);
    }

    /** The real clock of the other places, next to the building's simulated one. */
    public function isReal(): bool
    {
        return $this->id === self::REAL;
    }

    /** A condition for a WHERE clause: $siteColumn is a place that follows this clock. */
    public function places(string $siteColumn): string
    {
        return $this->shared ? '1 = 1' : "$siteColumn " . ($this->isReal() ? '<>' : '=') . ' ' . SiteRepository::DEFAULT_SITE_SQL;
    }

    /** The sim_state id of the clock that the place in $siteColumn follows. */
    public static function idSql(string $siteColumn, ?bool $live = null): string
    {
        return ($live ?? AppMode::isLive()) ? (string) self::UIU
            : "IF($siteColumn = " . SiteRepository::DEFAULT_SITE_SQL . ', ' . self::UIU . ', ' . self::REAL . ')';
    }
}
