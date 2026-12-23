<?php

namespace App\Support;

class UsState
{
    /** Turns "tx", " Texas " or "TX" into the code the checkout rules expect ("TX"); anything unknown is returned as typed. */
    public static function code(?string $input, array $subdivisions): string
    {
        $v = trim((string) $input);
        if (array_key_exists($u = strtoupper($v), $subdivisions)) {
            return $u;
        }
        foreach ($subdivisions as $code => $name) {
            if (strcasecmp($name, $v) === 0) {
                return $code;
            }
        }

        return $v;
    }
}
