<?php

namespace LuanyCli\Support;

/** English plural of a class name, for table names (make:model, make:feature). */
final class Pluralizer
{
    public static function plural(string $word): string
    {
        return match (true) {
            (bool) preg_match('/person$/i', $word)       => substr($word, 0, -4) . 'ople',
            (bool) preg_match('/child$/i', $word)        => $word . 'ren',
            (bool) preg_match('/quiz$/i', $word)         => $word . 'zes',
            (bool) preg_match('/[^aeiou]y$/i', $word)    => substr($word, 0, -1) . 'ies',
            (bool) preg_match('/(s|sh|ch|x|z)$/i', $word) => $word . 'es',
            default                                      => $word . 's',
        };
    }
}
