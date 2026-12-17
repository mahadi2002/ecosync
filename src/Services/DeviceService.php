<?php
declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\DeviceRepository;

final class DeviceService
{
    private const ALLOWED_CATEGORIES = ['HVAC', 'LIGHTING', 'EV_CHARGER', 'IT_LOAD'];
    private const ALLOWED_PRIORITIES = ['HIGH', 'LOW'];

    private DeviceRepository $devices;

    public function __construct(?DeviceRepository $devices = null)
    {
        $this->devices = $devices ?? new DeviceRepository();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(?int $zoneId = null): array
    {
        if ($zoneId !== null && !$this->devices->zoneExists($zoneId)) {
            throw new NotFoundException('Zone not found.');
        }

        return $this->devices->findAll($zoneId);
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed>|User $actor
     * @return array<string, mixed>
     */
    public function create(array $input, array|User $actor): array
    {
        $role = $this->extractRole($actor);
        $isSuperAdmin = $role === 'SUPER_ADMIN';

        if (!$isSuperAdmin && array_key_exists('safety_critical', $input) && (bool) $input['safety_critical']) {
            throw new ForbiddenException('Only Super Admin can set safety_critical.');
        }

        [$zoneId, $name, $category, $ratedWatt, $priority] = $this->validateInput($input);

        if (!$this->devices->zoneExists($zoneId)) {
            throw new NotFoundException('Selected zone does not exist.');
        }

        $safetyCritical = $isSuperAdmin ? (int) (bool) ($input['safety_critical'] ?? false) : 0;

        $id = $this->devices->create($zoneId, $name, $category, $ratedWatt, $priority, $safetyCritical);

        return $this->devices->findById($id) ?? [];
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed>|User $actor
     * @return array<string, mixed>
     */
    public function update(int $id, array $input, array|User $actor): array
    {
        $existing = $this->devices->findById($id);
        if ($existing === null) {
            throw new NotFoundException('Device not found.');
        }

        $role = $this->extractRole($actor);
        $isSuperAdmin = $role === 'SUPER_ADMIN';

        [$zoneId, $name, $category, $ratedWatt, $priority] = $this->validateInput($input);

        if (!$this->devices->zoneExists($zoneId)) {
            throw new NotFoundException('Selected zone does not exist.');
        }

        if (array_key_exists('safety_critical', $input)) {
            $requestedSafety = (bool) $input['safety_critical'];
            $currentSafety = (bool) $existing['safety_critical'];
            if (!$isSuperAdmin && $requestedSafety !== $currentSafety) {
                throw new ForbiddenException('Only Super Admin can change safety_critical.');
            }
            $safetyCritical = $isSuperAdmin ? (int) $requestedSafety : (int) $currentSafety;
        } else {
            $safetyCritical = (int) (bool) $existing['safety_critical'];
        }

        $this->devices->update($id, $zoneId, $name, $category, $ratedWatt, $priority, $safetyCritical);

        return $this->devices->findById($id) ?? [];
    }

    public function delete(int $id): void
    {
        $existing = $this->devices->findById($id);
        if ($existing === null) {
            throw new NotFoundException('Device not found.');
        }

        $this->devices->delete($id);
    }

    /**
     * @param array<string, mixed>|User $actor
     */
    private function extractRole(array|User $actor): string
    {
        if (is_array($actor)) {
            return strtoupper((string) ($actor['role'] ?? ''));
        }

        if (property_exists($actor, 'role')) {
            return strtoupper((string) $actor->role);
        }

        if (method_exists($actor, 'getRole')) {
            return strtoupper((string) $actor->getRole());
        }

        return '';
    }

    /**
     * @param array<string, mixed> $input
     * @return array{0: int, 1: string, 2: string, 3: int, 4: string}
     */
    private function validateInput(array $input): array
    {
        $rawZoneId = $input['zone_id'] ?? null;
        if (!is_int($rawZoneId) && !(is_string($rawZoneId) && ctype_digit($rawZoneId))) {
            throw new ValidationException('A valid zone_id is required.');
        }
        $zoneId = (int) $rawZoneId;
        if ($zoneId <= 0) {
            throw new ValidationException('A valid zone_id is required.');
        }

        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '') {
            throw new ValidationException('Device name is required.');
        }
        if (mb_strlen($name) > 100) {
            throw new ValidationException('Device name must be 100 characters or fewer.');
        }

        $category = strtoupper(trim((string) ($input['category'] ?? '')));
        if (!in_array($category, self::ALLOWED_CATEGORIES, true)) {
            throw new ValidationException(
                'Invalid category. Allowed: ' . implode(', ', self::ALLOWED_CATEGORIES) . '.'
            );
        }

        $rawWatt = $input['rated_watt'] ?? null;
        if (is_bool($rawWatt) || (!is_int($rawWatt) && !(is_string($rawWatt) && preg_match('/^\d+$/', $rawWatt)))) {
            throw new ValidationException('rated_watt must be a whole number from 1 to 20000.');
        }
        $ratedWatt = (int) $rawWatt;
        if ($ratedWatt < 1 || $ratedWatt > 20000) {
            throw new ValidationException('rated_watt must be a whole number from 1 to 20000.');
        }

        $priority = strtoupper(trim((string) ($input['priority'] ?? 'LOW')));
        if (!in_array($priority, self::ALLOWED_PRIORITIES, true)) {
            throw new ValidationException('Invalid priority. Allowed: HIGH, LOW.');
        }

        return [$zoneId, $name, $category, $ratedWatt, $priority];
    }
}
