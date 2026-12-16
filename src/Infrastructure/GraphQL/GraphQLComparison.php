<?php

declare(strict_types=1);

namespace App\Infrastructure\GraphQL;

use App\Domain\ApiComparison;
use App\Domain\BrokenOperation;
use App\Domain\Change;
use App\Domain\ChangeLevel;
use App\Domain\KnownOperation;
use App\Domain\Sdl;
use App\Domain\Variant;
use GraphQL\Error\Error;
use GraphQL\Error\InvariantViolation;
use GraphQL\Language\AST\DocumentNode;
use GraphQL\Language\AST\FragmentDefinitionNode;
use GraphQL\Language\AST\NodeList;
use GraphQL\Language\AST\OperationDefinitionNode;
use GraphQL\Language\Parser;
use GraphQL\Type\Definition\EnumType;
use GraphQL\Type\Definition\HasFieldsType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;
use GraphQL\Utils\BreakingChangesFinder;
use GraphQL\Utils\BuildSchema;
use GraphQL\Validator\DocumentValidator;
use GraphQL\Validator\Rules\KnownDirectives;
use GraphQL\Validator\Rules\NoUnusedFragments;
use GraphQL\Validator\Rules\ValidationRule;

/**
 * The comparison by webonyx/graphql-php: breaking and dangerous changes are its
 * `BreakingChangesFinder`'s (kinds such as FIELD_REMOVED, ARG_CHANGED_KIND, VALUE_ADDED_TO_ENUM);
 * the safe ones are the additions found here (TYPE_ADDED, FIELD_ADDED, FIELD_DEPRECATED,
 * ENUM_VALUE_DEPRECATED); an API that appears or goes is API_ADDED or API_REMOVED. Operations are
 * validated by GraphQL's rules except two: directives (a tool's `@mcpTool` is the MCP server's, not
 * the API's) and unused fragments (each operation of a file is checked on its own, with all of the
 * file's fragments).
 */
final class GraphQLComparison implements ApiComparison
{
    /** how many built schemas are kept, by their hash: a check builds the same two several times */
    private const int KEPT = 4;

    /** @var array<string, Schema> */
    private array $built = [];

    public function problem(Sdl $apiSchema): ?string
    {
        try {
            $this->schema($apiSchema)->assertValid();
        } catch (Error | InvariantViolation $problem) {
            return $problem->getMessage();
        }

        return null;
    }

    public function changes(Variant $variant, ?Sdl $live, ?Sdl $candidate): array
    {
        if ($live === null || $candidate === null) {
            return match (true) {
                $live !== null => [new Change(
                    $variant,
                    ChangeLevel::Breaking,
                    'API_REMOVED',
                    "The {$variant->value} API was removed: no service offers it.",
                )],
                $candidate !== null => [new Change(
                    $variant,
                    ChangeLevel::Safe,
                    'API_ADDED',
                    "The {$variant->value} API was added.",
                )],
                default => [],
            };
        }
        $before = $this->schema($live);
        $after = $this->schema($candidate);
        $changes = [];
        $unusedScalars = self::unusedScalars($before, $after);
        foreach (BreakingChangesFinder::findBreakingChanges($before, $after) as $change) {
            if (
                $change['type'] === BreakingChangesFinder::BREAKING_CHANGE_TYPE_REMOVED
                && in_array($change['description'], $unusedScalars, true)
            ) {
                continue;
            }
            $changes[] = new Change($variant, ChangeLevel::Breaking, $change['type'], $change['description']);
        }
        foreach (BreakingChangesFinder::findDangerousChanges($before, $after) as $change) {
            $changes[] = new Change($variant, ChangeLevel::Dangerous, $change['type'], $change['description']);
        }
        foreach (self::additions($before, $after) as [$kind, $message]) {
            $changes[] = new Change($variant, ChangeLevel::Safe, $kind, $message);
        }

        return $changes;
    }

