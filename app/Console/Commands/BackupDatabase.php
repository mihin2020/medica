<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;

class BackupDatabase extends Command
{
    protected $signature = 'medica:backup';

    protected $description = 'Sauvegarde la base de données';

    public function handle(BackupService $backups): int
    {
        $result = $backups->run();
        $result['status'] === 'success' ? $this->info($result['message']) : $this->error($result['message']);

        return $result['status'] === 'success' ? self::SUCCESS : self::FAILURE;
    }
}
