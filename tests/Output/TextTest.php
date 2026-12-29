<?php

namespace LuanyCli\Tests\Output;

use LuanyCli\Output\Messages;
use LuanyCli\Output\Output;
use LuanyCli\Support\Portuguese;
use LuanyCli\Support\Text;
use PHPUnit\Framework\TestCase;

/** A Portuguese project must not answer in English. */
class TextTest extends TestCase
{
    protected function tearDown(): void
    {
        Output::reset();
    }

    public function test_every_text_in_the_code_has_a_translation_with_the_same_values(): void
    {
        $translations = Messages::catalog('texts.pt');
        $seen = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/src', \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $tokens = array_values(array_filter(\PhpToken::tokenize((string) file_get_contents($file->getPathname())), static fn (\PhpToken $t): bool => !$t->isIgnorable()));
            foreach ($tokens as $i => $token) {
                if ($token->text !== 'Text' || $tokens[$i + 2]->text !== 't' || $tokens[$i + 3]->text !== '(') {
                    continue;
                }
                // Every string of the first argument: Text::t($one ? '1 file' : '{count} files', …)
                for ($depth = 1, $j = $i + 4; $depth > 0 && !($depth === 1 && $tokens[$j]->text === ','); $j++) {
                    $depth += match ($tokens[$j]->text) { '(', '[' => 1, ')', ']' => -1, default => 0 };
                    if ($tokens[$j]->is(T_CONSTANT_ENCAPSED_STRING)) {
                        $seen[] = eval('return ' . $tokens[$j]->text . ';');
                    } elseif ($tokens[$j]->is(T_START_HEREDOC)) {
                        $seen[] = eval('return ' . $tokens[$j]->text . $tokens[$j + 1]->text . $tokens[$j + 2]->text . ';');
                    } else {
                        $this->assertFalse($tokens[$j]->is(T_ENCAPSED_AND_WHITESPACE) && !$tokens[$j - 1]->is(T_START_HEREDOC), "{$file}: a variable inside the text: {$tokens[$j]->text}");
                    }
                }
            }
        }
        $this->assertGreaterThan(180, count($seen));
        foreach (array_unique($seen) as $english) {
            $this->assertArrayHasKey($english, $translations);
        }
        $values = static function (string $text): array {
            preg_match_all('/\{\w+\}/', $text, $m);
            sort($m[0]);

            return $m[0];
        };
        foreach ($translations as $english => $portuguese) {
            $this->assertSame($values($english), $values($portuguese), $english);
            preg_match_all('/\bluany ([a-z]+(?::[a-z]+)?)/', $portuguese, $commands);
            foreach ($commands[1] as $command) {
                $this->assertNull(Portuguese::commandAlias($command), "English command in: {$portuguese}");
            }
        }
    }

    public function test_every_command_is_described_in_portuguese(): void
    {
        foreach (Portuguese::COMMANDS as $english) {
            $this->assertArrayHasKey('cmd.' . $english, Messages::catalog('pt'));
        }
    }

    public function test_commands_and_arguments_are_named_as_the_developer_calls_them(): void
    {
        $this->assertSame('luany criar:modelo <Nome>', Portuguese::commands('luany make:model <ModelName>'));
        $this->assertSame('luany migrar, luany atualizar e luany/cli', Portuguese::commands('luany migrate, luany self-update e luany/cli'));
        $this->assertSame('luany dev', Portuguese::commands('luany dev'));
    }

    public function test_the_language_is_the_one_of_the_project(): void
    {
        $this->assertSame('Port', Text::t('Port'));
        Output::begin(new Output(language: 'pt'));
        $this->assertSame('Opção desconhecida [--x].', Text::t('Unknown option [{arg}].', ['arg' => '--x']));
        $this->assertSame('Ação  ', Text::pad(Text::t('Action'), 6));
        $this->assertSame('No translation', Text::t('No translation'));
        $this->assertStringStartsWith('texto, texto_longo, inteiro, decimal', Portuguese::fieldTypes());
    }
}
