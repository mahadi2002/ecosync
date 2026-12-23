<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\RuleRepository;
use App\Services\RuleService;
use PHPUnit\Framework\Attributes\DataProvider;

/** SCRUM-27 / FR-11: rules API logic against the real schema. */
final class RuleServiceTest extends DatabaseTestCase
{
    private function svc(): RuleService
    {
        return new RuleService(new RuleRepository($this->pdo()));
    }

    /** CR-002: the building operator, the seeded UIU account that owns the UIU Space (site 1). */
    private function superAdmin(): User
    {
        return new User(2, 'UIU Building', 'uiu@ecosync.local', 'x', User::USER, User::ACTIVE, '2026-12-17 00:00:00');
    }

    /** An ordinary User who owns no Space: reads the rules, changes none. */
    private function operator(): User
    {
        return new User(999, 'Operator', 'op@ecosync.local', 'x', User::USER, User::ACTIVE, '2026-12-17 00:00:00');
    }

    public function testTheSuperAdminCannotChangeRulesAnyMore(): void
    {
        $this->expectException(ForbiddenException::class);
        $this->svc()->create($this->valid('By the Super Admin'), new User(1, 'EcoSync Super Admin', 'superadmin@ecosync.local', 'x', User::SUPER_ADMIN, User::ACTIVE, '2026-12-17 00:00:00'));
    }

    /** @return array<string, mixed> */
    private function valid(string $name = 'New rule'): array
    {
        return ['name' => $name, 'condition_key' => 'ZONE_EMPTY', 'action_key' => 'LIGHTS_OFF', 'priority' => 5, 'grace_minutes' => 10];
    }

    public function testListReturnsSeededRulesByPriority(): void
    {
        $rules = $this->svc()->list();
        self::assertCount(12, $rules); // 8 of FR-10 and SCRUM-77/90, the two solar and grid rules of CR-003, the two for the ACs of empty rooms
        self::assertSame([1, 2, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11], array_column($rules, 'priority'));
        self::assertTrue($rules[0]['enabled']);
    }

    public function testCreateSetsCreatedByAndDefaults(): void
    {
        $rule = $this->svc()->create($this->valid('Created rule'), $this->superAdmin());
        self::assertSame(2, $rule['created_by']);
        self::assertSame('Created rule', $rule['name']);
        self::assertTrue($rule['enabled']);
        self::assertSame(10, $rule['grace_minutes']);
    }

    public function testUpdateEditsFields(): void
    {
        $rule = $this->svc()->create($this->valid('To edit'), $this->superAdmin());
        $new = $this->svc()->update($rule['id'], ['name' => 'Edited', 'condition_key' => 'CARBON_HIGH', 'action_key' => 'PAUSE_EV_CHARGERS', 'priority' => 50, 'grace_minutes' => 0], $this->superAdmin());
        self::assertSame('Edited', $new['name']);
        self::assertSame('CARBON_HIGH', $new['condition_key']);
        self::assertSame(50, $new['priority']);
    }

    public function testEnableDisableAndPriority(): void
    {
        $id = $this->svc()->list()[0]['id'];
        self::assertFalse($this->svc()->setEnabled($id, false, $this->superAdmin())['enabled']);
        self::assertTrue($this->svc()->setEnabled($id, true, $this->superAdmin())['enabled']);
        $r = $this->svc()->setPriority($id, 77, $this->superAdmin());
        self::assertSame(77, $r['priority']);
        self::assertSame('CARBON_HIGH', $r['condition_key']); // untouched
        $this->svc()->setPriority($id, 1, $this->superAdmin());
    }

    public function testDuplicateNameIsConflictOnCreateAndUpdate(): void
    {
        try {
            $this->svc()->create($this->valid('Lights off in empty zones'), $this->superAdmin());
            self::fail('expected conflict');
        } catch (ConflictException) {
        }
        $other = $this->svc()->create($this->valid('Other rule'), $this->superAdmin());
        $this->expectException(ConflictException::class);
        $this->svc()->update($other['id'], ['name' => 'Lights off in empty zones'], $this->superAdmin());
    }

    public function testRenameToOwnNameIsAllowed(): void
    {
        $rule = $this->svc()->create($this->valid('Same name'), $this->superAdmin());
        self::assertSame('Same name', $this->svc()->update($rule['id'], ['priority' => 6], $this->superAdmin())['name']);
    }

    public function testUnknownIdIsNotFound(): void
    {
        $this->expectException(NotFoundException::class);
        $this->svc()->setEnabled(99999, true, $this->superAdmin());
    }

    public function testAdminOperatorCannotWrite(): void
    {
        $id = $this->svc()->list()[0]['id'];
        $calls = [
            fn () => $this->svc()->create($this->valid('Op rule'), $this->operator()),
            fn () => $this->svc()->update($id, $this->valid('Op edit'), $this->operator()),
            fn () => $this->svc()->setEnabled($id, false, $this->operator()),
            fn () => $this->svc()->setPriority($id, 9, $this->operator()),
        ];
        foreach ($calls as $call) {
            try {
                $call();
                self::fail('expected ForbiddenException');
            } catch (ForbiddenException) {
            }
        }
        self::assertTrue($this->svc()->list()[0]['enabled']);
        self::assertCount(0, array_filter($this->svc()->list(), fn ($r) => $r['name'] === 'Op rule'));
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function badInput(): array
    {
        $ok = ['name' => 'X rule', 'condition_key' => 'ZONE_EMPTY', 'action_key' => 'LIGHTS_OFF', 'priority' => 5, 'grace_minutes' => 0];
        return [
            'empty name' => [array_merge($ok, ['name' => '  '])],
            'long name' => [array_merge($ok, ['name' => str_repeat('a', 101)])],
            'unknown condition' => [array_merge($ok, ['condition_key' => 'MOON_FULL'])],
            'unknown action' => [array_merge($ok, ['action_key' => 'EXPLODE'])],
            'priority 0' => [array_merge($ok, ['priority' => 0])],
            'priority 101' => [array_merge($ok, ['priority' => 101])],
            'priority text' => [array_merge($ok, ['priority' => 'high'])],
            'priority fraction' => [array_merge($ok, ['priority' => 1.5])],
            'grace negative' => [array_merge($ok, ['grace_minutes' => -1])],
            'grace 1441' => [array_merge($ok, ['grace_minutes' => 1441])],
            'enabled text' => [array_merge($ok, ['enabled' => 'maybe'])],
        ];
    }

    /** @param array<string, mixed> $input */
    #[DataProvider('badInput')]
    public function testBadInputIsRejected(array $input): void
    {
        $this->expectException(ValidationException::class);
        $this->svc()->create($input, $this->superAdmin());
    }

    public function testPriorityAndGraceBoundsAreAccepted(): void
    {
        foreach ([[1, 0], [100, 1440]] as $i => [$p, $g]) {
            $r = $this->svc()->create(array_merge($this->valid("Bounds $i"), ['priority' => $p, 'grace_minutes' => $g]), $this->superAdmin());
            self::assertSame([$p, $g], [$r['priority'], $r['grace_minutes']]);
        }
    }
}
