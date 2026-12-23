<?php

namespace App\Console\Commands;

use App\Models\SheetFeed;
use App\Support\AvailableSheetSync;
use Illuminate\Console\Command;
use Throwable;

class SyncAvailableSheetsCommand extends Command
{
    protected $signature = 'sheets:sync-available
                            {feed? : Feed id (default: every feed with auto sync on)}
                            {--file= : Read rows from a CSV or JSON file instead of Google}
                            {--dry-run : Show what would change without saving}
                            {--force : Apply even if the sheet has not changed since the last check}';

    protected $description = 'Sync Available units from the connected Google Sheet tabs';

    public function handle(AvailableSheetSync $service): int
    {
        $feeds = $this->argument('feed')
            ? SheetFeed::query()->whereKey($this->argument('feed'))->get()
            : SheetFeed::query()->where('auto_sync', true)->get();

        if ($feeds->isEmpty()) {
            $this->line('No sheet feeds to sync.');

            return self::SUCCESS;
        }

        $grid = null;
        if ($file = $this->option('file')) {
            $body = (string) file_get_contents($file);
            $grid = str_ends_with(strtolower($file), '.json') ? json_decode($body, true) : $service->csvRows($body);
        }

        $failed = false;
        foreach ($feeds as $feed) {
            try {
                $report = $service->run($feed, null, (bool) $this->option('dry-run'), (bool) $this->option('force'), $grid);
            } catch (Throwable $e) {
                $failed = true;
                $this->error($feed->name.': '.$e->getMessage());

                continue;
            }
            if (! empty($report['unchanged_sheet'])) {
                $this->line($feed->name.': sheet unchanged.');

                continue;
            }
            $this->info(sprintf(
                '%s%s: %d units in tab, added %d, updated %d, unchanged %d, status conflicts %d, missing from tab %d, missing purchase price %d, unreadable rows %d.',
                $this->option('dry-run') ? '[preview] ' : '',
                $feed->name,
                $report['sheet_units'],
                $report['added'],
                $report['updated'],
                $report['unchanged'],
                count($report['conflicts']),
                count($report['missing_from_tab']),
                count($report['missing_price']),
                count($report['bad_rows'])
            ));
            if ($this->output->isVerbose()) {
                foreach ($report['changes'] as $change) {
                    $this->line('  '.$change['action'].' '.$change['plate'].' '.$change['unit'].' '.implode(', ', array_keys($change['fields'])));
                }
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
