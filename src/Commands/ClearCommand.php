<?php

namespace Priyank57\WorthIt\Commands;

use Illuminate\Console\Command;
use Priyank57\WorthIt\SampleStore;

class ClearCommand extends Command
{
    protected $signature = 'worth-it:clear';

    protected $description = 'Delete the measured requests and start again';

    public function handle(SampleStore $store): int
    {
        $store->clear();

        $this->components->info('The measured requests have been deleted.');

        return self::SUCCESS;
    }
}
