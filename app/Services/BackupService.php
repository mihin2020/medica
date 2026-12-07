<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Setting;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Sauvegarde de la base MySQL (mysqldump) dans storage/app/backups.
 * Conserve les 14 dernières sauvegardes.
 */
class BackupService
{
    public function run(): array
    {
        $db = config('database.connections.mysql');
        $dir = storage_path('app/backups');
        File::ensureDirectoryExists($dir);
        $file = $dir.DIRECTORY_SEPARATOR.'medica-'.now()->format('Y-m-d_His').'.sql';

        try {
            $process = new Process([
                config('services.backup.mysqldump'),
                '--host='.$db['host'], '--port='.$db['port'], '--user='.$db['username'],
                '--single-transaction', '--routines', '--default-character-set=utf8mb4',
                '--result-file='.$file, $db['database'],
            ], null, ['MYSQL_PWD' => (string) $db['password']]);
            $process->setTimeout(300)->run();

            if (! $process->isSuccessful() || ! is_file($file) || filesize($file) === 0) {
                throw new \RuntimeException(trim($process->getErrorOutput()) ?: 'mysqldump n’a produit aucun fichier.');
            }

            $this->prune($dir);
            $result = ['status' => 'success', 'at' => now()->format('d/m/Y H:i'), 'file' => basename($file),
                'message' => 'Sauvegarde réussie ('.round(filesize($file) / 1024).' Ko).'];
        } catch (Throwable $e) {
            @unlink($file);
            $result = ['status' => 'failed', 'at' => now()->format('d/m/Y H:i'), 'file' => null,
                'message' => 'Échec de la sauvegarde : '.mb_strimwidth($e->getMessage(), 0, 200, '…')];
        }

        Setting::put('last_backup', $result);
        AuditLog::record('backup.'.$result['status'], $result['message'], null, ['actor' => 'Système']);

        return $result;
    }

    private function prune(string $dir): void
    {
        collect(File::files($dir))
            ->filter(fn ($f) => str_ends_with($f->getFilename(), '.sql'))
            ->sortByDesc(fn ($f) => $f->getMTime())
            ->slice(14)
            ->each(fn ($f) => File::delete($f->getPathname()));
    }
}
