<?php
declare(strict_types=1);

namespace App\Services;

use App\Http\TextInput;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\ZoneRepository;

final class ZoneService
{
    private const ALLOWED_TYPES = ['CLASSROOM', 'LAB', 'OFFICE', 'HOME_ROOM', 'EV_BAY'];
    private const MAX_DESCRIPTION_LENGTH = 1000;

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
                "Cannot delete zone because it still has {$deviceCount} device(s)."
            );
        }

        $this->zones->delete($id);
    }

    /**
     * @param array<string, mixed> $input
     * @return array{0: string, 1: int, 2: string, 3: string}
     */
    private function validateInput(array $input): array
    {
        $name = trim(TextInput::get($input, 'name'));
        if ($name === '') {
            throw new ValidationException('Zone name is required.');
        }
        if (mb_strlen($name) > 100) {
            throw new ValidationException('Zone name must be 100 characters or fewer.');
        }

        $rawFloor = $input['floor'] ?? null;
        if (is_bool($rawFloor) || (!is_int($rawFloor) && !(is_string($rawFloor) && preg_match('/^-?\d+$/', $rawFloor)))) {
            throw new ValidationException('Floor must be an integer.');
        }
        $floor = (int) $rawFloor;

        $type = strtoupper(trim(TextInput::get($input, 'type')));
        if (!in_array($type, self::ALLOWED_TYPES, true)) {
            throw new ValidationException(
                'Invalid zone type. Allowed: ' . implode(', ', self::ALLOWED_TYPES) . '.'
            );
        }

        $description = trim(TextInput::get($input, 'description'));
        if (mb_strlen($description) > self::MAX_DESCRIPTION_LENGTH) {
            throw new ValidationException(
                'Description must be ' . self::MAX_DESCRIPTION_LENGTH . ' characters or fewer.'
            );
        }

        return [$name, $floor, $type, $description];
    }
}
