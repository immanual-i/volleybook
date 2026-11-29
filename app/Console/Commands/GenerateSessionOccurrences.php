<?php

namespace App\Console\Commands;

use App\Actions\Series\GenerateRecurringSessions;
use App\Models\SessionSeries;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class GenerateSessionOccurrences extends Command
{
    protected $signature = 'volleyhub:generate-sessions';

    protected $description = 'Generate future private drafts for active weekly series using current owner permissions';

    public function handle(GenerateRecurringSessions $generate): int
    {
        $failures = 0;
        SessionSeries::where('is_active', true)->whereHas('group', fn ($query) => $query->where('slug', config('volleyhub.default_group_slug'))->where('is_active', true))
            ->with('owner')->chunkById(50, function ($seriesList) use ($generate, &$failures) {
                foreach ($seriesList as $series) {
                    try {
                        $report = $generate->execute($series->owner, $series);
                        $this->info('Series '.$series->id.': '.$report['created'].' new drafts, '.count($report['skipped']).' DST exceptions.');
                        foreach ($report['skipped'] as $issue) {
                            $this->warn($issue['date'].': '.$issue['reason']);
                        }
                    } catch (AuthorizationException) {
                        $this->warn('Series '.$series->id.' skipped: automation owner no longer has verified organiser access.');
                        Log::warning('Weekly generation skipped for revoked owner.', ['series_id' => $series->id]);
                    } catch (Throwable $exception) {
                        $failures++;
                        report($exception);
                        $this->error('Series '.$series->id.' could not be generated; check the application log.');
                    }
                }
            });

        return $failures > 0 ? self::FAILURE : self::SUCCESS;
    }
}
