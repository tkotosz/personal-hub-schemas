<?php

declare(strict_types=1);

namespace App\Presentation\Http;

use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Auth\Credentials;

use function Safe\preg_match;

/**
 * Who calls (personal-hub contract/files.md, "Callers and their identity"): the token is
 * `<caller>.<signature>`, the signature the base64url HMAC-SHA256 of `personal-hub:<caller>` with
 * `SERVICE_TOKEN_SECRET`, checked in constant time. The caller is a service's name, or `owner`
 * (`OWNER_TOKEN`: personal-hub's bin/compose-schema and bin/schema-check send it, as the gateways
 * do). Only the owner may check and publish. Nothing is stored: a new secret replaces every token.
 */
final readonly class Callers
{
    public const string OWNER = 'owner';

    public function __construct(private string $secret)
    {
    }

    /** The caller the request's bearer token names, when its signature holds; null otherwise. */
    public function of(ServerRequestInterface $request): ?string
    {
        $token = Credentials::bearer($request);
        if (
            $token === null
            || $this->secret === ''
            || preg_match('/^[a-z][a-z0-9_]*\.[A-Za-z0-9_-]+$/', $token) !== 1
        ) {
            return null;
        }
        [$caller, $signature] = explode('.', $token, 2) + ['', ''];
        $expected = rtrim(
            strtr(base64_encode(hash_hmac('sha256', 'personal-hub:' . $caller, $this->secret, true)), '+/', '-_'),
            '=',
        );

        return hash_equals($expected, $signature) ? $caller : null;
    }
}
