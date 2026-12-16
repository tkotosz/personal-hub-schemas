<?php

declare(strict_types=1);

namespace App\Presentation\Cli;

use App\Presentation\Cli\Migrate\MigrateCommand;
use Turnout\Console\Commands;

/** The console commands `vendor/bin/turnout` lists beside its own: the `-migrate` container runs `db:migrate`. */
final readonly class Cli implements Commands
{
    public function commands(): array
    {
        return [
            MigrateCommand::class,
        ];
    }
}
