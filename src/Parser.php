<?php

declare(strict_types=1);

/**
 *   Brace
 *   Copyright (C) 2026 Alex Oliver
 *   @author: Alex Oliver
 *   @Repo: https://github.com/aoliverwd/brace
 *   @license: MIT
 */

namespace Brace;

use Brace\Exceptions\SyntaxError;
use Throwable;

/**
 * Core parser class
 */
final class Parser
{
    /** Use DataProcessing trait */
    use DataProcessing;

    /** Use Callables trait */
    use Callables;

    /** Public variables */
    public bool $remove_comment_blocks = true;
    public string $template_path = __DIR__ . '/';
    public string $template_ext = 'tpl';

    /**
     * Evaluate the output of if, each and loop blocks a second time. This is how earlier versions behaved.
     * Leave disabled when data is not trusted: it lets template syntax inside data values run,
     * including calls to static PHP methods.
     */
    public bool $rescan_block_output = false;

    /** Maximum number of nested includes before a SyntaxError is thrown */
    public int $max_include_depth = 500;

    /** Internal variables */
    private bool $is_comment_block = false;
    private string $block_content = '';
    private int $block_spaces = 0;
    private bool $is_block = false;
    private bool $is_js_script = false;
    private string $current_template = 'inline';
    private int $current_line = 0;
    private int $include_depth = 0;

    /**
     * Holds the parsed output string
     * @var array<int, string>
     */
    private array $export_string = [];

    /**
     * shortcode_methods
     * @var array<string, string|callable>
     */
    private array $shortcode_methods = [];

    /**
     * block_condition
     * @var array<mixed>
     */
    private array $block_condition = [];

    /**
     * Class constructor
     */
    public function __construct()
    {
        /** Set template_path to current working path of class instance */
        $this->template_path = getcwd() . '/';
    }

    /**
     * Parse templates
     *
     * @param string $templates
     * @param array<mixed> $dataset
     * @param boolean $render
     * @return Parser
     */
    public function parse(string $templates, array $dataset, bool $render = true): Parser
    {
        /** Process individual template files */
        try {
            foreach (explode(',', trim($templates)) as $template_file) {
                $this->processTemplateFile(trim($template_file) . '.' . $this->template_ext, $dataset, $render);
            }
        } catch (Throwable $error) {
            $this->resetState();
            throw $error;
        }

        return $this;
    }

    /**
     * Parse string
     *
     * @param string $input_string
     * @param array<mixed> $dataset
     * @param boolean $render
     * @return Parser
     */
    public function parseInputString(string $input_string, array $dataset, bool $render): Parser
    {
        try {
            foreach (explode("\n", $input_string) as $this_line) {
                $this->processLine($this_line . "\n", $dataset, $render);
            }
        } catch (Throwable $error) {
            $this->resetState();
            throw $error;
        }

        return $this;
    }

    /**
     * Compile to file
     *
     * @param string $templates
     * @param string $compile_filename
     * @param array<mixed> $dataset
     * @return void
     */
    public function compile(string $templates, string $compile_filename, array $dataset): void
    {
        $this->parse($templates, $dataset, false);
        file_put_contents($compile_filename, implode('', $this->export_string));
    }

    /**
     * Return processed template string
     *
     * @return string
     */
    public function return(): string
    {
        return implode('', $this->export_string);
    }

    /**
     * Clear export_string and return brace object
     * @return Parser
     */
    public function clear(): Parser
    {
        $this->export_string = [];
        return $this;
    }

    /**
     * Register shortcode
     * @param  string $name
     * @param  string|callable $theMethod
     * @return Parser
     */
    public function regShortcode(string $name, string|callable $theMethod): Parser
    {
        if (!isset($this->shortcode_methods[$name])) {
            $this->shortcode_methods[$name] = $theMethod;
        }

        return $this;
    }

