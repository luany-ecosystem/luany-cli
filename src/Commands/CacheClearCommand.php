<?php

namespace LuanyCli\Commands;

use LuanyCli\BaseCommand;
use LuanyCli\Output\Output;
use LuanyCli\Output\StructuredCommand;
use LuanyCli\Env;
use LuanyCli\Support\DataCache;
use LuanyCli\Support\PageCache;

class CacheClearCommand extends BaseCommand implements StructuredCommand
{
    public function name(): string
    {
        return 'cache:clear';
    }

    public function description(): string
    {
        return 'Clear compiled views, cached pages and cached values';
    }

    /** @param array<int, string> $args */
    public function handle(array $args): void
    {
        $path  = Env::basePath() . '/storage/cache/views';
        $files = glob($path . '/*.php') ?: [];

        $out = Output::current();
        foreach ($files as $file) {
            $out->planned('delete', 'storage/cache/views/' . basename($file));
            if (!$out->dryRun) {
                unlink($file);
            }
        }

        $pages = !$out->dryRun && PageCache::forget(Env::basePath());

        $values = $out->dryRun ? 0 : DataCache::flush(Env::basePath());

        $out->data(['removed' => $out->dryRun ? 0 : count($files), 'pages' => $pages, 'values' => $values]);
        $out->say($out->dryRun ? 'LUANY-CACHE-002' : 'LUANY-CACHE-001', ['count' => count($files)], $out->dryRun ? 'info' : 'success');
        if ($pages) {
            $out->say('LUANY-CACHE-003', [], 'success');
        }
        if ($values > 0) {
            $out->say('LUANY-CACHE-004', ['count' => $values], 'success');
        }
    }
}

