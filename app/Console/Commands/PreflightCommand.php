<?php

namespace App\Console\Commands;

use App\Support\SystemChecks;
use Illuminate\Console\Command;

class PreflightCommand extends Command
{
    protected $signature = 'hazri:preflight';

    protected $description = 'Check this installation is ready for production use';

    public function handle(SystemChecks $checks): int
    {
        $results = $checks->run();
        $this->table(['Area', 'Check', 'Result', 'Detail'], array_map(fn (array $check) => [
            $check['group'], $check['label'], strtoupper($check['status']), $check['detail'],
        ], $results));

        $failures = array_filter($results, fn (array $check) => $check['status'] === 'fail');
        $this->line('This ran in the command-line PHP. Open Settings > System status to check the web server PHP as well.');
        if ($failures !== []) {
            $this->error(count($failures).' check(s) failed.');

            return self::FAILURE;
        }
        $this->info('No failed checks.');

        return self::SUCCESS;
    }
}
