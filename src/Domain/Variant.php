<?php

declare(strict_types=1);

namespace App\Domain;

/** One of the platform's two APIs: the admin API (private data, behind the login) or the public one. */
enum Variant: string
{
    case Admin = 'admin';
    case Public = 'public';
}
