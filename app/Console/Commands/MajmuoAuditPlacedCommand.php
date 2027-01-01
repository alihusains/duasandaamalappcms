<?php

namespace App\Console\Commands;

use App\Services\MajmuoService;
use Illuminate\Console\Command;

class MajmuoAuditPlacedCommand extends Command
{
    protected $signature = 'majmuo:audit-placed';

    protected $description = 'Mark pending new duas whose content already exists in the app (Arabic text check)';

    public function handle(MajmuoService $majmuo): int
    {
        try {
            $stats = $majmuo->auditPlacedDuas();
        } catch (\Throwable $e) {
            $this->error('Audit failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('Audited '.$stats['audited'].' pending new dua(s): '.$stats['in_app'].' already in app, '.$stats['not_added'].' not added yet.');

        return self::SUCCESS;
    }
}
