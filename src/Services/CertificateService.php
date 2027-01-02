<?php
declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\CertificateRepository;
use App\Repositories\SavingsRepository;
use PDO;

/**
 * A signed copy of a savings run that anybody can check by QR code. The figures are written once as a text and that
 * text is signed with the app's own key (AppKey, HMAC-SHA256), which is not in the database: whoever can edit the
 * database can change a number, but cannot make the signature fit again.
 *
 * It proves that the figures are the ones EcoSync wrote. It does not prove that they were measured: the payload says
 * that the day is simulated. Whoever has both the database and the key file could sign anything.
 */
final class CertificateService
{
    private const PURPOSE = 'savings-certificate';
    /** No 0, O, 1, I or L: a code may be read aloud. */
    private const LETTERS = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public function __construct(
        private readonly CertificateRepository $certificates,
        private readonly SavingsRepository $savings,
        private readonly AppKey $key,
    ) {
    }

    public static function create(PDO $pdo): self
    {
        return new self(new CertificateRepository($pdo), new SavingsRepository($pdo), AppKey::create());
    }

    /**
     * The certificate of the latest savings run; the same one when it was issued before. The caller has checked that
     * the user is the building operator.
     *
     * @return array{code: string}
     */
    public function issueLatest(int $userId): array
    {
        $row = $this->savings->recentRuns(1)[0] ?? throw new ConflictException('Run the savings comparison first.');
        $run = SavingsCalculator::runRow($row);
        if ($this->certificates->ofRun($run['id']) === null) {
            $payload = json_encode([
                'version' => 1,
                'place' => 'UIU campus, pilot floor',
                'day' => $run['scenario']['name'],
                'basis' => 'a simulated day, not a meter',
                'without_rules_kwh' => $run['baseline_kwh'],
                'with_rules_kwh' => $run['automated_kwh'],
                'saved_kwh' => $run['saved_kwh'],
                'held_back_kwh' => $run['held_back']['kwh'],
                'co2_saved_kg' => $run['co2_saved_kg'],
                'bdt_saved' => $run['bdt_saved'],
                'price' => $run['price_note'],
                'careful_people_without_rules_kwh' => $run['careful']['without_rules_kwh'] ?? null,
                'saved_with_careful_people_kwh' => $run['careful']['saved_kwh'] ?? null,
                'run_at' => $run['created_at'],
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $this->certificates->add(self::code(), $run['id'], $payload, $this->sign($payload), $userId);
        }
        return ['code' => $this->certificates->ofRun($run['id'])['code'] ?? throw new ConflictException('Try again in a moment.')];
    }

    /** @return array{code: string, payload: string, signature: string, genuine: bool} */
    public function check(mixed $code): array
    {
        $found = is_string($code) && strlen($code) === 12 && ctype_alnum($code) ? $this->certificates->byCode($code) : null;
        if ($found === null) {
            throw new NotFoundException('There is no certificate with this code');
        }
        return $found + ['genuine' => $this->fits($found['payload'], $found['signature'])];
    }

    /** Whether a signature belongs to a text somebody sends in. It answers yes or no and never gives a signature away. */
    public function checkText(mixed $payload, mixed $signature): bool
    {
        if (!is_string($payload) || !is_string($signature) || strlen($payload) > 5000) {
            throw new ValidationException('Send payload and signature as text');
        }
        return $this->fits($payload, $signature);
    }

    private function fits(string $payload, string $signature): bool
    {
        return hash_equals($this->sign($payload), $signature);
    }

    private function sign(string $payload): string
    {
        return $this->key->digest($payload, self::PURPOSE);
    }

    private static function code(): string
    {
        $code = '';
        while (strlen($code) < 12) {
            $code .= self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)];
        }
        return $code;
    }
}
