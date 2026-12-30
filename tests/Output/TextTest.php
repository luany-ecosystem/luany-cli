<?php

namespace LuanyCli\Tests\Output;

use LuanyCli\Support\Text;
use PHPUnit\Framework\TestCase;

class TextTest extends TestCase
{
    public function test_values_are_put_in_their_places(): void
    {
        $this->assertSame('Port', Text::t('Port'));
        $this->assertSame('Unknown option [--x].', Text::t('Unknown option [{arg}].', ['arg' => '--x']));
        $this->assertSame('{b} 1', Text::t('{a} {n}', ['a' => '{b}', 'b' => 'never', 'n' => 1]), 'a value is not a template');
    }

    public function test_pad_counts_letters_and_not_bytes(): void
    {
        $this->assertSame('Café  ', Text::pad('Café', 6));
    }

    /** One name per command: the Portuguese names of 1.x are gone. */
    public function test_portuguese_names_are_unknown_commands(): void
    {
        exec(PHP_BINARY . ' ' . escapeshellarg(dirname(__DIR__, 2) . '/bin/luany') . ' criar:modelo Post 2>&1', $output, $code);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('not found', implode("\n", $output));
    }
}
