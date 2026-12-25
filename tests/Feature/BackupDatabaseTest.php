<?php

use Illuminate\Support\Facades\File;

// Nightly database backups (#162)

beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/involeaf-backup-test-'.uniqid();
    $this->db = $this->dir.'/app.sqlite';
    File::ensureDirectoryExists($this->dir);
    touch($this->db);
    $pdo = new PDO('sqlite:'.$this->db);
    $pdo->exec("CREATE TABLE invoices (id INTEGER PRIMARY KEY, number TEXT); INSERT INTO invoices (number) VALUES ('INV-1')");
    config([
        'database.connections.backup_test' => ['driver' => 'sqlite', 'database' => $this->db, 'prefix' => ''],
        'backup.path' => $this->dir.'/backups',
    ]);
});

afterEach(fn () => File::deleteDirectory($this->dir));

it('saves a gzipped copy that restores, and removes copies older than 14 days', function () {
    File::ensureDirectoryExists($this->dir.'/backups');
    touch($old = $this->dir.'/backups/backup_test-2020-01-01-000000.sqlite.gz', now()->subDays(15)->timestamp);
    touch($recent = $this->dir.'/backups/backup_test-recent.sqlite.gz', now()->subDays(3)->timestamp);

    $this->artisan('db:backup', ['--connection' => 'backup_test'])->expectsOutputToContain('removed 1 older')->assertSuccessful();

    $copies = collect(File::files($this->dir.'/backups'))->map->getFilename()->reject(fn ($f) => $f === 'backup_test-recent.sqlite.gz')->values();
    expect(File::exists($old))->toBeFalse()->and(File::exists($recent))->toBeTrue()->and($copies)->toHaveCount(1);

    // Restoring: gunzip it and open it
    file_put_contents($restored = $this->dir.'/restored.sqlite', gzdecode(file_get_contents($this->dir.'/backups/'.$copies[0])));
    expect((new PDO('sqlite:'.$restored))->query('SELECT number FROM invoices')->fetchColumn())->toBe('INV-1');
});

it('reports a failed backup and leaves no half-written file', function () {
    config(['database.connections.backup_test.database' => $this->dir.'/missing.sqlite']);

    $this->artisan('db:backup', ['--connection' => 'backup_test'])->assertFailed();

    expect(File::isDirectory($this->dir.'/backups') ? File::files($this->dir.'/backups') : [])->toBe([]);
});
