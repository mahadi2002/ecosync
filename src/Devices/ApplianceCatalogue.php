<?php
declare(strict_types=1);

namespace App\Devices;

use JsonException;
use UnexpectedValueException;

/**
 * The appliance list the setup wizard offers (SCRUM-111), read from appliance-catalogue.json next to
 * this class. Each entry has a typical label wattage, a hint on where to find the real number, and
 * auto_off_safe: false for anything a rule must never switch off (a fridge, a medical device), which
 * makes a device created from it safety-critical. The values are typical, not measured.
 *
 * name_bn is the Bangla name where one is given (SCRUM-120: the wizard's search matches either name).
 *
 * @phpstan-type Appliance array{key: string, name: string, name_bn: ?string, category: string, typical_watts: int, label_hint: string, auto_off_safe: bool}
 */
final class ApplianceCatalogue
{
    public const FILE = __DIR__ . '/appliance-catalogue.json';
    private const KEY_PATTERN = '/^[a-z0-9_]{1,40}\z/';

    private int $version;
    private string $note;
    private int $volts;
    /** @var array<string, Appliance> key => entry, in file order */
    private array $byKey = [];

    /** @throws UnexpectedValueException when the file is missing or not a valid catalogue */
    public function __construct(string $file = self::FILE)
    {
        $json = is_file($file) ? file_get_contents($file) : false;
        if ($json === false) {
            throw new UnexpectedValueException("Appliance catalogue not found: $file");
        }
        $this->load($json);
    }

    /** @throws UnexpectedValueException when the JSON is not a valid catalogue */
    public static function fromJson(string $json): self
    {
        $catalogue = (new \ReflectionClass(self::class))->newInstanceWithoutConstructor();
        $catalogue->load($json);
        return $catalogue;
    }

    public function version(): int
    {
        return $this->version;
    }

    /** @return list<Appliance> */
    public function all(): array
    {
        return array_values($this->byKey);
    }

    /** @return Appliance|null */
    public function find(string $key): ?array
    {
        return $this->byKey[$key] ?? null;
    }

    /** @return array{version: int, note: string, volts: int, appliances: list<Appliance>} the GET api/appliances.php shape */
    public function toArray(): array
    {
        return ['version' => $this->version, 'note' => $this->note, 'volts' => $this->volts, 'appliances' => $this->all()];
    }

    private function load(string $json): void
    {
        try {
            $data = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new UnexpectedValueException('Appliance catalogue is not valid JSON: ' . $e->getMessage());
        }
        if (!is_array($data)) {
            throw new UnexpectedValueException('Appliance catalogue must be a JSON object.');
        }
        if (!is_int($data['version'] ?? null) || $data['version'] < 1) {
            throw new UnexpectedValueException('Appliance catalogue needs a whole-number version from 1.');
        }
        if (!is_string($data['note'] ?? null) || trim($data['note']) === '') {
            throw new UnexpectedValueException('Appliance catalogue needs a note saying the values are typical.');
        }
        if (($data['volts'] ?? null) !== RatedWatts::VOLTS) {
            throw new UnexpectedValueException('Appliance catalogue volts must be ' . RatedWatts::VOLTS . '.');
        }
        if (!is_array($data['appliances'] ?? null) || !array_is_list($data['appliances']) || $data['appliances'] === []) {
            throw new UnexpectedValueException('Appliance catalogue needs a non-empty appliances list.');
        }

        $byKey = [];
        foreach ($data['appliances'] as $i => $entry) {
            $item = self::entry($entry, $i);
            if (isset($byKey[$item['key']])) {
                throw new UnexpectedValueException("Appliance {$item['key']} is listed twice.");
            }
            $byKey[$item['key']] = $item;
        }

        $this->version = $data['version'];
        $this->note = $data['note'];
        $this->volts = $data['volts'];
        $this->byKey = $byKey;
    }

    /** @return Appliance */
    private static function entry(mixed $entry, int $index): array
    {
        $where = 'Appliance #' . ($index + 1);
        if (!is_array($entry)) {
            throw new UnexpectedValueException("$where must be an object.");
        }
        $key = $entry['key'] ?? null;
        if (!is_string($key) || preg_match(self::KEY_PATTERN, $key) !== 1) {
            throw new UnexpectedValueException("$where needs a key of lower-case letters, digits and _ (up to 40).");
        }
        $where = "Appliance $key";
        $name = $entry['name'] ?? null;
        if (!is_string($name) || trim($name) === '' || mb_strlen($name) > 100) {
            throw new UnexpectedValueException("$where needs a name of 1 to 100 characters.");
        }
        $nameBn = $entry['name_bn'] ?? null;
        if ($nameBn !== null && (!is_string($nameBn) || trim($nameBn) === '' || mb_strlen($nameBn) > 100)) {
            throw new UnexpectedValueException("$where has a name_bn that is not 1 to 100 characters.");
        }
        $category = $entry['category'] ?? null;
        if (!is_string($category) || !DeviceCategories::isKnown($category)) {
            throw new UnexpectedValueException("$where has an unknown category.");
        }
        $watts = $entry['typical_watts'] ?? null;
        if (!is_int($watts) || $watts < RatedWatts::MIN || $watts > RatedWatts::MAX) {
            throw new UnexpectedValueException("$where needs typical_watts as a whole number from 1 to 20000.");
        }
        $hint = $entry['label_hint'] ?? null;
        if (!is_string($hint) || trim($hint) === '') {
            throw new UnexpectedValueException("$where needs a label_hint.");
        }
        if (!is_bool($entry['auto_off_safe'] ?? null)) {
            throw new UnexpectedValueException("$where needs auto_off_safe as true or false.");
        }
        return [
            'key' => $key,
            'name' => $name,
            'name_bn' => $nameBn,
            'category' => $category,
            'typical_watts' => $watts,
            'label_hint' => $hint,
            'auto_off_safe' => $entry['auto_off_safe'],
        ];
    }
}
