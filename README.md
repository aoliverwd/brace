![PHPUnit](https://github.com/aoliverwd/brace/actions/workflows/ci.yml/badge.svg)
[![Latest Stable Version](https://poser.pugx.org/alexoliverwd/brace/v)](https://packagist.org/packages/alexoliverwd/brace)
[![License](https://poser.pugx.org/alexoliverwd/brace/license)](https://packagist.org/packages/alexoliverwd/brace)

<img src="https://github.com/aoliverwd/brace/wiki/branding/brace.svg" alt="Brace Logo" width="100">

# Brace

Brace is a lightweight templating syntax for PHP that uses a familiar `{{ double-brace }}` syntax. It shares similarities with popular templating engines such as [Mustache](https://mustache.github.io/), [Twig](https://twig.symfony.com/), [Smarty](https://www.smarty.net/), and [Latte](https://latte.nette.org/).

Designed to be simple and easy to adopt, Brace focuses on a low learning curve while remaining flexible enough for most templating needs. It provides essential functionality out of the box without requiring additional dependencies.

## Key Features:

1. [Variables](https://github.com/aoliverwd/brace/wiki/variables)
2. [Filters](https://github.com/aoliverwd/brace/wiki/filters)
3. [Conditional Statements](https://github.com/aoliverwd/brace/wiki/conditionals)
4. [Iterators](https://github.com/aoliverwd/brace/wiki/Iterators)
5. [Loops](https://github.com/aoliverwd/brace/wiki/loops)
6. [Function Hooks](https://github.com/aoliverwd/brace/wiki/callables)
7. [Shortcodes](https://github.com/aoliverwd/brace/wiki/shortcodes)
8. [Includes](https://github.com/aoliverwd/brace/wiki/includes)

## Syntax

By default, Brace loads `.tpl` files from the current directory. The following example loads multiple templates, `document-header.tpl`, `template.tpl`, and `document-footer.tpl`, and outputs them as a single HTML file.

```php
<?php

use Brace\Parser;

$brace = new Parser();

// Register filters
$brace->registerFilter('int', fn($content) => (int) $content);
$brace->registerFilter('decimal', fn($number) => number_format($number, 2));
$brace->registerFilter('uppercase', fn($content) => strtoupper($content));
$brace->registerFilter('titlecase', fn($content) => ucwords($content));
$brace->registerFilter('striptags', fn($content) => strip_tags($content));

// Register shortcode
$brace->regShortcode('add_to_basket_button', fn($attrs) => sprintf(
    '<button id="%d">Add to basket</button>',
    $attrs['product_id'],
));

$brace->parse('template, document-footer', [
    'name' => 'Jane Doe',
    'products' => [
        0 => [
            'id' => 1154,
            'price' => 22.66,
            'title' => 'Product Number One',
            'description' => 'This is a product description',
        ],
        1 => [
            'id' => 1156,
            'price' => 16,
            'title' => 'Product Number Two',
            'description' => 'This is another product description',
        ],
    ],
]);
```

Template:

```html
<!-- Simple HTML template -->
[@include document-header]

<main>
    <p>Hello World. My name is {{ name|titlecase || "John Doe" }}</p>

    <h1>Product List:</h1>
    {{ if products }}
    <p>Showing {{ COUNT(products) }} item(s)</p>
    <ul>
        {{ each products as product }}
        <li>
            <span>{{ product->title|uppercase }}</span>
            <span> {{ product->currancy_symbol || "&pound;" }}{{ product->price|decimal }} </span>
            <p>{{ product->description|striptags }}</p>

            [add_to_basket_button product_id="{{ product->id|int }}"]
        </li>
        {{ end }}
    </ul>
    {{ else }}
    <p>No products to list</p>
    {{ end }}
</main>
```

Result:

```html
<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="UTF-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <title>Brace Examples</title>
    </head>
    <body>
        <main>
            <p>Hello World. My name is Jane Doe</p>

            <h1>Product List:</h1>
            <p>Showing 2 item(s)</p>
            <ul>
                <li>
                    <span>PRODUCT NUMBER ONE</span>
                    <span> &pound;22.66 </span>
                    <p>This is a product description</p>

                    <button id="1154">Add to basket</button>
                </li>
                <li>
                    <span>PRODUCT NUMBER TWO</span>
                    <span> &pound;16.00 </span>
                    <p>This is another product description</p>

                    <button id="1156">Add to basket</button>
                </li>
            </ul>
        </main>
    </body>
</html>
```

## Security

Brace does not make untrusted content safe on its own. Keep the following in mind:

- **Output is not HTML-escaped.** Register a filter and use it for every untrusted value, for example `{{ name|esc }}`:

    ```php
    $brace->registerFilter('esc', fn($content) => htmlspecialchars((string) $content, ENT_QUOTES, 'UTF-8'));
    ```

- **Templates must be trusted.** A template can call any static PHP method, so never let users write templates.
- **Do not build include names from user input.** Include paths may contain `../`.
- **Shortcodes and `name()` calls inside data are still run.** If a value contains `[shortcode]` or `name()` text that matches a registered shortcode or callable, it is executed. Remove this syntax from untrusted values first.

`{{ }}` syntax inside data values is shown as plain text. Two properties control related behaviour:

| Property | Default | Purpose |
| --- | --- | --- |
| `$rescan_block_output` | `false` | Set to `true` to run `{{ }}` syntax held in data when it is displayed in a block, as earlier versions did. Unsafe with untrusted data. |
| `$max_include_depth` | `500` | Number of nested includes allowed before a `SyntaxError` is thrown. |

## Next Steps

[Getting Started](https://github.com/aoliverwd/brace/wiki/getting-started)