    /**
     * Call shortcode
     *
     * @param string $shortcodeSyntax
     * @param array<mixed> $dataset
     * @return string
     */
    private function callShortcode(string $shortcodeSyntax, array $dataset): string
    {
        preg_match('/^\[(.*?)\s+(.*?)\s*\]$|^\[(.*?)\]$/', $shortcodeSyntax, $args);
        $args = array_values(array_filter($args));

        /** Check args are valid */
        if (!$args || count($args) < 2) {
            return $shortcodeSyntax;
        }

        /** Get method name from args */
        $methodName = isset($this->shortcode_methods[$args[1]]) ? $this->shortcode_methods[$args[1]] : false;

        // Get attributes from args
        $args[2] = isset($args[2]) ? $args[2] : '';
        preg_match_all('/(.*?)="(.*?)"/', $args[2], $attributes, PREG_SET_ORDER);

        /** Check for registered functions */
        if ($methodName) {
            /** Check is a global function */
            $is_global = is_callable($methodName) ? false : is_string($methodName) && isset($GLOBALS[$methodName]);

            /** Check if method is callable */
            $method = $is_global ? $GLOBALS[$methodName] : $methodName;

            if (!is_callable($method)) {
                return (string) $method . ' not found';
            }

            /** Check if attributes are valid */
            if ($attributes) {
                foreach ($attributes as $key => $attribute) {
                    $attributes[trim($attribute[1])] = trim($attribute[2]);
                    unset($attributes[$key]);
                }
            }

            /** Merge arguments with global dataset */
            $send_data = [array_merge($attributes ?: [], ['GLOBAL' => $dataset])];

            /** Execute function and return result */
            return $this->toString(call_user_func_array($method, $send_data));
        }

        /** Return shortcode syntax if method is not callable */
        return $shortcodeSyntax;
    }

    /**
     * Process a individual template file
     *
     * @param string $template_name
     * @param array<mixed> $dataset
     * @param boolean $render
     * @return void
     */
    private function processTemplateFile(string $template_name, array $dataset, bool $render): void
    {
        if (file_exists($this->template_path . $template_name)) {
            /** Read whole lines, the file is closed again before any include is processed */
            $lines = file($this->template_path . $template_name);

            if ($lines !== false) {
                /** Set current template path and reset line counter */
                $this->current_template = $this->template_path . $template_name;
                $this->current_line = 0;

                /** Run through each line */
                foreach ($lines as $this_line) {
                    /** Convert tabs to spaces */
                    $this_line = str_replace("\t", '    ', $this_line);

                    /** Process single line */
                    $this->processLine($this_line, $dataset, $render);
                }

                /** If block has not been closed */
                if ($this->is_block) {
                    throw new SyntaxError(
                        message: 'Missing closing tag for block',
                        line: $this->current_line,
                        file: $this->current_template,
                    );
                }
            }
        }
    }

    /**
     * Process an included template, then restore the position in the current template
     *
     * @param string $template
     * @param array<mixed> $dataset
     * @param boolean $render
     * @return void
     */
    private function processInclude(string $template, array $dataset, bool $render): void
    {
        if ($this->include_depth >= $this->max_include_depth) {
            throw new SyntaxError(
                message: sprintf('Includes are nested more than %d levels deep', $this->max_include_depth),
                line: $this->current_line,
                file: $this->current_template,
            );
        }

        $parent_template = $this->current_template;
        $parent_line = $this->current_line;
        $this->include_depth += 1;

        try {
            $this->parse($template, $dataset, $render);
        } finally {
            $this->include_depth -= 1;
        }

        $this->current_template = $parent_template;
        $this->current_line = $parent_line;
    }

    /**
     * Check if line is the closing tag of the current block
     */
    private function isBlockEnd(string $this_line): bool
    {
        return rtrim($this_line) === str_repeat(' ', $this->block_spaces) . '{{end}}';
    }

    /**
     * Output a processed line
     */
    private function outputLine(string $this_line, bool $render): void
    {
        if (!$render) {
            $this->export_string[] = $this_line;
            return;
        }

        echo $this_line;
    }

    // Check if line should be processed
    private function shouldProcessLine(string $this_line): bool
    {
        // Check if line is empty
        if (trim($this_line) === '') {
            return false;
        }

        // Check if line is part of a comment block or is part of a block
        if ($this->is_comment_block || $this->is_block) {
            return true;
        }

        // Check contains template functionality
        return (bool) preg_match('/{{|}}|<!--|-->|\[|]|([a-zA-Z0-9_-]+)\((.*?)\)/s', $this_line);
    }

