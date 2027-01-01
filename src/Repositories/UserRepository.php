<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Exceptions\ConflictException;
use App\Exceptions\EmailTakenException;
use App\Models\User;
use PDO;
use PDOException;

class UserRepository
{
    private const COLUMNS = 'id, full_name, email, password_hash, role, status, created_at, last_login_at, username, email_verified_at, monthly_budget_bdt, notify_email, session_version, totp_secret IS NOT NULL AS code_on';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function findById(int $id): ?User
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $shared = $row['role'] === User::USER ? (new PlaceShareRepository($this->pdo))->sharedWith($id) : [];
        $row['switches'] = array_column(array_filter($shared, static fn (array $p): bool => $p['can_switch']), 'site_id');
        return User::fromRow($row);
    }

    public function findByEmail(string $email): ?User
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $row = $stmt->fetch();
        return $row ? User::fromRow($row) : null;
    }

    /** CR-006: by email if it has an @, otherwise by user name. Plain ASCII only, so "ü" never finds "u". */
    public function findByLogin(string $login): ?User
    {
        $login = strtolower(trim($login));
        if (str_contains($login, '@')) {
            return filter_var($login, FILTER_VALIDATE_EMAIL) === false ? null : $this->findByEmail($login);
        }
        if (preg_match('/^[a-z0-9._-]{3,30}$/D', $login) !== 1) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM users WHERE username = ?');
        $stmt->execute([$login]);
        $row = $stmt->fetch();
        return $row ? User::fromRow($row) : null;
    }

    public function updateName(int $id, string $name): void
    {
        $this->pdo->prepare('UPDATE users SET full_name = ? WHERE id = ?')->execute([$name, $id]);
    }

    /** True when an active Super Admin or Admin other than $exceptId has this name; case, spaces and invisible characters do not count. */
    public function managerHasName(string $name, int $exceptId): bool
    {
        $plain = static fn (string $text): string => mb_strtolower((string) preg_replace('/[\p{Z}\s\p{Cf}]+/u', '', $text));
        $stmt = $this->pdo->prepare("SELECT full_name FROM users WHERE role IN ('SUPER_ADMIN', 'ADMIN') AND status = 'ACTIVE' AND id <> ?");
        $stmt->execute([$exceptId]);
        return in_array($plain($name), array_map($plain, $stmt->fetchAll(PDO::FETCH_COLUMN)), true);
    }

    public function setNotifyEmail(int $id, bool $on): void
    {
        $this->pdo->prepare('UPDATE users SET notify_email = ? WHERE id = ?')->execute([(int) $on, $id]);
    }

    public function updateUsername(int $id, string $username): void
    {
        try {
            $this->pdo->prepare('UPDATE users SET username = ? WHERE id = ?')->execute([$username, $id]);
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) !== 1062) {
                throw $e;
            }
            throw new ConflictException('This user name is taken');
        }
    }

    /** The owner opened a link sent to $email, so it is theirs: it becomes the account's email. */
    public function markVerified(int $id, string $email): void
    {
        try {
            $this->pdo->prepare('UPDATE users SET email = ?, email_verified_at = NOW() WHERE id = ?')->execute([$email, $id]);
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) !== 1062) {
                throw $e;
            }
            throw new ConflictException('This email is already registered');
        }
    }

    /** A sign-up whose address is confirmed. False if somebody decided about the account meanwhile. */
    public function activatePending(int $id): bool
    {
        $stmt = $this->pdo->prepare("UPDATE users SET status = 'ACTIVE' WHERE id = ? AND status = 'PENDING' AND role = 'USER'");
        $stmt->execute([$id]);
        return $stmt->rowCount() === 1;
    }

    /** Returns the new ID. The UNIQUE indexes decide, so two signups at once cannot both win. */
    public function create(string $fullName, string $email, string $passwordHash, string $role, string $status, ?string $username = null): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO users (full_name, email, password_hash, role, super_admin_flag, status, username) VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        try {
            $stmt->execute([$fullName, $email, $passwordHash, $role, $role === User::SUPER_ADMIN ? 1 : null, $status, $username]);
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) !== 1062) { // 1062 = duplicate entry
                throw $e;
            }
            throw match (true) {
                str_contains($e->getMessage(), 'uk_users_super_admin') => new ConflictException('A Super Admin already exists'),
                str_contains($e->getMessage(), 'uk_users_username') => new ConflictException('Try again: that user name was just taken'),
                default => new EmailTakenException(),
            };
        }
        return (int) $this->pdo->lastInsertId();
    }

    public function superAdminExists(): bool
    {
        return (bool) $this->pdo->query('SELECT EXISTS (SELECT 1 FROM users WHERE super_admin_flag = 1)')->fetchColumn();
    }

    /**
     * Pending accounts first, then by name.
     *
     * @return list<User>
     */
    public function all(): array
    {
        $rows = $this->pdo->query(
            'SELECT ' . self::COLUMNS . " FROM users ORDER BY status = 'PENDING' DESC, full_name, id"
        )->fetchAll();
        return array_map(User::fromRow(...), $rows);
    }

    /**
     * False if the status was not $from any more, for example after a click in another tab. Switching an account off
     * also ends its sessions for good, so none comes back when the account is switched on again.
     */
    public function changeStatus(int $id, string $from, string $to): bool
    {
        $stmt = $this->pdo->prepare('UPDATE users SET status = ?, session_version = session_version + ? WHERE id = ? AND status = ?');
        $stmt->execute([$to, (int) ($to === User::INACTIVE), $id, $from]);
        return $stmt->rowCount() === 1;
    }

    /** CR-002: an account manager promotes a User to Admin or back. False if the role was not $from any more. */
    public function changeRole(int $id, string $from, string $to): bool
    {
        $stmt = $this->pdo->prepare('UPDATE users SET role = ? WHERE id = ? AND role = ? AND super_admin_flag IS NULL');
        $stmt->execute([$to, $id, $from]);
        return $stmt->rowCount() === 1;
    }

    /** CR-002: the time of the last successful sign-in, for the Users page. */
    public function recordLogin(int $id): void
    {
        $this->pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$id]);
    }

    /**
     * CR-002: what an account manager may know about each account without opening its Spaces: how many Spaces it
     * owns and how many rooms they hold. Never their names or contents.
     *
     * @return array<int, array{spaces: int, rooms: int}> user id => counts, only for users who own a Space
     */
    public function spaceCounts(): array
    {
        $rows = $this->pdo->query(
            'SELECT s.created_by AS user_id, COUNT(DISTINCT s.id) AS spaces, COUNT(z.id) AS rooms
             FROM sites s LEFT JOIN zones z ON z.site_id = s.id
             WHERE s.created_by IS NOT NULL AND s.parked_for IS NULL GROUP BY s.created_by'
        )->fetchAll();
        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row['user_id']] = ['spaces' => (int) $row['spaces'], 'rooms' => (int) $row['rooms']];
        }
        return $counts;
    }

    /** False if no account has this email. */
    public function updatePassword(string $email, string $passwordHash): bool
    {
        $stmt = $this->pdo->prepare('UPDATE users SET password_hash = ? WHERE email = ?');
        $stmt->execute([$passwordHash, $email]);
        return $stmt->rowCount() === 1;
    }

    public function setMonthlyBudget(int $id, ?int $bdt): void
    {
        // Another budget starts its warnings again (BudgetAlerts); the same one saved twice does not.
        $this->pdo->prepare('UPDATE users SET budget_alert_level = IF(monthly_budget_bdt <=> ?, budget_alert_level, 0),
            budget_alert_seen = IF(monthly_budget_bdt <=> ?, budget_alert_seen, 0), monthly_budget_bdt = ? WHERE id = ?')->execute([$bdt, $bdt, $bdt, $id]);
    }

    /** The owner of the default site (the UIU campus), which the scenarios need. */
    public function defaultSiteOwner(): ?int
    {
        $owner = $this->pdo->query('SELECT created_by FROM sites WHERE id = ' . SiteRepository::DEFAULT_SITE_SQL)->fetchColumn();
        return is_numeric($owner) ? (int) $owner : null;
    }

    /**
     * Deletes the account with its places: rooms, devices, readings, alerts, schedules, reports and links. The
     * foreign keys keep a place from vanishing by accident (RESTRICT), so its parts go in order. What the person did
     * elsewhere (a rule, an announcement) stays without their name; the audit trail keeps the name, the account number
     * and a masked email, which is what public/privacy.html says.
     *
     * The account is switched off first and its long history goes in small steps, so other people's places never wait
     * for a large delete. The rest, with the audit line, is one transaction; if it fails, the account is as it was,
     * apart from the history already removed.
     *
     * @param ?int $actorId who deletes it; null when the person does it themselves
     * @return bool false when the account was already gone (a second click)
     */
    public function deleteWithPlaces(int $id, ?int $actorId = null): bool
    {
        $user = $this->findById($id);
        if ($user === null) {
            return false;
        }
        $this->pdo->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([User::INACTIVE, $id]);
        try {
            $this->deleteHistory($id);
            $this->pdo->beginTransaction();
            // Nobody adds a place for a locked account, so the list below stays complete.
            $lock = $this->pdo->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE');
            $lock->execute([$id]);
            if ($lock->fetchColumn() === false) {
                $this->pdo->rollBack();
                return false;
            }
            $sites = $this->siteIdsOf($id);
            if ($sites !== '') {
                $this->pdo->query("SELECT id FROM sites WHERE id IN ($sites) FOR UPDATE")->fetchAll();
                $this->pdo->exec("DELETE d FROM devices d JOIN zones z ON z.id = d.zone_id WHERE z.site_id IN ($sites)");
                foreach (['zones', 'units', 'floors'] as $table) {
                    $this->pdo->exec("DELETE FROM $table WHERE site_id IN ($sites)");
                }
                $this->pdo->exec("DELETE FROM sites WHERE id IN ($sites) AND parked_for IS NOT NULL"); // rooms set aside (CR-005)
                $this->pdo->exec("DELETE FROM sites WHERE id IN ($sites)");
            }
            foreach (['actor', 'target'] as $who) {
                $this->pdo->prepare("UPDATE account_events e JOIN users u ON u.id = e.{$who}_user_id SET e.{$who}_name = CONCAT(LEFT(u.full_name, 80), ' (account ', u.id, ')') WHERE u.id = ?")->execute([$id]);
            }
            if (!$user->isAccountManager()) { // an earlier name matters only for somebody who acted on other accounts
                $this->pdo->prepare("UPDATE account_events SET detail = NULL WHERE action = 'RENAME' AND actor_user_id = ?")->execute([$id]);
            }
            (new AccountEventRepository($this->pdo))->record($actorId, null, $actorId === null ? 'SELF_DELETE' : 'DELETE', null, $user->fullName,
                self::maskedEmail($user->email) . ", account $id");
            $this->pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
            $this->pdo->commit();
            return true;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->pdo->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$user->status, $id]);
            throw $e;
        }
    }

    /** r***@gmail.com: enough to recognise a case when its person asks, not enough to write to them. */
    private static function maskedEmail(string $email): string
    {
        return mb_substr($email, 0, 1) . '***' . strrchr($email, '@');
    }

    /** The ids of the account's places, with its rooms set aside, for an SQL IN list; '' for none. */
    private function siteIdsOf(int $id): string
    {
        $stmt = $this->pdo->prepare('SELECT s.id FROM sites s LEFT JOIN sites p ON p.id = s.parked_for WHERE s.created_by = ? OR p.created_by = ?');
        $stmt->execute([$id, $id]);
        return implode(', ', array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
    }

    /** The tables that grow every minute, 5,000 rows at a time, each step on its own. */
    private function deleteHistory(int $id): void
    {
        $sites = $this->siteIdsOf($id);
        if ($sites === '') {
            return;
        }
        $zones = $this->pdo->query("SELECT id FROM zones WHERE site_id IN ($sites)")->fetchAll(PDO::FETCH_COLUMN);
        $devices = $this->pdo->query("SELECT d.id FROM devices d JOIN zones z ON z.id = d.zone_id WHERE z.site_id IN ($sites)")->fetchAll(PDO::FETCH_COLUMN);
        foreach ([
            'energy_readings' => ['device_id', $devices], 'meter_readings' => ['device_id', $devices], 'device_energy_hours' => ['device_id', $devices], 'device_state_log' => ['device_id', $devices],
            'occupancy_log' => ['zone_id', $zones], 'climate_readings' => ['zone_id', $zones],
            'site_energy_minutes' => ['site_id', explode(', ', $sites)],
        ] as $table => [$column, $ids]) {
            foreach (array_chunk(array_map('intval', $ids), 50) as $chunk) {
                $in = implode(', ', $chunk);
                do {
                    $rows = $this->pdo->exec("DELETE FROM $table WHERE $column IN ($in) LIMIT 5000");
                } while ($rows === 5000);
            }
        }
    }
}
