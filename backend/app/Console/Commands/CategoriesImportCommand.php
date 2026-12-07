<?php

namespace App\Console\Commands;

use App\Domain\Catalog\Services\CategoryImporter;
use Illuminate\Console\Command;

class CategoriesImportCommand extends Command
{
    protected $signature = 'ironworks:categories-import {path? : CSV file (default: the reviewed seed)} {--dry-run : Check and count only; change nothing}';

    protected $description = 'Import service categories from the seed CSV (safe to run again: no duplicates, no deletes, staff edits kept)';

    public function handle(CategoryImporter $importer): int
    {
        $path = (string) ($this->argument('path') ?? database_path('data/service_categories_v1.csv'));
        $r = $importer->import($path, (bool) $this->option('dry-run'));
        $this->info(($this->option('dry-run') ? '[dry run] ' : '')."created {$r['created']}, updated {$r['updated']}, unchanged {$r['unchanged']}");

        return self::SUCCESS;
    }
}