    /**
     * Process single line
     *
     * @param string $this_line
     * @param array<mixed> $dataset
     * @param boolean $render
     * @return void
     */
    private function processLine(string $this_line, array $dataset, bool $render): void
    {
        /** Increment current line counter */
        $this->current_line += 1;

        /** Check for start of inline JS tag */
        if (!$this->is_js_script && preg_match('/<script(.*?)>/', $this_line)) {
            $this->is_js_script = true;
        }

        // Script lines inside a block belong to the block, keep them as they are until the block is processed
        if ($this->is_js_script && $this->is_block) {
            if (!$this->isBlockEnd((string) preg_replace('/{{\s*end\s*}}/', '{{end}}', $this_line))) {
                $this->block_content .= $this_line;
                $this->is_js_script = !str_contains($this_line, '</script>');
                return;
            }

            $this->is_js_script = false;
        }

        // Still process variables, in-line conditions and in-line iterators for items in script tag
        if ($this->is_js_script) {
            $this_line = $this->processVariables((string) $this_line, $dataset);
        }

        // Check if line should be processed
        if (!$this->is_js_script && $this->shouldProcessLine($this_line)) {
            /** Remove comment blocks */
            if ($this->remove_comment_blocks) {
                /** Is inline comment */
                if (preg_match('/<!--(.*?)-->/', $this_line)) {
                    $this_line = preg_replace('/<!--(.*?)-->/', '', $this_line);
                }

                /** Is comment block */
                if (
                    preg_match_all('/<!--|-->/i', (string) $this_line, $matches, PREG_SET_ORDER)
                    || $this->is_comment_block
                ) {
                    switch (isset($matches[0]) ? $matches[0][0] : '') {
                        case '<!--':
                            $this->is_comment_block = true;
                            break;
                        case '-->':
                            $this->is_comment_block = false;
                            break;
                    }

                    /** Is inline comment */
                    $this->is_comment_block =
                        $this->is_comment_block && isset($matches[1][0]) && trim($matches[1][0]) === '-->'
                            ? false
                            : $this->is_comment_block;

                    /** Blank line */
                    $this_line = '';
                }
            }

            /** Remove preceding and following whitespace */
            $spacing_match = "/{{\s*(.*?)\s*}}/";
            if (is_string($this_line) && preg_match_all($spacing_match, $this_line, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $match) {
                    $this_line = str_replace($match[0], '{{' . $match[1] . '}}', (string) $this_line);
                }
            }

            /** Process if condition or each block */
            if (
                !$this->is_block
                && preg_match_all(
                    '/{{if (.*?)}}|{{each (.*?)}}|{{loop (.*?)}}/i',
                    (string) $this_line,
                    $matches,
                    PREG_SET_ORDER,
                )
            ) {
                // Check if block is an inline block with {{end}}
                if (strpos((string) $this_line, '{{end}}') !== false) {
                    throw new SyntaxError(
                        message: 'Blocks must not be inline',
                        line: $this->current_line,
                        file: $this->current_template,
                    );
                }

                /** Set block variables */
                $this->block_condition = $matches[0];

                /** Set condition type */
                $condition_type = $this->block_condition[0];

                preg_match('/{{(.*?) /', $condition_type, $match_types);
                $block_type = '';

                if (isset($match_types[1])) {
                    switch ($match_types[1]) {
                        case 'if':
                        case 'each':
                        case 'loop':
                            $block_type = $match_types[1];
                            break;
                    }
                }

                $this->block_condition[] = $block_type;
                $this->block_spaces = (int) strpos((string) $this_line, '{{' . $block_type);
                $this->is_block = true;

                /** Blank line */
                $this_line = '';
            } elseif ($this->is_block && $this->isBlockEnd((string) $this_line)) {
                /** Process block */
                $this_line = $this->processBlock($this->block_content, $this->block_condition, $dataset);

                /** Clear block variables */
                $this->block_condition = [];
                $this->block_content = '';
                $this->is_block = false;
                $this->block_spaces = 0;

                /** Block content is already processed, evaluating it again would run template syntax held in data */
                if (!$this->rescan_block_output) {
                    $this->outputLine($this_line, $render);
                    return;
                }
            } elseif ($this->is_block) {
                /** Add current line to block content */
                $this->block_content .= $this_line;

                /** Blank line */
                $this_line = '';
            }

            /** process included templates */
            if (preg_match_all("/(\[@include )(.*?)(])/", (string) $this_line, $include_templates, PREG_SET_ORDER)) {
                foreach ($include_templates as $to_include) {
                    foreach (explode(' ', trim($to_include[2])) as $template) {
                        $template = $this->processVariables($template, $dataset);
                        $this->processInclude($template, $dataset, $render);
                    }
                }

                /** Blank line */
                $this_line = '';
            }

            /** Process variables, in-line conditions and in-line iterators */
            $this_line = $this->processVariables((string) $this_line, $dataset);

            /** Check if WP do_shortcode function exists */
            $is_wp_shortcode = function_exists('do_shortcode');

            /** Is shortcode */
            if (preg_match_all("/\[(.*?)\]/", $this_line, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $theShortcode) {
                    $this_line = $is_wp_shortcode
                        ? str_replace(
                            $theShortcode[0],
                            do_shortcode(
                                $this->rescan_block_output
                                    ? $this->processVariables($theShortcode[0], $dataset)
                                    : $theShortcode[0],
                            ),
                            $this_line,
                        )
                        : str_replace($theShortcode[0], $this->callShortcode($theShortcode[0], $dataset), $this_line);
                }
            }

            // Callables without {{ }} will be removed in future versions
            if ($this->matchCallable($this_line)) {
                $error_message = sprintf('Callables without {{ }} will be removed in a future release. Use {{ function_name() }} instead. File: %s, Line: %d', $this->current_template, $this->current_line);
                trigger_error($error_message, E_USER_DEPRECATED);
                $this_line = $this->processCallables($this_line);
            }
        }

        // Check for end of inline JS script tag
        if ($this->is_js_script && preg_match("/<\/script>/", $this_line)) {
            $this->is_js_script = false;
        }

        // Return or render line
        $this->outputLine((string) $this_line, $render);
    }

