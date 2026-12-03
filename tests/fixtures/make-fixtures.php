<?php

/*
 * Creates small test images for the automated tests (no GD extension needed):
 *     C:\xampp\php\php.exe tests\fixtures\make-fixtures.php
 *
 *   product-blue.png / product-green.png  valid PNG photos (gradient)
 *   not-an-image.jpg                       text file pretending to be a JPG
 *   polyglot.png                           valid PNG with PHP code appended
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}

/** Builds a PNG file from scratch: signature + IHDR + IDAT (zlib) + IEND chunks. */
function make_png(int $width, int $height, array $from, array $to): string
{
    $chunk = fn (string $type, string $data): string
        => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));

    $raw = '';
    for ($y = 0; $y < $height; $y++) {
        $raw .= "\0"; // filter type: none
        for ($x = 0; $x < $width; $x++) {
            $t = ($x + $y) / ($width + $height);
            foreach ([0, 1, 2] as $c) {
                $raw .= chr((int) round($from[$c] + ($to[$c] - $from[$c]) * $t));
            }
        }
    }

    return "\x89PNG\r\n\x1a\n"
        . $chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))
        . $chunk('IDAT', gzcompress($raw, 9))
        . $chunk('IEND', '');
}

$dir = __DIR__;
file_put_contents("$dir/product-blue.png", make_png(320, 240, [79, 70, 229], [167, 243, 208]));
file_put_contents("$dir/product-green.png", make_png(320, 240, [16, 185, 129], [221, 214, 254]));
file_put_contents("$dir/not-an-image.jpg", "This is plain text, not a JPEG.\n");
file_put_contents("$dir/polyglot.png", make_png(8, 8, [0, 0, 0], [255, 255, 255]) . '<?php echo "pwned"; ?>');

echo "Fixtures written to $dir\n";
