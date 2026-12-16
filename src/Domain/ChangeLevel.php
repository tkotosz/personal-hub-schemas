<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * How much a change can hurt a client: a breaking one breaks a client that uses what changed; a
 * dangerous one may change what a client gets (a new enum value, a new optional argument); a safe
 * one is an addition.
 */
enum ChangeLevel: string
{
    case Breaking = 'breaking';
    case Dangerous = 'dangerous';
    case Safe = 'safe';
}