    /**
     * Process conditional block
     *
     * @param string $block_string
     * @param array<mixed> $conditions
     * @param array<mixed> $dataset
     * @return string
     */
    private function processBlock(string $block_string, array $conditions, array $dataset): string
    {
        /** Remove phantom line break */
        $block_string = rtrim($block_string, "\n");

        $process_content = '';

        /** Set is If or Each statement */
        $block_type = end($conditions);
        // $if_or_each = (isset($conditions[3]) ? $conditions[3] : (isset($conditions[2]) ? $conditions[2] : false));

        if ($block_type) {
            switch ($block_type) {
                case 'if':
                    /** new core parser class instance */
                    $processBlock = $this->newParserInstance();

                    /** Else if conditions */
                    $else_if_content = $this->returnElseIfCondition($block_string);

                    /** Process if else content block */
                    if ($this->processConditions($conditions[1], $dataset)) {
                        $processBlock->parseInputString($else_if_content['if'], $dataset, false);
                        $process_content = $processBlock->return();
                    } else {
                        $condition_parsed = false;

                        if (isset($else_if_content['elseif'])) {
                            foreach ($else_if_content['elseif'] as $condition):
                                if ($this->processConditions($condition['condition'], $dataset)) {
                                    $processBlock->parseInputString($condition['content'], $dataset, false);
                                    $process_content = $processBlock->return();
                                    $condition_parsed = true;
                                    break;
                                }
                            endforeach;
                        }

                        if (!$condition_parsed && isset($else_if_content['else'])) {
                            $processBlock->parseInputString($else_if_content['else'], $dataset, false);
                            $process_content = $processBlock->return();
                        }
                    }

                    /** unset parser core class instance */
                    unset($processBlock);

                    break;
                case 'each':
                    $process_content = $this->processEachStatement($conditions[2], $block_string, $dataset);
                    break;
                case 'loop':
                    $process_content = $this->processLoop($conditions[3], $block_string);
                    break;
            }
        }

        return $process_content;
    }

    /**
     * Process loop
     * @param  string $loop_statement
     * @param  string $block_content
     * @return string
     */
    private function processLoop(string $loop_statement, string $block_content): string
    {
        $loop_components = explode(' ', trim($loop_statement));
        $return_string = '';

        // Check if single value was passed
        $loop_components = count($loop_components) === 1 ? [1, 'to', intval($loop_components[0])] : $loop_components;

        if (count($loop_components) === 3 && $loop_components[1] === 'to') {
            $from = intval($loop_components[0]);
            $to = intval($loop_components[2]);

            /** new core parser class instance */
            $process_each_block = $this->newParserInstance();

            /** Determine the step size based on the loop direction */
            $step = $from < $to ? 1 : -1;

            /** Loop through the range of values */
            for ($index = $from;; $index += $step) {
                $process_each_block->parseInputString($block_content, ['_KEY' => $index], false);
                $return_string .= $process_each_block->return();
                $process_each_block->clear();

                // Check if we've reached the end of the loop
                if ($index === $to) {
                    break;
                }
            }

            /** Unset the parser instance to free up memory */
            unset($process_each_block);
        }

        return $return_string;
    }

