<?php
declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\UserRepository;
use PDO;
use Throwable;

/**
 * Gives a Space an owner (CR-002), for bin/assign-space-owner.php: the one-time step that makes the UIU account,
 * which signed up and was approved like anyone else, the owner of the UIU campus site and so the building operator.
 * Only an ACTIVE User can own a Space: never the Super Admin, an Admin or the public demo account. Safe to run twice:
 * a second run with the same account changes nothing. A Space that already has another owner keeps it unless
 * $replace is true; then the sensor keys the old owner knows stop working in the same transaction.
 */
final class SpaceOwnerService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return string what happened, in one sentence */
    public function assign(string $email, int $siteId, bool $replace = false): string
    {
        $email = strtolower(trim($email));
        $user = (new UserRepository($this->pdo))->findByEmail($email)
            ?? throw new NotFoundException("No account with the email $email. Sign it up and approve it first");
        if ($user->role !== User::USER) {
            throw new ValidationException("$email is " . ($user->isSuperAdmin() ? 'the Super Admin' : 'an Admin')
                . ' account. Account managers never own a Space: use an ordinary User account');
        }
        if (!$user->isActive()) {
            throw new ValidationException("$email is not active ({$user->status}). Approve or reactivate it on the Users page first");
        }
        if (DemoAccountService::isDemo($user)) {
            throw new ValidationException("$email is the public demo account, which cannot own a Space");
        }
        $stmt = $this->pdo->prepare('SELECT s.name, s.created_by, u.email AS owner_email FROM sites s LEFT JOIN users u ON u.id = s.created_by WHERE s.id = ?');
        $stmt->execute([$siteId]);
        $site = $stmt->fetch(PDO::FETCH_ASSOC) ?: throw new NotFoundException("There is no site with the id $siteId");
        $name = (string) $site['name'];
        $current = $site['created_by'] === null ? null : (int) $site['created_by'];
        if ($current === $user->id) {
            return "$email already owns site $siteId ($name). Nothing changed.";
        }
        if ($current !== null && !$replace) {
            throw new ConflictException("Site $siteId ($name) already belongs to {$site['owner_email']}. Run again with --replace to give it to $email");
        }
        $this->pdo->beginTransaction();
        try {
            $update = $this->pdo->prepare('UPDATE sites SET created_by = ? WHERE id = ? AND created_by <=> ?');
            $update->execute([$user->id, $siteId, $current]);
            if ($update->rowCount() !== 1) {
                throw new ConflictException('The site changed a moment ago. Run the script again');
            }
            // CR-005: what is set aside from the place goes with it.
            $this->pdo->prepare('UPDATE sites SET created_by = ? WHERE parked_for = ?')->execute([$user->id, $siteId]);
            $stopped = $current === null ? 0 : $this->revokeSensorKeys($siteId);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
        if ($current === null) {
            return "Site $siteId ($name) had no owner; it now belongs to $email (user #{$user->id}).";
        }
        $keys = $stopped === 1 ? '1 sensor key was' : "$stopped sensor keys were";
        return "Site $siteId ($name) belonged to {$site['owner_email']}; it now belongs to $email (user #{$user->id}). "
            . "$keys revoked: make new ones on the Rooms page. The rooms' printed QR codes still work and the old owner may know them: "
            . 'use New QR code on the Rooms page where that matters.';
    }

    /** Every working key of the place's devices and rooms, set aside or not; returns how many. */
    private function revokeSensorKeys(int $siteId): int
    {
        $stmt = $this->pdo->prepare(
            'UPDATE sensor_keys k LEFT JOIN devices d ON d.id = k.device_id JOIN zones z ON z.id = COALESCE(k.zone_id, d.zone_id)
             JOIN sites s ON s.id = z.site_id
             SET k.revoked_at = NOW() WHERE (s.id = ? OR s.parked_for = ?) AND k.revoked_at IS NULL'
        );
        $stmt->execute([$siteId, $siteId]);
        return $stmt->rowCount();
    }
}
