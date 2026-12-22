<?php
declare(strict_types=1);

namespace App\Services;

use App\Env;
use App\Devices\DeviceDrivers;
use App\Exceptions\NotFoundException;
use App\Models\User;
use App\Repositories\DeviceStateRepository;
use App\Repositories\UserRepository;
use PDO;
use Throwable;

/**
 * The public demo account (CR-001, SCRUM-102). DEMO_EMAIL in .env names it; empty turns it off.
 * It is an ordinary User with no Space of its own (CR-002): it watches the UIU Space, switches its normal
 * devices and checks in to rooms, and the safety rule and the role checks apply to it as to anyone. It signs in with one button
 * and no password, and every night bin/demo-reset.php puts the devices back (the snapshot).
 * It may not add or change zones and devices, nor switch a device with a real driver.
 */
final class DemoAccountService
{
    public function __construct(private readonly UserRepository $users, private readonly PDO $pdo)
    {
    }

    public static function email(): string
    {
        return strtolower(trim(Env::get('DEMO_EMAIL')));
    }

    public static function isDemo(?User $user): bool
    {
        return $user !== null && self::email() !== '' && strtolower($user->email) === self::email();
    }

    /** The demo user, only if configured, active and an ordinary User (never an account manager). */
    public function user(): ?User
    {
        if (self::email() === '') {
            return null;
        }
        $user = $this->users->findByEmail(self::email());
        return $user !== null && $user->isActive() && $user->role === User::USER ? $user : null;
    }

    public function signInUser(): User
    {
        return $this->user() ?? throw new NotFoundException('There is no demo account on this server');
    }

    /** Creates the demo user if missing and records the devices as they are now. Returns the user's id. */
    public function setUp(): int
    {
        if (self::email() === '') {
            throw new NotFoundException('Set DEMO_EMAIL in .env first');
        }
        $user = $this->users->findByEmail(self::email());
        if ($user !== null && $user->role !== User::USER) {
            throw new NotFoundException('DEMO_EMAIL belongs to a Super Admin or an Admin: choose another address');
        }
        $id = $user !== null ? $user->id : $this->users->create(
            'Demo Operator',
            self::email(),
            AuthService::hashPassword(bin2hex(random_bytes(32))), // nobody knows it: the button signs in
            User::USER,
            User::ACTIVE
        );
        $this->transaction(function (): void {
            $this->pdo->exec('DELETE FROM demo_snapshot');
            $this->pdo->exec('INSERT INTO demo_snapshot (device_id, state, override_until) SELECT id, state, override_until FROM devices');
        });
        return $id;
    }

    /**
     * Puts every device back as the snapshot has it, so the next visitor finds the floor as the demo
     * started. Each change goes through the logged state change (source MANUAL, no user) and the
     * device's driver, so a real plug is switched too and Live activity shows why. Occupancy is left
     * alone: QR check-ins carry no author, and real people's check-ins must stay.
     *
     * @return array{devices: int}
     */
    public function reset(): array
    {
        $states = new DeviceStateRepository($this->pdo, DeviceDrivers::listener($this->pdo));
        $rows = $this->pdo->query(
            'SELECT d.id, d.state, s.state AS wanted, s.override_until
             FROM devices d JOIN demo_snapshot s ON s.device_id = d.id
             WHERE d.state <> s.state OR NOT (d.override_until <=> s.override_until)'
        )->fetchAll();
        $changed = 0;
        $override = $this->pdo->prepare('UPDATE devices SET override_until = ? WHERE id = ?');
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            if ($row['state'] !== $row['wanted'] && $states->changeState($id, (string) $row['state'], (string) $row['wanted'], 'MANUAL', null, null, true)) {
                $changed++;
            }
            $override->execute([$row['override_until'], $id]);
        }
        return ['devices' => $changed];
    }

    private function transaction(callable $work): void
    {
        $this->pdo->beginTransaction();
        try {
            $work();
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }
}