    /**
     * Process each statement
     *
     * @param string $each_statement
     * @param string $block_content
     * @param array<mixed> $dataset
     * @return string
     */
    private function processEachStatement(string $each_statement, string $block_content, array $dataset): string
    {
        $offset_row = explode('offset_row_id', trim($each_statement));
        $each_set = array_filter(explode(' ', $offset_row[0]));
        $return_string = '';

        $offset_row_id = count($offset_row) === 2 ? trim(end($offset_row)) : 0;

        if ($offset_row_id !== 0) {
            $offset_row_id = preg_match('/^[0-9]+$/', $offset_row_id)
                ? intval($offset_row_id)
                : $this->processDataChain($offset_row_id, $dataset);

            $offset_row_id = is_scalar($offset_row_id) ? intval($offset_row_id) : 0;
        }

        $use_data = $this->processDataChain($each_set[0], $dataset);

        if ($use_data && is_array($use_data)) {
            /** set global data array */
            $global_data = $dataset['GLOBAL'] ?? $dataset;

            /** remove duplicate data from dataset */
            if (isset($global_data[$each_set[0]])) {
                unset($global_data[$each_set[0]]);
            }

            /** new core parser class instance */
            $process_each_block = $this->newParserInstance();

            $iterator_count = 1 + $offset_row_id;
            $row_count = count($use_data);

            switch (count($each_set)) {
                case 1:
                    foreach ($use_data as $key => $this_row) {
                        if (is_array($this_row)) {
                            $this_row['GLOBAL'] = $global_data;
                            $this_row['_ITERATION'] = $iterator_count > 1
                                ? ($iterator_count === $row_count ? 'is_last_item' : $iterator_count)
                                : 'is_first_item';
                            $this_row['_ROW_ID'] = $iterator_count;
                            $this_row['_KEY'] = $key;

                            $process_each_block->parseInputString($block_content, $this_row, false);
                            $return_string .= $process_each_block->return();
                            $process_each_block->clear();

                            $iterator_count += 1;
                        }
                    }
                    break;
                case 3:
                case 4:
                    if ($each_set[1] === 'as') {
                        foreach ($use_data as $key => $this_row) {
                            $row_data = [
                                $each_set[3] ?? $each_set[2] => $this_row,
                                'GLOBAL' => $global_data,
                                '_ITERATION' => $iterator_count > 1
                                    ? ($iterator_count === $row_count ? 'is_last_item' : $iterator_count)
                                    : 'is_first_item',
                                '_ROW_ID' => $iterator_count,
                                '_KEY' => $key,
                            ];

                            if (isset($each_set[3])) {
                                $row_data[$each_set[2]] = $key;
                            }

                            $process_each_block->parseInputString($block_content, $row_data, false);
                            $return_string .= $process_each_block->return();
                            $process_each_block->clear();

                            $iterator_count += 1;
                        }
                    }
                    break;
            }

            /** unset core parser class instance */
            unset($process_each_block);
        }

        return $return_string;
    }

    /**
     * Return else if condition
     * @param  string $content
     * @return array<mixed>
     */
    private function returnElseIfCondition(string $content): array
    {
        // Get else condition
        $else_condition = $this->returnElseCondition($content);

        $return = [];
        $process_content = $else_condition[0];

        if (preg_match_all('/{{elseif (.*?)}}/i', (string) $process_content, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $split_string = empty($match[0]) ? [] : explode($match[0], (string) $process_content);

                // add first if condition to return
                if (!$return) {
                    $return['if'] = $split_string[0];
                    $return['elseif'] = [];
                }

                if (!$return['elseif']) {
                    $return['elseif'][] = [
                        'condition' => $match[1],
                        'content' => '',
                    ];
                } elseif (is_array($return['elseif'])) {
                    $return['elseif'][array_key_last($return['elseif'])]['content'] = rtrim($split_string[0]);
                    $return['elseif'][] = [
                        'condition' => $match[1],
                        'content' => '',
                    ];
                }

                $process_content = $split_string[1];
            }

            $last_key = array_key_last($return['elseif']);
            $return['elseif'][$last_key]['content'] = rtrim((string) $process_content);
        } else {
            // add first if condition to return
            $return['if'] = $else_condition[0];
        }

        // add else condition to return
        if (isset($else_condition[1])) {
            $return['else'] = $else_condition[1];
        }

        return $return;
    }

