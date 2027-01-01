<?php

namespace Tests\Unit;

use App\Services\Updates\UpdateFilesystem;
use Tests\TestCase;

class UpdateFilesystemTest extends TestCase
{
    private ?string $directory = null;

    protected function tearDown(): void
    {
        if ($this->directory !== null && is_dir($this->directory)) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->directory, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($iterator as $item) {
                $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            }
            rmdir($this->directory);
        }

        parent::tearDown();
    }

    public function test_ensure_directory_creates_nested_directories_and_is_idempotent(): void
    {
        $filesystem = app(UpdateFilesystem::class);
        $this->directory = sys_get_temp_dir().'/cuckooremind-fs-test-'.bin2hex(random_bytes(5));
        $nested = $this->directory.'/a/b';

        $filesystem->ensureDirectory($nested);
        $this->assertDirectoryExists($nested);

        $filesystem->ensureDirectory($nested);
        $this->assertDirectoryExists($nested);
    }

    public function test_remove_directory_deletes_nested_files_and_directories(): void
    {
        $filesystem = app(UpdateFilesystem::class);
        $this->directory = sys_get_temp_dir().'/cuckooremind-fs-test-'.bin2hex(random_bytes(5));
        mkdir($this->directory.'/a/b', 0750, true);
        file_put_contents($this->directory.'/a/b/file.txt', 'content');
        file_put_contents($this->directory.'/root.txt', 'root');

        $filesystem->removeDirectory($this->directory);

        $this->assertDirectoryDoesNotExist($this->directory);
    }

    public function test_remove_directory_does_nothing_when_directory_does_not_exist(): void
    {
        $filesystem = app(UpdateFilesystem::class);
        $this->directory = sys_get_temp_dir().'/cuckooremind-fs-test-'.bin2hex(random_bytes(5));

        $filesystem->removeDirectory($this->directory);

        $this->assertDirectoryDoesNotExist($this->directory);
    }
}
