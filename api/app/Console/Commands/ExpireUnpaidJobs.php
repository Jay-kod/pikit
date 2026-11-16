<?php

namespace App\Console\Commands;

use App\Actions\Jobs\TransitionJobStatus;
use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Models\Job;
use App\Models\User;
use Illuminate\Console\Command;

class ExpireUnpaidJobs extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'jobs:expire-unpaid {--minutes=60 : The unpaid age threshold in minutes}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Expire and cancel jobs left in awaiting_payment beyond the threshold.';

    /**
     * Execute the console command.
     */
    public function handle(TransitionJobStatus $action): int
    {
        $minutes = (int) $this->option('minutes');
        $threshold = now()->subMinutes($minutes);

        $jobs = Job::where('status', JobStatus::AWAITING_PAYMENT)
            ->where('created_at', '<=', $threshold)
            ->get();

        if ($jobs->isEmpty()) {
            $this->info('No expired unpaid jobs found.');
            return self::SUCCESS;
        }

        $systemActor = User::where('role', UserRole::ADMIN)->first();

        $count = 0;
        foreach ($jobs as $job) {
            $actor = $systemActor ?? $job->customer;

            $action->execute(
                job: $job,
                toStatus: JobStatus::CANCELLED,
                actor: $actor,
                note: "Auto-expired: unpaid after {$minutes} minutes."
            );

            $count++;
        }

        $this->info("Successfully expired {$count} unpaid delivery job(s).");

        return self::SUCCESS;
    }
}
