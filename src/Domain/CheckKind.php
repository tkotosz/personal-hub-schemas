<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Why a candidate was checked: the platform composing what runs (it publishes when the check
 * allows it), or a service about to be deployed (it never publishes).
 */
enum CheckKind: string
{
    case Compose = 'compose';
    case Deploy = 'deploy';
}
