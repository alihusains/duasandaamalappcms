<?php

namespace App\Console\Commands;

use App\Services\MajmuoService;
use Illuminate\Console\Command;

class MajmuoReplaceHtmlCommand extends Command
{
    protected $signature = 'majmuo:replace-html
        {--min=50 : Minimum Arabic word match percent}
        {--dry-run : Report what would change without writing to the database}
        {--dua=* : Only process these mapped majmuo dua ids}';

    protected $description = 'Replace old HTML item rows with line-by-line majmuo rows when Arabic content matches the mapped dua';

    public function handle(MajmuoService $majmuo): int
    {
        ini_set('memory_limit', '512M');

        $min = (float) $this->option('min');
        $dryRun = (bool) $this->option('dry-run');
        $onlyDuas = array_values(array_filter(array_map('intval', (array) $this->option('dua')), fn (int $id): bool => $id > 0));

        $stats = $majmuo->replaceQualifyingHtmlWithLines($min, $dryRun, $onlyDuas);

        $this->info(sprintf(
            '%s: %d mapped item(s), %d %s, %d error(s), %d skipped. Threshold: %s%% Arabic word match.',
            $dryRun ? 'Dry run' : 'Replacement complete',
            $stats['mapped_items'],
            $stats['replaced'],
            $dryRun ? 'would be replaced' : 'replaced',
            $stats['errors'],
            $stats['skipped'],
            number_format($min, 1)
        ));

        $rows = array_map(fn (array $r): array => [
            $r['item_id'],
            $r['category_id'],
            $r['dua_id'],
            number_format((float) $r['percent'], 1).'%',
            $r['status'].(isset($r['inserted']) ? ' ('.$r['inserted'].' line(s))' : ''),
            mb_strimwidth($r['title'] ?: '—', 0, 36, '…'),
            mb_strimwidth($r['dua_name'] ?: '—', 0, 44, '…'),
        ], $stats['items']);

        if ($rows !== []) {
            $this->table(['Item', 'Cat', 'Dua', 'Match', 'Status', 'Old title', 'Majmuo dua'], $rows);
        }

        $skippedRows = array_map(fn (array $s): array => [
            $s['item_id'],
            mb_strimwidth($s['title'] ?: '—', 0, 36, '…'),
            $s['reason'],
        ], $stats['skipped_items']);

        if ($skippedRows !== []) {
            $this->table(['Skipped item', 'Old title', 'Reason'], $skippedRows);
        }

        return $stats['errors'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
