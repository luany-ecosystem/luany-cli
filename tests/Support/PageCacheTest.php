<?php

namespace LuanyCli\Tests\Support;

use LuanyCli\Support\PageCache;
use PHPUnit\Framework\TestCase;

class PageCacheTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/luany_cli_pages_' . bin2hex(random_bytes(4));
        mkdir($this->base, 0777, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->base));
    }

    public function test_forget_writes_a_new_epoch(): void
    {
        mkdir($this->base . '/storage/cache/pages', 0777, true);
        file_put_contents($this->base . '/storage/cache/pages/epoch', 'old');

        $this->assertTrue(PageCache::forget($this->base));

        $epoch = (string) file_get_contents($this->base . '/storage/cache/pages/epoch');
        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $epoch);
        $this->assertSame([], glob($this->base . '/storage/cache/pages/*.tmp') ?: [], 'no temporary file left');
    }

    public function test_nothing_to_forget_when_the_page_cache_never_ran(): void
    {
        $this->assertFalse(PageCache::forget($this->base));
        $this->assertDirectoryDoesNotExist($this->base . '/storage/cache/pages');
    }

    public function test_page_cache_path_from_the_environment(): void
    {
        file_put_contents($this->base . '/.env', "PAGE_CACHE_PATH=var/pages\n");
        $this->assertSame($this->base . '/var/pages', PageCache::directory($this->base));

        file_put_contents($this->base . '/.env', "PAGE_CACHE_PATH=/srv/shared/pages/\n");
        $this->assertSame('/srv/shared/pages', PageCache::directory($this->base));

        file_put_contents($this->base . '/.env', "APP_NAME=x\n");
        $this->assertSame($this->base . '/storage/cache/pages', PageCache::directory($this->base));
    }
}
