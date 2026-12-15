<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** No RefreshDatabase: SQLite cannot copy a database from inside a transaction. */
class BackupTest extends TestCase
{
    use DatabaseMigrations;

    public function test_backup_is_a_working_copy_and_old_ones_are_removed(): void
    {
        $storage = sys_get_temp_dir().'/smartbox-backup-test-'.getmypid();
        $this->app->useStoragePath($storage);
        File::ensureDirectoryExists("$storage/app/private/backups");
        touch($old = "$storage/app/private/backups/smartbox-2020-01-01-000000.sqlite.gz", now()->subDays(40)->getTimestamp());
        User::factory()->create(['email' => 'kept@example.com']);

        $this->artisan('db:backup')->expectsOutputToContain('Removed 1 old backups.')->assertSuccessful();

        $files = File::glob("$storage/app/private/backups/smartbox-*.sqlite.gz");
        $this->assertCount(1, $files);
        $this->assertFileDoesNotExist($old);
        file_put_contents("$storage/restored.sqlite", gzdecode(file_get_contents($files[0])));
        $restored = new \PDO("sqlite:$storage/restored.sqlite");
        $this->assertSame('kept@example.com', $restored->query('select email from users')->fetchColumn());
        $this->assertSame('600', substr(sprintf('%o', fileperms($files[0])), -3));

        File::deleteDirectory($storage);
    }
}
