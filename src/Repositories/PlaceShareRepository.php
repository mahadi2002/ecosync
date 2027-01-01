<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;
use Throwable;

/** Who besides its owner uses a place (place_members), and the open invitations (place_invites). */
final class PlaceShareRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * The places other people share with this user. Not one whose owner's account is switched off or became a manager's, and
     * not rooms set aside (CR-005).
     *
     * @return list<array{site_id: int, name: string, owner: string, can_switch: bool}>
     */
    public function sharedWith(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT m.site_id, s.name, o.full_name AS owner, m.can_switch FROM place_members m
             JOIN sites s ON s.id = m.site_id JOIN users o ON o.id = s.created_by
             WHERE m.user_id = ? AND s.created_by <> m.user_id AND s.parked_for IS NULL AND o.status = 'ACTIVE' AND o.role = 'USER'
             ORDER BY s.name, m.site_id"
        );
        $stmt->execute([$userId]);
        return array_map(static fn (array $r): array => ['site_id' => (int) $r['site_id'], 'name' => (string) $r['name'], 'owner' => (string) $r['owner'],
            'can_switch' => (int) $r['can_switch'] === 1], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @return list<array{id: int, name: string}> */
    public function ownPlaces(int $userId): array
    {
        $stmt = $this->pdo->prepare('SELECT id, name FROM sites WHERE created_by = ? AND parked_for IS NULL ORDER BY id');
        $stmt->execute([$userId]);
        return array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'name' => (string) $r['name']], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @return list<array{user_id: int, name: string, can_switch: bool, joined_at: string}> */
    public function members(int $siteId): array
    {
        $stmt = $this->pdo->prepare('SELECT m.user_id, u.full_name, m.can_switch, m.joined_at FROM place_members m JOIN users u ON u.id = m.user_id
             JOIN sites s ON s.id = m.site_id WHERE m.site_id = ? AND NOT (m.user_id <=> s.created_by) ORDER BY u.full_name, m.user_id');
        $stmt->execute([$siteId]);
        return array_map(static fn (array $r): array => ['user_id' => (int) $r['user_id'], 'name' => (string) $r['full_name'],
            'can_switch' => (int) $r['can_switch'] === 1, 'joined_at' => (string) $r['joined_at']], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @return list<array{id: int, can_switch: bool, uses_left: int, expires_at: string}> */
    public function invites(int $siteId): array
    {
        $stmt = $this->pdo->prepare('SELECT id, can_switch, uses_left, expires_at FROM place_invites WHERE site_id = ? AND uses_left > 0 AND expires_at > NOW() ORDER BY id DESC');
        $stmt->execute([$siteId]);
        return array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'can_switch' => (int) $r['can_switch'] === 1,
            'uses_left' => (int) $r['uses_left'], 'expires_at' => (string) $r['expires_at']], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Also clears away every invitation that nobody can use any more. */
    public function addInvite(int $siteId, string $hash, bool $canSwitch, int $uses, int $days): void
    {
        $this->pdo->exec('DELETE FROM place_invites WHERE uses_left = 0 OR expires_at <= NOW()');
        $this->pdo->prepare('INSERT INTO place_invites (site_id, code_hash, can_switch, uses_left, expires_at) VALUES (?, ?, ?, ?, NOW() + INTERVAL ? DAY)')
            ->execute([$siteId, $hash, (int) $canSwitch, $uses, $days]);
    }

    /** Every open invitation of the place, or only those that let people switch. */
    public function withdrawInvites(int $siteId, bool $onlySwitching): void
    {
        $this->pdo->prepare('DELETE FROM place_invites WHERE site_id = ?' . ($onlySwitching ? ' AND can_switch = 1' : ''))->execute([$siteId]);
    }

    public function removeInvite(int $siteId, int $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM place_invites WHERE id = ? AND site_id = ?');
        $stmt->execute([$id, $siteId]);
        return $stmt->rowCount() === 1;
    }

    /** @return array{id: int, site_id: int, place: string, owner_id: int, owner: string, can_switch: bool}|null an invitation that works now */
    public function findInvite(string $hash, bool $lock = false): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT i.id, i.site_id, s.name, s.created_by, o.full_name, i.can_switch FROM place_invites i
             JOIN sites s ON s.id = i.site_id JOIN users o ON o.id = s.created_by
             WHERE i.code_hash = ? AND i.uses_left > 0 AND i.expires_at > NOW() AND s.parked_for IS NULL AND o.status = 'ACTIVE' AND o.role = 'USER'"
            . ($lock ? ' FOR UPDATE' : '')
        );
        $stmt->execute([$hash]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($r) ? ['id' => (int) $r['id'], 'site_id' => (int) $r['site_id'], 'place' => (string) $r['name'], 'owner_id' => (int) $r['created_by'],
            'owner' => (string) $r['full_name'], 'can_switch' => (int) $r['can_switch'] === 1] : null;
    }

    /**
     * Uses the invitation once. Somebody who is in already never loses a right by it, and uses it up only when it gives
     * them more. The row is locked, so two people cannot share its last use.
     *
     * @return array{site_id: int, place: string, full: bool}|null null: it stopped working in the meantime
     */
    public function join(string $hash, int $userId, int $maxMembers): ?array
    {
        $this->pdo->beginTransaction();
        try {
            $invite = $this->findInvite($hash, true);
            if ($invite === null || $invite['owner_id'] === $userId) {
                $this->pdo->rollBack();
                return null;
            }
            $stmt = $this->pdo->prepare('SELECT can_switch FROM place_members WHERE site_id = ? AND user_id = ?');
            $stmt->execute([$invite['site_id'], $userId]);
            $has = $stmt->fetchColumn();
            $full = $has === false && count($this->members($invite['site_id'])) >= $maxMembers;
            if (!$full && ($has === false || ((int) $has === 0 && $invite['can_switch']))) {
                $this->pdo->prepare('INSERT INTO place_members (site_id, user_id, can_switch) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE can_switch = VALUES(can_switch)')
                    ->execute([$invite['site_id'], $userId, (int) $invite['can_switch']]);
                $this->pdo->prepare('UPDATE place_invites SET uses_left = uses_left - 1 WHERE id = ?')->execute([$invite['id']]);
            }
            $this->pdo->commit();
            return ['site_id' => $invite['site_id'], 'place' => $invite['place'], 'full' => $full];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function setCanSwitch(int $siteId, int $userId, bool $canSwitch): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM place_members WHERE site_id = ? AND user_id = ?');
        $stmt->execute([$siteId, $userId]);
        if ($stmt->fetchColumn() === false) {
            return false;
        }
        $this->pdo->prepare('UPDATE place_members SET can_switch = ? WHERE site_id = ? AND user_id = ?')->execute([(int) $canSwitch, $siteId, $userId]);
        return true;
    }

    public function removeMember(int $siteId, int $userId): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM place_members WHERE site_id = ? AND user_id = ?');
        $stmt->execute([$siteId, $userId]);
        return $stmt->rowCount() === 1;
    }
}
