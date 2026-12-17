<?php

namespace App\Support;

final class MisCsv
{
    public static function text(string $value): string
    {
        // Export names from HR imports as text even when they resemble a spreadsheet formula.
        return preg_match('/^[\s\p{Cf}]*[=+@-]/u', $value) ? "'".$value : $value;
    }
}
