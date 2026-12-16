<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\CheckCandidate\CheckCandidate;
use App\Application\CheckCandidate\Data\CandidateToCheck;
use App\Domain\BrokenOperation;
use App\Domain\Candidate;
use App\Domain\Change;
use App\Domain\Check;
use App\Domain\CheckKind;
use App\Domain\ComposedApi;
use App\Domain\InvalidSchema;
use App\Domain\KnownOperation;
use App\Domain\Outcome;
use App\Domain\Sdl;
use App\Domain\Variant;
use App\Infrastructure\InMemory\InMemoryRegistry;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\PyStringNode;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use LogicException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/**
 * The steps of the CheckCandidate use case (features/check_a_candidate.feature). In a scenario one
 * service's subgraph is the whole API, so its schema is the API schema too: the composition itself
 * is the platform's, not this service's.
 */
final class CheckCandidateContext implements Context
{
    /** @var array{admin: ?ComposedApi, public: ?ComposedApi} what is live, as the Givens published it */
    private array $live = ['admin' => null, 'public' => null];

    /** @var list<KnownOperation> the tool files and public operations every check is sent */
    private array $operations = [];

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryRegistry $registry,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('the live :variant API of :service is:')]
    public function theLiveApiIs(string $variant, string $service, PyStringNode $schema): void
    {
        $this->live[Variant::from($variant)->value] = self::api($service, $schema->getRaw());
        $check = $this->check(CheckKind::Compose, null, true, false, new Candidate(
            $this->live['admin'],
            $this->live['public'],
        ));
        Assert::isInstanceOf($check, Check::class);
        Assert::notSame($check->outcome, Outcome::Refused, 'the live API was published');
    }

    #[Given('the admin tool file :source holds:')]
    public function theAdminToolFileHolds(string $source, PyStringNode $document): void
    {
        $this->operations[] = new KnownOperation(Variant::Admin, $source, $document->getRaw());
    }

    #[When('the platform composes the admin API of :service:')]
    public function thePlatformComposes(string $service, PyStringNode $schema): void
    {
        $this->lastResult->value = $this->check(
            CheckKind::Compose,
            null,
            true,
            false,
            new Candidate(self::api($service, $schema->getRaw()), null),
        );
    }

    #[When('the platform composes the admin API of :service, accepting breaking changes:')]
    public function thePlatformComposesAccepting(string $service, PyStringNode $schema): void
    {
        $this->lastResult->value = $this->check(
            CheckKind::Compose,
            null,
            true,
            true,
            new Candidate(self::api($service, $schema->getRaw()), null),
        );
    }

    #[When('the deploy of :service is checked with its admin API:')]
    public function theDeployIsChecked(string $service, PyStringNode $schema): void
    {
        $this->lastResult->value = $this->check(
            CheckKind::Deploy,
            $service,
            false,
            false,
            new Candidate(self::api($service, $schema->getRaw()), $this->live['public']),
        );
    }

    #[Then('the check passes')]
    public function theCheckPasses(): void
    {
        Assert::same($this->lastCheck()->outcome, Outcome::Passed);
    }

    #[Then('the check is refused')]
    public function theCheckIsRefused(): void
    {
        Assert::same($this->lastCheck()->outcome, Outcome::Refused);
        Assert::same($this->lastCheck()->published, [], 'nothing published');
    }

    #[Then('the check is accepted')]
    public function theCheckIsAccepted(): void
    {
        Assert::same($this->lastCheck()->outcome, Outcome::Accepted);
    }

    #[Then('version :number of the admin API is live, changed by :service')]
    public function versionIsLiveChangedBy(int $number, string $service): void
    {
        $live = $this->registry->live(Variant::Admin);
        Assert::notNull($live);
        Assert::same($live->number, $number);
        Assert::same($live->changedServices, [$service]);
        Assert::same($live->checkId, $this->lastCheck()->id, 'published by the last check');
    }

    #[Then('version :number of the admin API is still live')]
    public function versionIsStillLive(int $number): void
    {
        Assert::same($this->registry->live(Variant::Admin)?->number, $number);
        Assert::same($this->lastCheck()->published, []);
    }

    #[Then('its changes are:')]
    public function itsChangesAre(TableNode $changes): void
    {
        $found = array_map(
            static fn (Change $c): array => ['level' => $c->level->value, 'message' => $c->message],
            $this->lastCheck()->changes,
        );
        Assert::same(
            $found,
            array_map(
                static fn (array $row): array => ['level' => $row['level'], 'message' => trim($row['message'])],
                $changes->getColumnsHash(),
            ),
            'The changes were: ' . print_r($found, true),
        );
    }

    #[Then('the broken operations are:')]
    public function theBrokenOperationsAre(TableNode $operations): void
    {
        Assert::same(
            array_map(
                static fn (BrokenOperation $o): array => ['source' => $o->source, 'name' => $o->name],
                $this->lastCheck()->brokenOperations,
            ),
            $operations->getColumnsHash(),
        );
    }

    #[Then('there are no broken operations')]
    public function thereAreNoBrokenOperations(): void
    {
        Assert::same($this->lastCheck()->brokenOperations, []);
    }

    #[Then('it is marked as accepted with breaking changes')]
    public function itIsMarkedAsAccepted(): void
    {
        Assert::true($this->registry->live(Variant::Admin)?->acceptedBreaking);
    }

    #[Then('the refused check is kept')]
    public function theRefusedCheckIsKept(): void
    {
        $newest = $this->registry->checks(1, null)->checks[0] ?? null;
        Assert::same($newest?->id, $this->lastCheck()->id);
        Assert::same($newest->outcome, Outcome::Refused);
    }

    #[Then('the schema can\'t be read')]
    public function theSchemaCantBeRead(): void
    {
        Assert::isInstanceOf($this->lastResult->value, InvalidSchema::class);
    }

    #[Then('no check is kept')]
    public function noCheckIsKept(): void
    {
        Assert::same($this->registry->checks(1, null)->totalCount, 0);
    }

    private function check(
        CheckKind $kind,
        ?string $service,
        bool $publish,
        bool $acceptBreaking,
        Candidate $candidate,
    ): mixed {
        return $this->pipelines->run(
            CheckCandidate::class,
            new CandidateToCheck($kind, $service, $publish, $acceptBreaking, $candidate, $this->operations),
        );
    }

    private function lastCheck(): Check
    {
        $check = $this->lastResult->value;

        return $check instanceof Check ? $check : throw new LogicException('The last use case gave no check');
    }

    private static function api(string $service, string $schema): ComposedApi
    {
        $sdl = Sdl::from($schema, 'the scenario\'s schema');
        if (!$sdl instanceof Sdl) {
            throw new LogicException('An empty schema in the scenario');
        }

        return new ComposedApi($sdl, [$service => $sdl]);
    }
}
