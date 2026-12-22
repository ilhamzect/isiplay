<?php

namespace App\Jobs;

use App\Domain\Catalog\CatalogImporter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ImportCatalog implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    /** @param list<string>|null $games */
    public function __construct(public string $distributor, public ?array $games = null) {}

    public function handle(CatalogImporter $importer): void
    {
        $importer->import($this->distributor, $this->games);
    }
}