    public function broken(Variant $variant, Sdl $live, Sdl $candidate, array $operations): array
    {
        $before = $this->schema($live);
        $after = $this->schema($candidate);
        $rules = self::rules();
        $broken = [];
        foreach ($operations as $operation) {
            foreach (self::operationsOf($operation) as $name => $document) {
                if (DocumentValidator::validate($before, $document, $rules) !== []) {
                    continue;
                }
                $errors = DocumentValidator::validate($after, $document, $rules);
                if ($errors !== []) {
                    $broken[] = new BrokenOperation(
                        $variant,
                        $operation->source,
                        $name === '' ? null : $name,
                        $errors[0]->getMessage(),
                    );
                }
            }
        }

        return $broken;
    }

    /**
     * Each operation of a known document as a document of its own, with the document's fragments,
     * by its name ('' for an anonymous one). A document that does not parse has none: whether a
     * client's document is valid at all is the contract check's business.
     *
     * @return array<string, DocumentNode>
     */
    private static function operationsOf(KnownOperation $operation): array
    {
        try {
            $document = Parser::parse($operation->document);
        } catch (Error) {
            return [];
        }
        $fragments = [];
        $operations = [];
        foreach ($document->definitions as $definition) {
            if ($definition instanceof FragmentDefinitionNode) {
                $fragments[] = $definition;
            } elseif ($definition instanceof OperationDefinitionNode) {
                $operations[] = $definition;
            }
        }
        $documents = [];
        foreach ($operations as $definition) {
            $documents[$definition->name->value ?? ''] = new DocumentNode([
                'definitions' => new NodeList([$definition, ...$fragments]),
            ]);
        }

        return $documents;
    }

    /**
     * The finder's words for a built-in scalar (Int, Float, …) no field of the candidate uses any
     * more: a schema lists one only while something uses it, so its "removal" is no change a
     * client could notice (it can't name a type no field has).
     *
     * @return list<string>
     */
    private static function unusedScalars(Schema $before, Schema $after): array
    {
        $unused = [];
        foreach (Type::BUILT_IN_SCALAR_NAMES as $name) {
            if (isset($before->getTypeMap()[$name]) && !isset($after->getTypeMap()[$name])) {
                $unused[] = "$name was removed.";
            }
        }

        return $unused;
    }

    /** @return array<string, ValidationRule> */
    private static function rules(): array
    {
        $rules = DocumentValidator::defaultRules();
        unset($rules[KnownDirectives::class], $rules[NoUnusedFragments::class]);

        return $rules;
    }

    /**
     * The safe changes: types and fields added (input fields are the finder's: one added is
     * breaking or dangerous), fields and enum values newly deprecated.
     *
     * @return list<array{string, string}> each change's kind and message
     */
    private static function additions(Schema $before, Schema $after): array
    {
        $additions = [];
        $types = $before->getTypeMap();
        foreach ($after->getTypeMap() as $name => $type) {
            // introspection's own types, and the built-in scalars (listed only while used), are no API's
            if (str_starts_with($name, '__') || in_array($name, Type::BUILT_IN_SCALAR_NAMES, true)) {
                continue;
            }
            $was = $types[$name] ?? null;
            if ($was === null) {
                $additions[] = ['TYPE_ADDED', "$name was added."];
                continue;
            }
            if ($type instanceof HasFieldsType && $was instanceof HasFieldsType) {
                foreach ($type->getFields() as $field) {
                    $wasField = $was->findField($field->name);
                    if ($wasField === null) {
                        $additions[] = ['FIELD_ADDED', "$name.$field->name was added."];
                    } elseif ($field->isDeprecated() && !$wasField->isDeprecated()) {
                        $additions[] = ['FIELD_DEPRECATED', "$name.$field->name was deprecated."];
                    }
                }
            }
            if ($type instanceof EnumType && $was instanceof EnumType) {
                foreach ($type->getValues() as $value) {
                    $wasValue = $was->getValue($value->name);
                    if ($wasValue !== null && $value->isDeprecated() && !$wasValue->isDeprecated()) {
                        $additions[] = ['ENUM_VALUE_DEPRECATED', "$name.$value->name was deprecated."];
                    }
                }
            }
        }

        return $additions;
    }

    /** @throws Error the schema does not parse or does not build */
    private function schema(Sdl $sdl): Schema
    {
        $hash = $sdl->hash();
        if (!isset($this->built[$hash])) {
            if (count($this->built) >= self::KEPT) {
                array_shift($this->built);
            }
            $this->built[$hash] = BuildSchema::build($sdl->asString());
        }

        return $this->built[$hash];
    }
}
