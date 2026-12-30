<?php

declare(strict_types=1);

namespace Brace;

trait DataProcessing
{
    // Use Filters trait
    use Filters;

    // Use Callables trait
    use Callables;

    /**
     * Process data chain
     *
     * @param string $string
     * @param array<mixed> $dataset
     * @return mixed
     */
    private function processDataChain(string $string, array $dataset): mixed
    {
        // Check for filter
        $filter = $this->variableFilter($string);

        // Check for search by array value
        $array_value_seratch = explode('->?', (string) $filter[0]);
        if (count($array_value_seratch) > 1) {
            foreach ($array_value_seratch as $thisVar) {
                if (preg_match('/^(.*?)\[(.*?)\](.*)$/', $thisVar, $matches) && is_array($dataset)) {
                    foreach ($dataset as $row) {
                        if (isset($row[$matches[1]]) && $row[$matches[1]] === $matches[2]) {
                            return $this->processChain(
                                (string) preg_replace('/^->/', '', $matches[3]),
                                $row,
                                $filter[1] ? (string) $filter[1] : '',
                            );
                        }
                    }
                }

                $dataset = !empty(trim($thisVar))
                    ? self::processChain($thisVar, is_array($dataset) ? $dataset : [], '')
                    : $dataset;
            }
        }

        // Process chain
        return self::processChain(
            (string) $filter[0],
            is_array($dataset) ? $dataset : [],
            $filter[1] ? (string) $filter[1] : '',
        );
    }

    /**
     * Process chain
     * @param  string $input
     * @param  array<mixed> $dataset
     * @param  string $filter
     * @return mixed
     */
    private function processChain(string $input, array $dataset, string $filter): mixed
    {
        // Check for boolean callable
        $is_a_callable = self::checkForCallable($input);
        if (!empty($is_a_callable) && is_callable($is_a_callable['callable'])) {
            return boolval(call_user_func($is_a_callable['callable'], $is_a_callable['attributes']));
        }

        // Check for count
        $is_count = self::checkForCount($input);
        $input = !empty($is_count) ? $is_count : $input;

        // Process callables
        if ($this->matchCallable($input)) {
            return $this->processFilter($filter, $this->processCallables($input));
        }

        // Process nested variables
        $return = [];
        foreach (explode('->', $input) as $thisVar) {
            if (is_array($dataset) && isset($dataset[$thisVar])) {
                $dataset = $dataset[$thisVar];
                $return = $dataset;
            } else {
                return '';
            }
        }

        if (!empty($is_count)) {
            // Values that can not be counted are treated as missing
            if (!is_countable($return)) {
                return '';
            }

            $return = count($return);
        }

        return $this->processFilter($filter, $return);
    }

    /**
     * Check for count
     * @param  string $input
     * @return string
     */
    private static function checkForCount(string $input): string
    {
        if (str_contains($input, 'COUNT(') && preg_match("/^COUNT\((.*?)\)/", $input, $match)) {
            return $match[1];
        }

        return '';
    }

    /**
     * Check for callable
     * @param  string $input
     * @return array<mixed>
     */
    private static function checkForCallable(string $input): array
    {
        if (
            str_contains($input, '::')
            && preg_match("/^([\\\A-Za-z_]+::[A-Za-z_]+)$|^([\\\A-Za-z_]+::[A-Za-z_]+)\((.*?)\)$/", $input, $match)
        ) {
            if (count($match) === 4) {
                return [
                    'callable' => $match[2],
                    'attributes' => preg_replace('/^"|"$|^\'|\'$/', '', $match[3]),
                ];
            } else {
                return [
                    'callable' => $match[1],
                    'attributes' => '',
                ];
            }
        }

        return [];
    }
}
