<?php

namespace App\Console\Commands;

use App\Services\Admin\SystemHealthService;
use Illuminate\Console\Command;

class CheckSystemHealth extends Command
{
    protected $signature = 'system:check-health';

    protected $description = 'Run live health probes across system components and update active incident status';

    public function handle(SystemHealthService $healthService): int
    {
        $overview = $healthService->overview(runLiveChecks: true);
        $summary = $overview['summary'] ?? [];
        $components = $overview['components'] ?? [];

        foreach ($components as $component) {
            $status = strtoupper((string) ($component['status'] ?? 'unknown'));
            $name = (string) ($component['name'] ?? $component['id'] ?? 'Component');
            $message = (string) ($component['message'] ?? '');

            $this->line("[{$status}] {$name}: {$message}");
        }

        $overall = strtoupper((string) ($summary['overall_status'] ?? 'unknown'));
        $openIncidents = (int) ($summary['open_incidents_count'] ?? 0);
        $this->info("Overall status: {$overall} (open incidents: {$openIncidents})");

        return ($summary['critical_count'] ?? 0) > 0 ? self::FAILURE : self::SUCCESS;
    }
}
