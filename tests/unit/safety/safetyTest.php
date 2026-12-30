<?php

declare(strict_types=1);

namespace SafetyTests;

use Brace\Exceptions\SyntaxError;
use Brace\Parser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class SafetyTest extends TestCase
{
    private const PAYLOAD = '{{SafetyTests\SafetyTest::spy("data")}}';

    /** @var array<int, string> */
    private static array $spy_calls = [];

    protected function setUp(): void
    {
        self::$spy_calls = [];
    }

    public static function spy(string $argument): bool
    {
        self::$spy_calls[] = $argument;
        return true;
    }

    private static function render(string $template, array $dataset = [], ?callable $setup = null): string
    {
        $brace = new Parser();
        $brace->template_path = __DIR__ . '/templates/';

        if ($setup) {
            $setup($brace);
        }

        return $brace->parseInputString($template, $dataset, false)->return();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function blocksShowingData(): array
    {
        return [
            'if' => ["{{ if d }}\n{{ d }}\n{{ end }}"],
            'else' => ["{{ if nope }}\nno\n{{ else }}\n{{ d }}\n{{ end }}"],
            'each' => ["{{ each rows as r }}\n{{ r }}\n{{ end }}"],
            'nested' => ["{{ if d }}\n    {{ each rows as r }}\n        {{ if r }}\n        {{ r }}\n        {{ end }}\n    {{ end }}\n{{ end }}"],
            'loop' => ["{{ loop 1 }}\n{{ emit() }}\n{{ end }}"],
        ];
    }

    #[DataProvider('blocksShowingData')]
    public function testTemplateSyntaxInDataIsNotRun(string $template): void
    {
        // The deprecated name() syntax is matched in the data, but is not registered
        set_error_handler(fn() => true, E_USER_DEPRECATED);

        try {
            $dataset = ['d' => self::PAYLOAD, 'rows' => [self::PAYLOAD]];
            $setup = fn(Parser $brace) => $brace->registerCallable('emit', fn() => self::PAYLOAD);

            $this->assertStringContainsString(self::PAYLOAD, self::render($template, $dataset, $setup));
            $this->assertSame([], self::$spy_calls);

            // Previous behaviour is available on request
            self::render($template, $dataset, function (Parser $brace) use ($setup) {
                $setup($brace);
                $brace->rescan_block_output = true;
            });
            $this->assertNotSame([], self::$spy_calls);
        } finally {
            restore_error_handler();
        }
    }

    public function testStaticMethodsInTemplatesStillRun(): void
    {
        $this->assertSame("yes\n", self::render(
            "{{ if SafetyTests\\SafetyTest::spy(\"template\") }}\nyes\n{{ end }}",
        ));
        $this->assertSame(['template'], self::$spy_calls);
    }

    public function testDataCanNotReadOtherValues(): void
    {
        $dataset = ['name' => '{{ secret }}', 'secret' => 'S3CRET'];

        $this->assertSame("{{ secret }}\n", self::render("{{ if name }}\n{{ name }}\n{{ end }}", $dataset));
        $this->assertSame("{{ secret }} S3CRET\n", self::render('{{ name }} {{ secret }}', $dataset));
    }

    #[RunInSeparateProcess]
    public function testWordPressShortcodesDoNotRunSyntaxInData(): void
    {
        eval('function do_shortcode(string $content): string { return "<" . $content . ">"; }');
        set_error_handler(fn() => true, E_USER_DEPRECATED);

        $this->assertSame("<[a id=\"5\"]>\n", self::render('[a id="{{ id }}"]', ['id' => 5]));
        $this->assertStringContainsString(self::PAYLOAD, self::render('{{ d }}', ['d' => '[' . self::PAYLOAD . ']']));
        $this->assertSame([], self::$spy_calls);

        restore_error_handler();
    }

    public function testScriptsFollowBlockConditions(): void
    {
        $template = "a\n{{ if x }}\n<script>\n\n<!-- {{ x }}\nlet a = [1];\n</script>\n<p>x</p>\n{{ else }}\nno\n{{ end }}\nb";

        $this->assertSame("a\nno\nb\n", self::render($template));
        $this->assertSame(
            "a\n<script>\n\n<!-- 1\nlet a = [1];\n</script>\n<p>x</p>\nb\n",
            self::render($template, ['x' => 1]),
        );
    }

    public function testScriptsRepeatInEach(): void
    {
        $this->assertSame(
            "<script>f(1)</script>\n<script>f(2)</script>\n",
            self::render("{{ each n as i }}\n<script>f({{ i }})</script>\n{{ end }}", ['n' => [1, 2]]),
        );
    }

    public function testSettingsApplyInsideBlocks(): void
    {
        $this->assertSame("Loaded 1\n", self::render(
            "{{ if x }}\n[@include custom]\n{{ end }}",
            ['x' => 1],
            fn(Parser $brace) => $brace->template_ext = 'html',
        ) . "\n");
        $this->assertSame("<!-- keep -->\n", self::render(
            "{{ if x }}\n<!-- keep -->\n{{ end }}",
            ['x' => 1],
            fn(Parser $brace) => $brace->remove_comment_blocks = false,
        ));
    }

    public function testLongTemplateLines(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'brace');
        $padding = str_repeat('x', 4090);
        file_put_contents($file . '.tpl', $padding . '{{ name }}');

        try {
            $brace = new Parser();
            $brace->template_path = dirname($file) . '/';
            $this->assertSame($padding . 'Dave', $brace->parse(basename($file), ['name' => 'Dave'], false)->return());
        } finally {
            unlink($file);
            unlink($file . '.tpl');
        }
    }

    public function testUnexpectedValuesDoNotCrash(): void
    {
        $this->assertSame("ab\n", self::render('a{{ x }}b', ['x' => [1]]));
        $this->assertSame("ab\n", self::render('a{{ COUNT(x) }}b', ['x' => 'text']));
        $this->assertSame("5\n", self::render('{{ f() }}', [], fn(Parser $b) => $b->registerCallable('f', fn() => 5)));
        $this->assertSame("\n", self::render('{{ f() }}', [], fn(Parser $b) => $b->registerCallable('f', fn() => null)));
        $this->assertSame("5\n", self::render('[f]', [], fn(Parser $b) => $b->regShortcode('f', fn() => 5)));
    }

    public function testRecursiveIncludesAreStopped(): void
    {
        foreach (['self', 'self-in-block'] as $template) {
            try {
                self::render("[@include $template]", ['n' => 1]);
                $this->fail('Expected a syntax error');
            } catch (SyntaxError $error) {
                $this->assertSame('Includes are nested more than 500 levels deep', $error->getMessage());
            }
        }
    }

    public function testParserIsUsableAfterSyntaxError(): void
    {
        $brace = new Parser();
        $brace->template_path = __DIR__ . '/templates/';

        try {
            $brace->parse('unclosed', ['x' => 1], false);
            $this->fail('Expected a syntax error');
        } catch (SyntaxError $error) {
            $this->assertStringEndsWith('unclosed.tpl', $error->getFile());
            $this->assertSame(3, $error->getLine());
        }

        $this->assertSame("Hi 1\n", $brace->clear()->parseInputString('Hi {{ x }}', ['x' => 1], false)->return());
    }
}
