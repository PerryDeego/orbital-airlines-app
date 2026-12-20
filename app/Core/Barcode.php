<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Code 39 barcode rendered as inline SVG for printable boarding passes.
 * Accepts A-Z, 0-9, space and - . $ / + % (input is upper-cased).
 */
final class Barcode
{
    private const PATTERNS = [
        '0' => '000110100', '1' => '100100001', '2' => '001100001', '3' => '101100000',
        '4' => '000110001', '5' => '100110000', '6' => '001110000', '7' => '000100101',
        '8' => '100100100', '9' => '001100100', 'A' => '100001001', 'B' => '001001001',
        'C' => '101001000', 'D' => '000011001', 'E' => '100011000', 'F' => '001011000',
        'G' => '000001101', 'H' => '100001100', 'I' => '001001100', 'J' => '000011100',
        'K' => '100000011', 'L' => '001000011', 'M' => '101000010', 'N' => '000010011',
        'O' => '100010010', 'P' => '001010010', 'Q' => '000000111', 'R' => '100000110',
        'S' => '001000110', 'T' => '000010110', 'U' => '110000001', 'V' => '011000001',
        'W' => '111000000', 'X' => '010010001', 'Y' => '110010000', 'Z' => '011010000',
        '-' => '010000101', '.' => '110000100', ' ' => '011000100', '$' => '010101000',
        '/' => '010100010', '+' => '010001010', '%' => '000101010', '*' => '010010100',
    ];

    public static function code39Svg(string $text, int $module = 2, int $height = 56): string
    {
        $text = strtoupper(preg_replace('/[^A-Za-z0-9 \-.\$\/+%]/', '-', $text) ?? '');
        $chars = '*' . $text . '*';
        $x = 0;
        $rects = [];
        $narrow = $module;
        $wide = $module * 3;

        foreach (str_split($chars) as $char) {
            $pattern = self::PATTERNS[$char] ?? self::PATTERNS['-'];
            for ($i = 0; $i < 9; $i++) {
                $width = $pattern[$i] === '1' ? $wide : $narrow;
                if ($i % 2 === 0) { // bars are even elements
                    $rects[] = '<rect x="' . $x . '" y="0" width="' . $width . '" height="' . $height . '" fill="#0b1220"/>';
                }
                $x += $width;
            }
            $x += $narrow; // inter-character gap
        }

        $total = $x;
        return '<svg class="barcode" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $total . ' ' . $height . '" '
            . 'width="' . $total . '" height="' . $height . '" role="img" aria-label="Boarding pass barcode ' . e($text) . '">'
            . implode('', $rects) . '</svg>';
    }
}
