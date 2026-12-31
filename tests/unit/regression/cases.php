<?php

declare(strict_types=1);

/**
 * Regression cases: name => [template string, dataset]
 *
 * The expected output of every case is stored in expected.json and was recorded
 * before the 2026 speed and safety work. Do not regenerate it to make a test pass.
 */

$rows = [
    ['id' => 1, 'name' => 'One', 'tags' => ['a', 'b'], 'on' => true],
    ['id' => 2, 'name' => 'Two', 'tags' => [], 'on' => false],
    ['id' => 3, 'name' => 'Three', 'tags' => ['c'], 'on' => true],
];

return [
    'plain' => ["<p>one</p>\n\n<p>two</p>", []],
    'missing variable' => ['a{{ nope }}b', []],
    'zero and false' => ['{{ z }}|{{ f }}|{{ t }}|{{ n }}', ['z' => 0, 'f' => false, 't' => true, 'n' => null]],
    'empty array' => ['a{{ e }}b', ['e' => []]],
    'repeated tag' => ['{{ a }} {{ a }} {{a}}', ['a' => 'x']],
    'braces in data stay literal' => ['Hi {{ name }}', ['name' => '{{ secret }}', 'secret' => 's']],
    'alternatives' => ['{{ x || y || "none __z__" }}', ['z' => 'zed']],
    'filters' => ['{{ a|upper }} {{ a|unknown }} {{ x|upper || "alt" }}', ['a' => 'abc']],
    'array search' => ['{{ rows->?name[Two]->id }}', ['rows' => $rows]],
    'inline condition' => ['{{ n > 3 ? "big __n__" : "small" }} {{ n < 3 ? "lt" }}', ['n' => 5]],
    'escaped quotes' => ['{{ n EXISTS ? "say \"__n__\"" }}', ['n' => 5]],
    'inline iterator' => ['{{ rows as r "<i>__r->name__</i>" }}', ['rows' => $rows]],
    'if true' => ["a\n{{ if n == 5 }}\nyes {{ n }}\n{{ else }}\nno\n{{ end }}\nb", ['n' => 5]],
    'if false' => ["a\n{{ if n == 6 }}\nyes\n{{ else }}\nno {{ n }}\n{{ end }}\nb", ['n' => 5]],
    'elseif' => ["{{ if n == 1 }}\n1\n{{ elseif n == 5 }}\nfive\n{{ elseif n == 6 }}\n6\n{{ else }}\nno\n{{ end }}", ['n' => 5]],
    'and or' => ["{{ if a && b || c }}\nyes\n{{ else }}\nno\n{{ end }}", ['a' => 1, 'c' => 1]],
    'blank lines in block' => ["a\n{{ if n }}\n\nyes\n\nmore\n{{ end }}\nb", ['n' => 1]],
    'nested blocks' => [
        "{{ each rows as r }}\n<b>{{ r->name }}</b>\n    {{ if r->on }}\n    {{ each r->tags as t }}\n    {{ t }}{{ _ROW_ID }}\n    {{ end }}\n    {{ else }}\n    off\n    {{ end }}\n{{ end }}",
        ['rows' => $rows],
    ],
    'indented nested blocks' => [
        "{{ each rows as r }}\n    {{ if r->on }}\n        {{ each r->tags as t }}\n        {{ t }}\n        {{ end }}\n    {{ else }}\n    off\n    {{ end }}\n{{ end }}",
        ['rows' => $rows],
    ],
    'each without as' => ["{{ each rows }}\n{{ name }} {{ _ITERATION }} {{ _KEY }} {{ GLOBAL->site }}\n{{ end }}", ['rows' => $rows, 'site' => 's']],
    'each key value' => ["{{ each m as k v }}\n{{ k }}={{ v }}\n{{ end }}", ['m' => ['x' => 1, 'y' => 2]]],
    'each offset' => ["{{ each m as v offset_row_id 10 }}\n{{ _ROW_ID }}:{{ v }}\n{{ end }}", ['m' => ['x', 'y']]],
    'loops' => ["{{ loop 3 }}\n{{ _KEY }}\n{{ end }}\n{{ loop 2 to 0 }}\n{{ _KEY }}\n{{ end }}", []],
    'comments' => ["a <!-- x --> b\n<!--\nhidden {{ n }}\n-->\nc", ['n' => 1]],
    'comment in block' => ["{{ if n }}\n<!-- x -->\ny\n{{ end }}", ['n' => 1]],
    'script outside blocks' => ["<script>\nlet a = [1]; <!-- keep -->\nfn({{ n }});\n</script>\n{{ n }}", ['n' => 1]],
    'shortcodes' => ["[tag v=\"{{ n }}\"] [unknown] [tag]\n{{ if n }}\n[tag v=\"in\"] [unknown]\n{{ end }}", ['n' => 1]],
    'shortcode in data' => ['{{ d }}', ['d' => '[tag v="data"]']],
    'callables' => ["{{ hello(\"bob\") }}\n{{ if n }}\n{{ hello('al') }}\n{{ end }}", ['n' => 1]],
    'count' => ["{{ COUNT(rows) }}\n{{ if COUNT(rows) > 2 }}\nmany\n{{ end }}", ['rows' => $rows]],
    'include' => ["x\n[@include header]\ny", ['title' => 'T']],
    'include in blocks' => ["{{ each rows as r }}\n[@include header]\n{{ r->id }}\n{{ end }}", ['rows' => $rows, 'title' => 'T']],
    'missing include' => ["x\n[@include nothing-here]\ny", []],
    'page' => ['[@include page]', ['title' => 'Home', 'items' => $rows]],
    'page without items' => ['[@include page]', ['title' => 'Home']],
];
