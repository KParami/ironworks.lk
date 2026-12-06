<?php

namespace App\Console\Commands;

use App\Domain\Privacy\Services\RetentionService;
use Illuminate\Console\Command;

class RetentionCommand extends Command
{
    protected $signature = 'ironworks:retention {--dry-run : Only count, delete nothing}';

    protected $description = 'Apply the data retention schedule (expired codes and tokens, closed files, accounts past their recovery window)';

    public function handle(RetentionService $retention): int
    {
        $counts = $retention->run((bool) $this->option('dry-run'));
        $this->table(['Data', $this->option('dry-run') ? 'Would remove' : 'Removed'], collect($counts)->map(fn ($n, $k) => [$k, $n])->values()->all());

        return self::SUCCESS;
    }
}
