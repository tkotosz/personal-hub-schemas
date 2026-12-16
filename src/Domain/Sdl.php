<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/**
 * A schema as GraphQL's schema language: an API schema or a service's subgraph schema. Not empty;
 * whether it builds is the comparison's to say (ApiComparison::problem()). Two are the same when
 * their text is the same, byte for byte (their hash).
 */
final readonly class Sdl
{
    /** @param non-empty-string $text */
    #[NoThrow]
    private function __construct(private string $text)
    {
    }

    /** The schema, or why it is none ($what names it in the error). */
    #[NoThrow]
    public static function from(string $text, string $what): self|InvalidSchema
    {
        return trim($text) === '' ? new InvalidSchema($what, 'it is empty') : new self($text);
    }

    /** @return non-empty-string */
    #[NoThrow]
    public function asString(): string
    {
        return $this->text;
    }

    /** The SHA-256 of the text, hexadecimal: what the store keeps a document by. */
    public function hash(): string
    {
        return hash('sha256', $this->text);
    }

    #[NoThrow]
    public function equals(self $other): bool
    {
        return $this->text === $other->text;
    }
}
