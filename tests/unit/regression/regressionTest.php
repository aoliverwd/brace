<?php

declare(strict_types=1);

namespace RegressionTests;

use Brace\Parser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins the exact output of existing template features
 */
final class RegressionTest extends TestCase
{
    /**
     * @return array<string, array{string, array<mixed>, string}>
     */
    public static function cases(): array
    {
        $expected = json_decode((string) file_get_contents(__DIR__ . '/expected.json'), true);
        $return = [];

        foreach (require __DIR__ . '/cases.php' as $name => [$template, $dataset]) {
            $return[$name] = [$template, $dataset, $expected[$name]];
        }

        return $return;
    }

    #[DataProvider('cases')]
    public function testOutputIsUnchanged(string $template, array $dataset, string $expected): void
    {
        $this->assertSame($expected, self::parser()->parseInputString($template, $dataset, false)->return());

        // Rendering directly must produce the same output
        ob_start();
        self::parser()->parseInputString($template, $dataset, true);
        $this->assertSame($expected, ob_get_clean());
    }

    public static function parser(): Parser
    {
        $brace = new Parser();
        $brace->template_path = __DIR__ . '/templates/';
        $brace->registerFilter('upper', fn($value) => strtoupper($value));
        $brace->registerCallable('hello', fn($name) => "Hello $name");
        $brace->regShortcode('tag', fn($attributes) => '<tag ' . ($attributes['v'] ?? '-') . '>');

        return $brace;
    }
}
