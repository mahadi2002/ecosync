<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\DashboardRepository;
use App\Repositories\SiteRepository;
use App\Services\SetupService;
use App\Services\SiteService;

/**
 * SCRUM-120: the wizard's new choices. A home or flat can be one room (exactly one site, floor,
 * unit and room), and a place can be "something else" with the user's own word for its type.
 */
final class SetupChoicesTest extends DatabaseTestCase
{
    private User $owner;

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM devices WHERE zone_id > 5');
        $pdo->exec('DELETE FROM zones WHERE id > 5');
        $pdo->exec('DELETE FROM units WHERE site_id > 1');
        $pdo->exec('DELETE FROM floors WHERE site_id > 1');
        $pdo->exec('DELETE FROM sites WHERE id > 1');
        $pdo->prepare('DELETE FROM users WHERE email = ?')->execute(['choices@setup.test']);
        $pdo->exec("INSERT INTO users (full_name, email, password_hash, role, status) VALUES ('Choices User', 'choices@setup.test', 'x', 'ADMIN', 'ACTIVE')");
        $this->owner = new User((int) $pdo->lastInsertId(), 'Choices User', 'choices@setup.test', 'x', User::ADMIN, User::ACTIVE, '2026-12-20 00:00:00');
    }

    private function rowsIn(string $table): int
    {
        return (int) $this->pdo()->query("SELECT COUNT(*) FROM $table")->fetchColumn();
    }

    /** @return array<string, int> */
    private function totals(): array
    {
        return array_combine(['sites', 'floors', 'units', 'zones'], array_map(fn (string $t): int => $this->rowsIn($t), ['sites', 'floors', 'units', 'zones']));
    }

    public function testOneRoomMakesExactlyOneSiteFloorUnitAndRoom(): void
    {
        $before = $this->totals();
        $result = (new SetupService($this->pdo()))->save([
            'type' => 'HOME', 'scope' => 'ROOM', 'name' => 'My bedroom',
            'rooms' => [['name' => 'My bedroom', 'type' => 'HOME_ROOM', 'appliances' => [
                ['appliance_key' => 'ceiling_fan', 'count' => 1, 'hours' => 8],
            ]]],
        ], $this->owner);

        $after = $this->totals();
        foreach ($before as $table => $n) {
            self::assertSame($n + 1, $after[$table], "exactly one new row in $table");
        }
        self::assertSame([1, 1, 1, 1], [$result['floors'], $result['units'], $result['rooms'], $result['devices']]);
        $siteId = (int) $result['site']['id'];
        self::assertSame('My bedroom', $this->pdo()->query("SELECT name FROM zones WHERE site_id = $siteId")->fetchColumn());
        self::assertSame(0.6, $result['estimate']['daily_kwh'], '75 W for 8 hours');
    }

    public function testOneRoomRefusesASecondRoomAndAnUnknownScope(): void
    {
        $service = new SetupService($this->pdo());
        $room = static fn (string $name): array => ['name' => $name, 'type' => 'HOME_ROOM', 'appliances' => []];
        $cases = [
            'two rooms' => ['type' => 'FLAT', 'scope' => 'ROOM', 'name' => 'Flat 2', 'rooms' => [$room('Bedroom'), $room('Kitchen')]],
            'unknown scope' => ['type' => 'HOME', 'scope' => 'HALF', 'name' => 'Home', 'rooms' => [$room('Bedroom')]],
        ];
        foreach ($cases as $why => $input) {
            try {
                $service->save($input, $this->owner);
                self::fail("$why was accepted");
            } catch (ValidationException $e) {
                self::assertNotSame('', $e->getMessage(), $why);
            }
        }
        self::assertSame(1, $this->rowsIn('sites'), 'nothing was saved');
    }

    public function testWholeHomeIsStillTheDefault(): void
    {
        $result = (new SetupService($this->pdo()))->save([
            'type' => 'HOME', 'name' => 'Our home',
            'rooms' => [['name' => 'Bedroom', 'type' => 'HOME_ROOM'], ['name' => 'Kitchen', 'type' => 'HOME_ROOM']],
        ], $this->owner);
        self::assertSame(2, $result['rooms']);
    }

    public function testSomethingElseKeepsItsOwnTypeNameAndTheDashboardShowsIt(): void
    {
        $result = (new SetupService($this->pdo()))->save([
            'type' => 'OTHER', 'type_label' => 'Mosque', 'name' => 'Central Mosque',
            'floors' => [['label' => 'Ground floor', 'units' => [
                ['name' => 'Main area', 'type' => 'COMMON_AREA', 'rooms' => [['name' => 'Main hall', 'type' => 'OFFICE', 'appliances' => [
                    ['appliance_key' => 'ceiling_fan', 'count' => 4, 'hours' => 6],
                ]]]],
            ]]],
        ], $this->owner);

        self::assertSame('OTHER', $result['site']['type']);
        self::assertSame('Mosque', $result['site']['type_label']);
        $rows = array_values(array_filter((new DashboardRepository($this->pdo()))->zones(), static fn (array $z): bool => $z['site_name'] === 'Central Mosque'));
        self::assertCount(1, $rows);
        self::assertSame('Mosque', $rows[0]['site_type_label'], 'the dashboard heading reads "Central Mosque · Mosque"');
    }

    public function testSomethingElseNeedsItsTypeName(): void
    {
        foreach (['missing' => null, 'blank' => '  ', 'too long' => str_repeat('x', 51)] as $why => $label) {
            $input = ['type' => 'OTHER', 'name' => 'Some place', 'floors' => [['label' => 'G', 'units' => [
                ['name' => 'Area', 'type' => 'OTHER', 'rooms' => [['name' => 'Hall', 'type' => 'OFFICE']]],
            ]]]];
            if ($label !== null) {
                $input['type_label'] = $label;
            }
            try {
                (new SetupService($this->pdo()))->save($input, $this->owner);
                self::fail("a $why type name was accepted");
            } catch (ValidationException $e) {
                self::assertStringContainsString('kind of place', $e->getMessage(), $why);
            }
        }
    }

    /** SCRUM-129: the type-name message reads as one sentence, with no "it is is". */
    public function testTheMissingTypeNameMessageReadsWell(): void
    {
        $input = ['type' => 'OTHER', 'name' => 'Some place', 'floors' => [['label' => 'G', 'units' => [
            ['name' => 'Area', 'type' => 'OTHER', 'rooms' => [['name' => 'Hall', 'type' => 'OFFICE']]],
        ]]]];
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The kind of place is required.');
        (new SetupService($this->pdo()))->save($input, $this->owner);
    }

    public function testOnlyOtherKeepsATypeName(): void
    {
        $sites = new SiteService(new SiteRepository($this->pdo()));
        $home = $sites->createSite(['name' => 'A home', 'type' => 'HOME', 'type_label' => 'Palace'], $this->owner);
        self::assertNull($home['type_label'], 'a home has no custom type name');

        $other = $sites->createSite(['name' => 'Market', 'type' => 'OTHER', 'type_label' => 'Bazaar'], $this->owner);
        $renamed = $sites->updateSite((int) $other['id'], ['name' => 'New Market'], $this->owner);
        self::assertSame('Bazaar', $renamed['type_label'], 'a rename keeps the type name');
        $changed = $sites->updateSite((int) $other['id'], ['name' => 'New Market', 'type' => 'OFFICE_BUILDING'], $this->owner);
        self::assertNull($changed['type_label'], 'no longer OTHER: the name goes');
    }
}
