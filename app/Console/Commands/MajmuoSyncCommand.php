<?php

namespace App\Console\Commands;

use App\Services\MajmuoService;
use Illuminate\Console\Command;

class MajmuoSyncCommand extends Command
{
    protected $signature = 'majmuo:sync
        {--full : Scan all mirror duas instead of only meta-changed ones}
        {--dry-run : Report what would change without writing to the database}
        {--events : Also sync events for all 12 Hijri months and rebuild event-aamal links}
        {--aamal : Rebuild events_aamal_list without syncing events}
        {--map : Run content-based auto-mapping (manual mappings are preserved)}
        {--skip-sync : Skip the duas mirror sync (use with --events, --aamal or --map)}';

    protected $description = 'Sync the Majmuo mirror, events, mapping and pending review queue (never edits approved local content)';

    public function handle(MajmuoService $majmuo): int
    {
        ini_set('memory_limit', '512M');

        $dryRun = (bool) $this->option('dry-run');
        $runSync = ! $this->option('skip-sync');
        $runEvents = (bool) $this->option('events');
        $runAamal = (bool) $this->option('aamal');
        $runMap = (bool) $this->option('map');

        if (! $runSync && ! $runEvents && ! $runAamal && ! $runMap) {
            $runSync = true;
        }

        if ($runSync) {
            try {
                $stats = $majmuo->sync((bool) $this->option('full'), $dryRun);
            } catch (\Throwable $e) {
                $this->error('Majmuo sync failed: '.$e->getMessage());

                return self::FAILURE;
            }

            $this->info(sprintf(
                '%s (%s): %d touched, %d new, %d changed, %d pending change(s), %d new dua(s), %d removed, %d skipped, %d failure(s).',
                $dryRun ? 'Majmuo dry run' : 'Majmuo sync complete',
                $stats['mode'],
                $stats['touched'],
                $stats['new'],
                $stats['changed'],
                $stats['pending'],
                $stats['new_duas'],
                $stats['removed_pending'],
                $stats['skipped'],
                $stats['failures']
            ));
        }

        if ($runEvents) {
            try {
                $eventStats = $majmuo->syncEvents($dryRun);
            } catch (\Throwable $e) {
                $this->error('Majmuo events sync failed: '.$e->getMessage());

                return self::FAILURE;
            }

            $this->info(sprintf(
                '%s: %d event(s) fetched, %d failed month(s), %d event-aamal link(s).',
                $dryRun ? 'Events dry run' : 'Events synced',
                $eventStats['fetched'],
                $eventStats['months_failed'],
                (int) ($eventStats['aamal']['rows'] ?? 0)
            ));
        } elseif ($runAamal) {
            try {
                $aamal = $majmuo->buildEventsAamalList($dryRun);
            } catch (\Throwable $e) {
                $this->error('Event-aamal rebuild failed: '.$e->getMessage());

                return self::FAILURE;
            }

            $this->info(sprintf(
                '%s events_aamal_list: %d row(s), %d of %d event(s) covered.',
                $dryRun ? 'Would rebuild' : 'Rebuilt',
                $aamal['rows'],
                $aamal['covered_events'],
                $aamal['total_events']
            ));
        }

        if ($runMap) {
            if ($dryRun) {
                $this->warn('Skipping auto-map because --dry-run is set (mapping writes mirror state).');
            } else {
                try {
                    $mapStats = $majmuo->mapDuas();
                } catch (\Throwable $e) {
                    $this->error('Majmuo auto-mapping failed: '.$e->getMessage());

                    return self::FAILURE;
                }

                $this->info(sprintf(
                    'Auto-map: %d matched, %d partial, %d unmatched, %d no content, %d manual preserved.',
                    $mapStats['matched'],
                    $mapStats['partial'],
                    $mapStats['unmatched'],
                    $mapStats['no_content'],
                    $mapStats['preserved_manual']
                ));
            }
        }

        return self::SUCCESS;
    }
}