    /**
     * Return else content from condition block
     *
     * @param string $content
     * @return array<mixed>
     */
    private function returnElseCondition(string $content): array
    {
        $else_condition = str_pad('{{else}}', strlen('{{else}}') + $this->block_spaces, ' ', STR_PAD_LEFT);
        if (preg_match('/' . $else_condition . '/', $content)) {
            $content = str_replace("\r\n", "\n", $content);
            return explode("\n" . $else_condition . "\n", $content);
        }
        return [0 => $content];
    }

    /**
     * Process variables
     *
     * @param string $template_string
     * @param array<mixed> $dataset
     * @return string
     */
    private function processVariables(string $template_string, array $dataset): string
    {
        if (preg_match_all('/({{)\s*(.*?)\s*(}})/i', $template_string, $variables, PREG_SET_ORDER)) {
            $replacements = [];

            foreach ($variables as $this_data_variable) {
                $replace_string = $this_data_variable[0];
                $processString = $this_data_variable[2];

                $is_condition = str_contains($processString, ' ? ') ? preg_match_all("/ \? /", $processString) : false;
                $is_itterator = str_contains($processString, ' as ') ? preg_match_all('/ as /', $processString) : false;
                $has_alternative_vars = str_contains($processString, ' || ') ? explode(' || ', $processString) : [];
                $replace_variable = '';

                // Detect in-line condition, has alternative variables or singular variables
                if ($is_condition) {
                    $replace_variable = $this->processInlineCondition($processString, $dataset);
                } elseif ($is_itterator) {
                    // Processes in-line iterator
                    $replace_variable = $this->processInlineIterator($processString, $dataset);
                } elseif (count($has_alternative_vars) > 1) {
                    foreach ($has_alternative_vars as $this_variable) {
                        if ($replace_variable = $this->processDataChain($this_variable, $dataset)) {
                            break;
                        }
                    }

                    if (!$replace_variable && ($content = $this->processString($processString, $dataset))) {
                        $replace_variable = $content;
                    }
                } else {
                    $replace_variable = $this->processDataChain($processString, $dataset);
                }

                // Arrays can not be displayed, replace with empty string
                $replace_variable = is_array($replace_variable) ? '' : (string) $replace_variable;

                if ($this->rescan_block_output) {
                    $template_string = str_replace($replace_string, $replace_variable, $template_string);
                } else {
                    $replacements[$replace_string] ??= $replace_variable;
                }
            }

            // Replace all variables at once so that a value can not be altered by a later variable
            if ($replacements) {
                $template_string = strtr($template_string, $replacements);
            }
        }

        return $template_string;
    }

    /**
     * Process string
     *
     * @param string $input_string
     * @param array<mixed> $dataset
     * @return string
     */
    private function processString(string $input_string, array $dataset): string
    {
        /** Replace escaped double quotes */
        $dbl_quote_escape = '[DBL_QUOTE]';
        $input_string = preg_replace('/\\\"/', $dbl_quote_escape, $input_string);

        if (preg_match('/"(.*?)"/i', (string) $input_string, $content)) {
            /** Input string has variables */
            if (preg_match_all('/__(.*?)__/i', $content[1], $variables, PREG_SET_ORDER)) {
                foreach ($variables as $this_variable) {
                    $content[1] = str_replace(
                        $this_variable[0],
                        (string) $this->processDataChain($this_variable[1], $dataset),
                        $content[1],
                    );
                }
            }

            /** Reinstate double quotes and return processed string replacing */
            return str_replace($dbl_quote_escape, '"', $content[1]);
        }

        return '';
    }

    /**
     * Process in-line condition
     *
     * @param string $condition_string
     * @param array<mixed> $dataset
     * @return string
     */
    private function processInlineCondition(string $condition_string, array $dataset): string
    {
        $condition = explode(' ? ', $condition_string);
        $outcome = explode(' : ', $condition[1]);
        $else = $outcome[1] ?? false;

        if ($this->processConditions($condition[0], $dataset)) {
            return $this->processString($outcome[0], $dataset);
        } elseif ($else) {
            return $this->processString($else, $dataset);
        }

        return '';
    }

