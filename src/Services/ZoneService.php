<?php
declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\ZoneRepository;

final class ZoneService
{
    private const ALLOWED_TYPES = ['CLASSROOM', 'LAB', 'OFFICE', 'HOME_ROOM', 'EV_BAY'];

    private ZoneRepository $zones;

    public function __construct(?ZoneRepository $zones = null)
    {
        $this->zones = $zones ?? new ZoneRepository();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        return $this->zones->findAllWithDeviceCount();
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function create(array $input): array
    {
        [$name, $floor, $type, $description] = $this->validateInput($input);

        if ($this->zones->findByName($name) !== null) {
            throw new ConflictException("A zone named \"{$name}\" already exists.");
        }

        $qrToken = bin2hex(random_bytes(16));

        $id = $this->zones->create($name, $floor, $type, $description, $qrToken);

        return $this->zones->findById($id) ?? [];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function update(int $id, array $input): array
    {
        $existing = $this->zones->findById($id);
        if ($existing === null) {
            throw new NotFoundException('Zone not found.');
        }

        [$name, $floor, $type, $description] = $this->validateInput($input);

        $sameName = $this->zones->findByName($name);
        if ($sameName !== null && (int) $sameName['id'] !== $id) {
            throw new ConflictException("A zone named \"{$name}\" already exists.");
        }

        $this->zones->update($id, $name, $floor, $type, $description);

        return $this->zones->findById($id) ?? [];
    }

    public function delete(int $id): void
    {
        $existing = $this->zones->findById($id);
        if ($existing === null) {
            throw new NotFoundException('Zone not found.');
        }

        $deviceCount = $this->zones->countDevices($id);
        if ($deviceCount > 0) {
            throw new ConflictException(
                "Cannot delete this zone because it still has {$deviceCount} device(s)."
            );
        }

        $this->zones->delete($id);
    }

    /**
     * @param array<string, mixed> $input
     * @return array{0: string, 1: string, 2: string, 3: string|null}
     */
    private function validateInput(array $input): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        $floor = trim((string) ($input['floor'] ?? ''));
        $type = strtoupper(trim((string) ($input['type'] ?? '')));
        $rawDesc = isset($input['description']) ? trim((string) $input['description']) : '';
        $description = $rawDesc === '' ? null : $rawDesc;

        if ($name === '') {
            throw new ValidationException('Zone name is required.');
        }
        if (mb_strlen($name) > 100) {
            throw new ValidationException('Zone name must be 100 characters or fewer.');
        }

        if ($floor === '') {
            throw new ValidationException('Floor is required.');
        }
        if (mb_strlen($floor) > 20) {
            throw new ValidationException('Floor must be 20 characters or fewer.');
        }

        if (!in_array($type, self::ALLOWED_TYPES, true)) {
            throw new ValidationException('Invalid zone type. Allowed: ' . implode(', ', self::ALLOWED_TYPES) . '.');
        }

        return [$name, $floor, $type, $description];
    }
}
