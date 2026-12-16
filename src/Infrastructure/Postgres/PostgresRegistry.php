<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Application\ListChecks\ReadModel\CheckPage;
use App\Application\ListChecks\ReadModel\ListedChecks;
use App\Application\ListVersions\ReadModel\ListedVersions;
use App\Application\ListVersions\ReadModel\VersionPage;
use App\Domain\BrokenOperation;
use App\Domain\Change;
use App\Domain\ChangeLevel;
use App\Domain\Check;
use App\Domain\CheckKind;
use App\Domain\ComposedApi;
use App\Domain\Outcome;
use App\Domain\Registry;
use App\Domain\Sdl;
use App\Domain\Variant;
use App\Domain\Version;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;
use Safe\Exceptions\JsonException;
use Throwable;

use function Safe\json_decode;
use function Safe\json_encode;

/**
 * The checks and versions in the service's PostgreSQL database (`migrations/001-registry.sql`). A
 * check and the versions it published are kept in one transaction; schemas are kept once each, by
 * their hash (`documents`), however many versions name them.
 */
final readonly class PostgresRegistry implements Registry, ListedVersions, ListedChecks
{
    /** how a time is written to the database: UTC, microseconds */
    private const string TIME = 'Y-m-d H:i:s.uP';

    /** how a time is read back: PostgreSQL's to_char() pattern, and PHP's for it */
    private const string TEXT = "'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"'";
    private const string READ = 'Y-m-d\TH:i:s.u\Z';

    public function __construct(private PDO $pdo)
    {
    }

    public function live(Variant $variant): ?Version
    {
        try {
            $rows = $this->pdo->prepare(
                'SELECT ' . self::versionColumns() . ' FROM versions WHERE variant = ? ORDER BY number DESC LIMIT 1',
            );
            $rows->execute([$variant->value]);
            $versions = $this->versionsOf(self::rows($rows));
        } catch (PDOException $exception) {
            throw new RuntimeException('The registry could not be read: ' . $exception->getMessage(), 0, $exception);
        }

        return $versions[0] ?? null;
    }

    public function record(Check $check): void
    {
        try {
            $this->pdo->beginTransaction();
            $this->pdo->prepare(
                'INSERT INTO checks (id, kind, service, checked_at, outcome, changed_services, changes, '
                . 'broken_operations) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            )->execute([
                $check->id,
                $check->kind->value,
                $check->service,
                $check->checkedAt->format(self::TIME),
                $check->outcome->value,
                json_encode($check->changedServices),
                json_encode(array_map(self::changeAsArray(...), $check->changes)),
                json_encode(array_map(self::brokenAsArray(...), $check->brokenOperations)),
            ]);
            foreach ($check->published as $version) {
                $this->insertVersion($version);
            }
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw new RuntimeException('The check could not be kept: ' . $exception->getMessage(), 0, $exception);
        }
    }

    public function versions(Variant $variant, int $first, ?string $afterId): VersionPage
    {
        try {
            $rows = $this->pdo->prepare(
                'SELECT ' . self::versionColumns() . ' FROM versions WHERE variant = :variant'
                . ($afterId === null
                    ? ''
                    : ' AND number < (SELECT number FROM versions WHERE id = CAST(:after AS uuid))')
                . ' ORDER BY number DESC LIMIT :limit',
            );
            $rows->bindValue('variant', $variant->value);
            if ($afterId !== null) {
                $rows->bindValue('after', $afterId);
            }
            $rows->bindValue('limit', $first + 1, PDO::PARAM_INT);
            $rows->execute();
            $versions = $this->versionsOf(self::rows($rows));
            $total = $this->pdo->prepare('SELECT COUNT(*) FROM versions WHERE variant = ?');
            $total->execute([$variant->value]);
        } catch (PDOException $exception) {
            throw new RuntimeException('The registry could not be read: ' . $exception->getMessage(), 0, $exception);
        }

        return new VersionPage(
            array_slice($versions, 0, $first),
            count($versions) > $first,
            (int) $total->fetchColumn(),
        );
    }

    public function checks(int $first, ?string $afterId): CheckPage
    {
        try {
            $rows = $this->pdo->prepare(
                "SELECT id, kind, service, to_char(checked_at AT TIME ZONE 'UTC', " . self::TEXT . ') AS checked_at, '
                . 'outcome, changed_services, changes, broken_operations FROM checks'
                . ($afterId === null
                    ? ''
                    : ' WHERE (checked_at, id) < (SELECT checked_at, id FROM checks WHERE id = CAST(:after AS uuid))')
                . ' ORDER BY checked_at DESC, id DESC LIMIT :limit',
            );
            if ($afterId !== null) {
                $rows->bindValue('after', $afterId);
            }
            $rows->bindValue('limit', $first + 1, PDO::PARAM_INT);
            $rows->execute();
            $checkRows = self::rows($rows);
            $published = $this->publishedBy(
                array_map(static fn (array $row): string => self::string($row, 'id'), $checkRows),
            );
            $total = $this->pdo->query('SELECT COUNT(*) FROM checks');
        } catch (PDOException $exception) {
            throw new RuntimeException('The registry could not be read: ' . $exception->getMessage(), 0, $exception);
        }
        $checks = array_map(
            static fn (array $row): Check => self::check($row, $published[self::string($row, 'id')] ?? []),
            $checkRows,
        );

        return new CheckPage(
            array_slice($checks, 0, $first),
            count($checks) > $first,
            $total === false ? 0 : (int) $total->fetchColumn(),
        );
    }

    private function insertVersion(Version $version): void
    {
        $documents = $this->pdo->prepare('INSERT INTO documents (hash, text) VALUES (?, ?) ON CONFLICT DO NOTHING');
        $subgraphs = [];
        if ($version->api !== null) {
            foreach ([$version->api->apiSchema, ...array_values($version->api->subgraphs)] as $sdl) {
                $documents->execute([$sdl->hash(), $sdl->asString()]);
            }
            $subgraphs = array_map(static fn (Sdl $sdl): string => $sdl->hash(), $version->api->subgraphs);
        }
        $this->pdo->prepare(
            'INSERT INTO versions (id, variant, number, published_at, api_schema, subgraphs, changed_services, '
            . 'changes, accepted_breaking, check_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        )->execute([
            $version->id,
            $version->variant->value,
            $version->number,
            $version->publishedAt->format(self::TIME),
            $version->api?->apiSchema->hash(),
            json_encode((object) $subgraphs),
            json_encode($version->changedServices),
            json_encode(array_map(self::changeAsArray(...), $version->changes)),
            $version->acceptedBreaking ? 'true' : 'false',
            $version->checkId,
        ]);
    }

    /**
     * The versions each of these checks published, by the check's id.
     *
     * @param list<string> $checkIds
     * @return array<string, list<Version>>
     */
    private function publishedBy(array $checkIds): array
    {
        if ($checkIds === []) {
            return [];
        }
        $rows = $this->pdo->prepare(
            'SELECT ' . self::versionColumns() . ' FROM versions WHERE check_id IN ('
            . implode(', ', array_fill(0, count($checkIds), 'CAST(? AS uuid)')) . ') ORDER BY variant, number',
        );
        $rows->execute($checkIds);
        $published = [];
        foreach ($this->versionsOf(self::rows($rows)) as $version) {
            $published[$version->checkId][] = $version;
        }

        return $published;
    }

    /**
     * Versions from their rows, with the schemas they name read from `documents`.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<Version>
     */
    private function versionsOf(array $rows): array
    {
        $hashes = [];
        foreach ($rows as $row) {
            $hashes = [...$hashes, ...array_values(self::stringMap($row, 'subgraphs'))];
            if (is_string($row['api_schema'] ?? null)) {
                $hashes[] = $row['api_schema'];
            }
        }
        $texts = $this->documents(array_values(array_unique($hashes)));

        return array_map(static fn (array $row): Version => self::version($row, $texts), $rows);
    }

    /**
     * @param list<string> $hashes
     * @return array<string, string> the texts, by hash
     */
    private function documents(array $hashes): array
    {
        if ($hashes === []) {
            return [];
        }
        $rows = $this->pdo->prepare(
            'SELECT hash, text FROM documents WHERE hash IN ('
            . implode(', ', array_fill(0, count($hashes), '?')) . ')',
        );
        $rows->execute($hashes);
        $texts = [];
        foreach (self::rows($rows) as $row) {
            $texts[self::string($row, 'hash')] = self::string($row, 'text');
        }

        return $texts;
    }

    private static function versionColumns(): string
    {
        return "id, variant, number, to_char(published_at AT TIME ZONE 'UTC', " . self::TEXT . ') AS published_at, '
            . 'api_schema, subgraphs, changed_services, changes, accepted_breaking, check_id';
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, string> $texts
     */
    private static function version(array $row, array $texts): Version
    {
        $number = $row['number'] ?? null;
        if (!is_int($number) || $number < 1) {
            throw new RuntimeException('A stored version has no number');
        }
        $api = null;
        if (is_string($row['api_schema'] ?? null)) {
            $subgraphs = [];
            foreach (self::stringMap($row, 'subgraphs') as $service => $hash) {
                $subgraphs[$service] = self::sdl($texts, $hash);
            }
            $api = new ComposedApi(self::sdl($texts, $row['api_schema']), $subgraphs);
        }

        return new Version(
            self::string($row, 'id'),
            Variant::tryFrom(self::string($row, 'variant'))
                ?? throw new RuntimeException('A stored version has no variant'),
            $number,
            self::time($row, 'published_at'),
            $api,
            self::stringList($row, 'changed_services'),
            array_map(self::change(...), self::list($row, 'changes')),
            ($row['accepted_breaking'] ?? null) === true,
            self::string($row, 'check_id'),
        );
    }

    /**
     * @param array<string, mixed> $row
     * @param list<Version> $published
     */
    private static function check(array $row, array $published): Check
    {
        $service = $row['service'] ?? null;

        return new Check(
            self::string($row, 'id'),
            CheckKind::tryFrom(self::string($row, 'kind')) ?? throw new RuntimeException('A stored check has no kind'),
            is_string($service) ? $service : null,
            self::time($row, 'checked_at'),
            Outcome::tryFrom(self::string($row, 'outcome'))
                ?? throw new RuntimeException('A stored check has no outcome'),
            self::stringList($row, 'changed_services'),
            array_map(self::change(...), self::list($row, 'changes')),
            array_map(self::broken(...), self::list($row, 'broken_operations')),
            $published,
        );
    }

    /** @return array<string, string> */
    private static function changeAsArray(Change $change): array
    {
        return [
            'variant' => $change->variant->value,
            'level' => $change->level->value,
            'kind' => $change->kind,
            'message' => $change->message,
        ];
    }

    /** @return array<string, ?string> */
    private static function brokenAsArray(BrokenOperation $broken): array
    {
        return [
            'variant' => $broken->variant->value,
            'source' => $broken->source,
            'name' => $broken->name,
            'message' => $broken->message,
        ];
    }

    private static function change(mixed $item): Change
    {
        $item = is_array($item) ? $item : [];

        return new Change(
            Variant::tryFrom(self::field($item, 'variant'))
                ?? throw new RuntimeException('A stored change has no variant'),
            ChangeLevel::tryFrom(self::field($item, 'level'))
                ?? throw new RuntimeException('A stored change has no level'),
            self::field($item, 'kind'),
            self::field($item, 'message'),
        );
    }

    private static function broken(mixed $item): BrokenOperation
    {
        $item = is_array($item) ? $item : [];
        $name = $item['name'] ?? null;

        return new BrokenOperation(
            Variant::tryFrom(self::field($item, 'variant'))
                ?? throw new RuntimeException('A stored broken operation has no variant'),
            self::field($item, 'source'),
            is_string($name) ? $name : null,
            self::field($item, 'message'),
        );
    }

    /** @param array<string, string> $texts */
    private static function sdl(array $texts, string $hash): Sdl
    {
        $sdl = Sdl::from($texts[$hash] ?? '', 'a stored schema');

        return $sdl instanceof Sdl ? $sdl : throw new RuntimeException("The stored schema $hash is missing");
    }

    /** @return list<array<string, mixed>> */
    private static function rows(PDOStatement $statement): array
    {
        $rows = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $named = [];
            foreach (is_array($row) ? $row : [] as $column => $value) {
                $named[(string) $column] = $value;
            }
            $rows[] = $named;
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $row
     * @return non-empty-string
     */
    private static function string(array $row, string $column): string
    {
        $value = $row[$column] ?? null;

        return is_string($value) && $value !== ''
            ? $value
            : throw new RuntimeException("A stored row has no $column");
    }

    /** @param array<array-key, mixed> $item */
    private static function field(array $item, string $key): string
    {
        $value = $item[$key] ?? null;

        return is_string($value) ? $value : throw new RuntimeException("A stored item has no $key");
    }

    /**
     * A JSON column holding a list.
     *
     * @param array<string, mixed> $row
     * @return list<mixed>
     */
    private static function list(array $row, string $column): array
    {
        $value = self::json($row, $column);

        return is_array($value) ? array_values($value) : throw new RuntimeException("A stored $column is no list");
    }

    /**
     * @param array<string, mixed> $row
     * @return list<string>
     */
    private static function stringList(array $row, string $column): array
    {
        return array_map(
            static fn (mixed $item): string => is_string($item)
                ? $item
                : throw new RuntimeException("A stored $column is no list of names"),
            self::list($row, $column),
        );
    }

    /**
     * A JSON column holding an object of strings.
     *
     * @param array<string, mixed> $row
     * @return array<string, string>
     */
    private static function stringMap(array $row, string $column): array
    {
        $value = self::json($row, $column);
        if (!is_array($value)) {
            throw new RuntimeException("A stored $column is no object");
        }
        $map = [];
        foreach ($value as $key => $item) {
            $map[(string) $key] = is_string($item)
                ? $item
                : throw new RuntimeException("A stored $column is no object of names");
        }

        return $map;
    }

    /** @param array<string, mixed> $row */
    private static function json(array $row, string $column): mixed
    {
        $value = $row[$column] ?? null;
        try {
            return json_decode(is_string($value) ? $value : 'null', true);
        } catch (JsonException $exception) {
            throw new RuntimeException("A stored $column is no JSON", 0, $exception);
        }
    }

    /** @param array<string, mixed> $row */
    private static function time(array $row, string $column): DateTimeImmutable
    {
        $value = $row[$column] ?? null;
        $time = is_string($value)
            ? DateTimeImmutable::createFromFormat(self::READ, $value, new DateTimeZone('UTC'))
            : false;

        return $time === false ? throw new RuntimeException("A stored row has no $column") : $time;
    }
}
