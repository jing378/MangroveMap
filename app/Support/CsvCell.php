<?php

namespace App\Support;

/**
 * Makes CSV cells safe to open in Excel / LibreOffice / Google Sheets (CSV formula injection).
 *
 * A text cell starting with =, +, -, @, tab or carriage return can be run as a formula, so a user who names a
 * delineation "=HYPERLINK(...)" could put a working link or formula in an admin's spreadsheet. Such text gets a
 * leading apostrophe, which spreadsheets show as plain text. Numbers (including "-1.5") are left as they are.
 */
final class CsvCell
{
    public static function safe(mixed $value): mixed
    {
        if (! is_string($value) || $value === '' || is_numeric($value)) {
            return $value;
        }

        return str_contains("=+-@\t\r", $value[0]) ? "'".$value : $value;
    }

    /** @param  array<int, mixed>  $row */
    public static function row(array $row): array
    {
        return array_map(self::safe(...), $row);
    }
}