    /**
     * Process in-line iterator
     * @param string $iterator_string
     * @param array<mixed> $dataset
     * @return string
     */
    private function processInlineIterator(string $iterator_string, array $dataset): string
    {
        $iterator_split = preg_split('/^(.*?)"/', $iterator_string);
        $processString = is_array($iterator_split) ? array_values(array_filter($iterator_split)) : [];

        if (count($processString) === 1) {
            $processString = '"' . $processString[0];
            $iterator_fragments = array_values(array_filter(explode($processString, $iterator_string)));
            $iterator_fragments = isset($iterator_fragments[0]) ? trim($iterator_fragments[0]) : '';

            $processString = (string) preg_replace('/__(.*?)__/', '{{${1}}}', $processString);
            $processString = preg_replace('/^"|"$/', '', $processString);

            return trim($this->processEachStatement($iterator_fragments, (string) $processString, $dataset));
        }

        return '';
    }

    /**
     * Undocumented function
     *
     * @param string $condition
     * @param array<mixed> $dataset
     * @return boolean
     */
    private function processConditions(string $condition, array $dataset): bool
    {
        $and_result = true;

        /** And conditions */
        foreach (explode(' && ', $condition) as $condition_set) {
            $or_result = false;

            /** Or conditions */
            foreach (explode(' || ', $condition_set) as $alternative_condition) {
                /** Replace spaces in string match */
                if (preg_match_all('/"(.*)"/', $alternative_condition, $matches, PREG_SET_ORDER)) {
                    foreach ($matches as $this_match) {
                        $replace_spaces = str_replace(' ', '+', $this_match[0]);
                        $alternative_condition = str_replace($this_match[0], $replace_spaces, $alternative_condition);
                    }
                }

                $or_result = !$or_result
                && $this->processSingleCondition(explode(' ', $alternative_condition), $dataset)
                ?: $or_result;
            }

            $and_result = $or_result;
            if (!$and_result) {
                return false;
            }
        }

        return true;
    }

    /**
     * Process a single condition block
     *
     * @param array<mixed> $condition
     * @param array<mixed> $dataset
     * @return boolean
     */
    private function processSingleCondition(array $condition, array $dataset): bool
    {
        $data = count($condition) > 0 ? $this->processDataChain(trim((string) $condition[0]), $dataset) : [];

        if (!empty($data)) {
            $challenge = $condition[1] ?? 'EXISTS';
            $expected = isset($condition[2]) ? $this->processDataChain(trim((string) $condition[2]), $dataset) : false;

            if (!$expected) {
                $expected = isset($condition[2]) ? trim((string) $condition[2]) : true;
                $expected = is_string($expected) ? str_replace(['"', '+'], ['', ' '], $expected) : $expected;
            }

            return (bool) match ($challenge) {
                'EXISTS' => true,
                '==' => $data == $expected ?: false, // Equal
                '===' => $data === $expected ?: false, // Identical
                '!=' => $data != $expected ?: false, // Not Equal
                '!!' => $data !== $expected ?: false, // Not identical
                '!==' => $data !== $expected ?: false, // Not identical
                '>' => intval($data) > intval($expected) ?: false, // More than,
                '<' => intval($data) < intval($expected) ?: false, // Less than,
                '>=' => intval($data) >= intval($expected) ?: false, // Greater than or equal to,
                '<=' => intval($data) <= intval($expected) ?: false, // Less than or equal to,
                default => false,
            };
        }

        return isset($condition[1]) && $condition[1] === '!EXISTS' ?: false;
    }

    /**
     * Create a parser instance for block content. Settings, filters, callable methods
     * and shortcode methods are shared, the parsing state is not.
     *
     * @return Parser
     */
    private function newParserInstance(): Parser
    {
        $parser = clone $this;
        $parser->export_string = [];
        $parser->current_template = 'inline';
        $parser->current_line = 0;
        $parser->resetState();

        return $parser;
    }

    /**
     * Reset block, comment and script state
     */
    private function resetState(): void
    {
        $this->is_comment_block = false;
        $this->is_js_script = false;
        $this->is_block = false;
        $this->block_content = '';
        $this->block_condition = [];
        $this->block_spaces = 0;
    }
}
