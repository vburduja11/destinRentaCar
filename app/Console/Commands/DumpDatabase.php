<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * docs/DEPLOY-CHEMICLOUD.md: a nightly gzipped mysqldump in storage/app/backups/mysql, kept drc.retention.db_dumps
 * days (14). A plain SQL copy next to the encrypted spatie backup and the host's JetBackup. The password goes in a
 * temporary 0600 options file, never on the command line (other users on a shared server can read `ps`).
 */
class DumpDatabase extends Command
{
    protected $signature = 'db:dump';

    protected $description = 'Write a gzipped mysqldump to storage/app/backups/mysql and delete dumps past their retention';

    public const DIR = 'mysql';

    public function handle(): int
    {
        $db = (array) config('database.connections.'.config('database.default'));
        $disk = Storage::disk('backups');
        $disk->makeDirectory(self::DIR);
        $file = self::DIR.'/destin-'.now()->format('Y-m-d-His').'.sql.gz';
        $target = $disk->path($file);

        $options = storage_path('app/private/.my-'.Str::random(16).'.cnf');
        File::ensureDirectoryExists(dirname($options));
        File::put($options, $this->optionsFile($db));
        chmod($options, 0600);

        try {
            $result = Process::timeout(1800)->run(sprintf(
                'set -o pipefail; mysqldump --defaults-extra-file=%s --single-transaction --quick --no-tablespaces --routines --triggers --default-character-set=utf8mb4 %s | gzip -6 > %s',
                escapeshellarg($options),
                escapeshellarg((string) ($db['database'] ?? '')),
                escapeshellarg($target),
            ));
        } finally {
            File::delete($options);
        }

        if (! $result->successful() || ! is_file($target) || filesize($target) === 0) {
            File::delete($target);
            $this->error('Database dump failed: '.trim($result->errorOutput() ?: 'mysqldump wrote nothing'));

            return self::FAILURE;
        }

        $removed = $this->prune();
        $this->info("Saved storage/app/backups/{$file}; {$removed} old dump(s) removed.");

        return self::SUCCESS;
    }

    /** @param  array<string, mixed>  $db */
    private function optionsFile(array $db): string
    {
        $line = fn (string $key, mixed $value) => filled($value) ? $key.'="'.addcslashes((string) $value, '"\\')."\"\n" : '';

        return "[client]\n"
            .$line('user', $db['username'] ?? null)
            .$line('password', $db['password'] ?? null)
            .$line('host', $db['host'] ?? null)
            .$line('port', $db['port'] ?? null)
            .$line('socket', $db['unix_socket'] ?? null);
    }

    private function prune(): int
    {
        $disk = Storage::disk('backups');
        $before = now()->subDays(max(1, (int) config('drc.retention.db_dumps', 14)))->timestamp;
        $old = array_filter($disk->files(self::DIR), fn (string $f) => str_ends_with($f, '.sql.gz') && $disk->lastModified($f) < $before);
        $disk->delete($old);

        return count($old);
    }
}
