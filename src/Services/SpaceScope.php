<?php
declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Http\Session;
use App\Models\User;
use App\Repositories\PlaceShareRepository;
use App\Repositories\SiteRepository;
use PDO;

/**
 * Which Spaces (sites) a request may see (CR-002, OWASP A01). A User sees the Spaces they own (sites.created_by)
 * or one that its owner shares with them (place_members);
 * the Super Admin and Admins see none, because they manage accounts and never a Space's data. The public demo
 * account (CR-001) watches the UIU Space, the default site, without owning it.
 *
 * The owner of the default site (UIU campus) is the building operator: they run the shared simulation clock,
 * the rules, sensor keys and the savings run.
 *
 * Repositories put sql() into their WHERE clause, so a row outside the scope never leaves the database. Jobs,
 * the public Eco Board and the tests use everything().
 */
final class SpaceScope
{
    /**
     * @param list<int>|null $siteIds null: every site
     * @param array{site_id: int, name: string, owner: string, can_switch: bool}|null $shared
     */
    private function __construct(private readonly ?array $siteIds, private readonly bool $operator, private readonly ?array $shared = null)
    {
    }

    /** Every site, for the simulation, the cron jobs, the public Eco Board and the tests. */
    public static function everything(): self
    {
        return new self(null, true);
    }

    /** @param list<int> $siteIds */
    public static function sites(array $siteIds, bool $operator = false): self
    {
        return new self(array_values(array_unique(array_map('intval', $siteIds))), $operator);
    }

    /**
     * What the pages show. A User looks at their own places, or at one place somebody shares with them (api/sharing.php):
     * never both at once, so the totals of two households are never added up. Without a place of their own it is the first
     * shared one.
     */
    public static function of(User $user, ?PDO $pdo = null): self
    {
        $pdo ??= Database::connection();
        $own = self::owned($user, $pdo);
        $wanted = Session::viewed();
        if ($user->isAccountManager() || !$user->isActive() || ($wanted === null && $own->siteIds !== [])) {
            return $own;
        }
        $shared = (new PlaceShareRepository($pdo))->sharedWith($user->id);
        foreach ($shared as $place) {
            if ($place['site_id'] === $wanted) {
                return new self([$place['site_id']], false, $place);
            }
        }
        return $own->siteIds === [] && $shared !== [] ? new self([$shared[0]['site_id']], false, $shared[0]) : $own;
    }

    /** The User's own places only, for what is theirs alone: the budget and its warnings, and who runs the UIU building. */
    public static function owned(User $user, ?PDO $pdo = null): self
    {
        if ($user->isAccountManager() || !$user->isActive()) {
            return new self([], false);
        }
        $stmt = ($pdo ?? Database::connection())->prepare(
            'SELECT id, created_by, id = ' . SiteRepository::DEFAULT_SITE_SQL . ' AS is_default
             FROM sites WHERE parked_for IS NULL AND (created_by = ? OR id = ' . SiteRepository::DEFAULT_SITE_SQL . ') ORDER BY id' // CR-005: not the rooms set aside
        );
        $stmt->execute([$user->id]);
        $ids = [];
        $operator = false;
        $demo = DemoAccountService::isDemo($user);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $owns = $row['created_by'] !== null && (int) $row['created_by'] === $user->id;
            $default = (int) $row['is_default'] === 1;
            if ($owns || ($default && $demo)) {
                $ids[] = (int) $row['id'];
            }
            $operator = $operator || ($owns && $default);
        }
        return new self($ids, $operator);
    }

    /** @return array{site_id: int, name: string, owner: string, can_switch: bool}|null the shared place this is, null: the User's own places */
    public function shared(): ?array
    {
        return $this->shared;
    }

    /** True for everything(): no site is left out. */
    public function isEverything(): bool
    {
        return $this->siteIds === null;
    }

    public function includes(?int $siteId): bool
    {
        return $this->siteIds === null || ($siteId !== null && in_array($siteId, $this->siteIds, true));
    }

    /** The owner of the UIU Space (the default site): runs the clock, the rules, sensor keys and the savings run. */
    public function isOperator(): bool
    {
        return $this->operator;
    }

    /**
     * A condition for a WHERE clause: $column (a site id column) is one of the Spaces. Built from integers only,
     * so it is safe to put into SQL. A row whose $column is NULL is outside every scope but everything().
     */
    public function sql(string $column): string
    {
        if ($this->siteIds === null) {
            return '1 = 1';
        }
        if ($this->siteIds === []) {
            return '0 = 1';
        }
        return $column . ' IN (' . implode(', ', array_map('intval', $this->siteIds)) . ')';
    }
}
