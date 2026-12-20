<?php

declare(strict_types=1);

/**
 * Draws the frames of the opening of the banner and prints `src/Console/BannerFrames.php`.
 *
 * The opening turns a coin: one face shows "Yii", the other "22", and a second turn brings the whole banner. A coin
 * that turns about its vertical axis, seen from the front, is its face squeezed towards the axis by the cosine of the angle, with
 * the side that comes forward drawn a little taller; no other geometry is involved. Each frame is drawn with braille
 * characters, which hold two dots across and four down, so a row of the banner becomes four rows of dots.
 *
 * Usage: php build/banner-frames.php > src/Console/BannerFrames.php
 *
 * Run it again after a change to the rows below or to the motion, and commit the result.
 */

/** "Yii 22.0" drawn with box characters, one row per entry: the faces of the coin are cut from it. */
const ROWS = [
    '██╗   ██╗██╗██╗    ██████╗ ██████╗     ██████╗',
    '╚██╗ ██╔╝╚═╝╚═╝    ╚════██╗╚════██╗   ██╔═████╗',
    ' ╚████╔╝ ██╗██╗     █████╔╝ █████╔╝   ██║██╔██║',
    '  ╚██╔╝  ██║██║    ██╔═══╝ ██╔═══╝    ████╔╝██║',
    '   ██║   ██║██║    ███████╗███████╗██╗╚██████╔╝',
    '   ╚═╝   ╚═╝╚═╝    ╚══════╝╚══════╝╚═╝ ╚═════╝',
];
/** Columns of the banner that draw "Yii": the first face of the coin. */
const NAME = [0, 15];
/** Columns of the banner that draw "22": the second face of the coin. */
const VERSION = [19, 16];
/** Frames that hold the first face still before it turns. */
const HOLD = 2;
/** Frames of each turn, the last one the face it turns to. */
const TURN = 9;
/** How much taller the side that comes forward is drawn at a quarter turn. */
const DEPTH = 0.22;

/**
 * Returns a part of the banner alone, in the middle of its width.
 *
 * @param list<string> $rows Rows of the banner.
 * @param array{int, int} $part First column and number of columns.
 * @param int $columns Cells across the banner.
 *
 * @return list<string> Rows as wide as the banner.
 */
function part(array $rows, array $part, int $columns): array
{
    [$start, $length] = $part;
    $left = intdiv($columns - $length, 2);

    return array_map(
        static fn(string $row): string => str_repeat(' ', $left) . mb_substr($row, $start, $length),
        $rows,
    );
}

/**
 * Returns the dots of a face: a full block is a cell of two by four dots, anything else is empty.
 *
 * @param list<string> $rows Rows of box characters.
 * @param int $columns Cells across.
 *
 * @return list<list<bool>> Dots, four rows for each row of cells.
 */
function dots(array $rows, int $columns): array
{
    $dots = [];

    foreach ($rows as $row) {
        $line = [];

        for ($column = 0; $column < $columns; $column++) {
            $filled = mb_substr($row, $column, 1) === '█';
            $line[] = $filled;
            $line[] = $filled;
        }

        for ($repeat = 0; $repeat < 4; $repeat++) {
            $dots[] = $line;
        }
    }

    return $dots;
}

/**
 * Returns one frame: the face turned by the angle, as rows of braille characters.
 *
 * @param list<list<bool>> $face Dots of the face that shows at this angle.
 * @param float $angle Angle of the turn in radians, from 0 (first face) to pi (second face).
 *
 * @return list<string> Rows of braille characters, as many cells across as the face.
 */
function frame(array $face, float $angle): array
{
    $height = count($face);
    $width = count($face[0]);
    $centreX = ($width - 1) / 2;
    $centreY = ($height - 1) / 2;
    $squeeze = abs(cos($angle));
    // the second face is seen from behind while it comes round: mirror it so that it reads from left to right.
    $side = $angle > M_PI / 2 ? -1 : 1;
    $rows = [];

    for ($cellY = 0; $cellY < $height / 4; $cellY++) {
        $row = '';

        for ($cellX = 0; $cellX < $width / 2; $cellX++) {
            $bits = 0;

            foreach ([[0, 0, 0x01], [0, 1, 0x02], [0, 2, 0x04], [1, 0, 0x08], [1, 1, 0x10], [1, 2, 0x20], [0, 3, 0x40], [1, 3, 0x80]] as [$dotX, $dotY, $bit]) {
                $x = $cellX * 2 + $dotX - $centreX;
                $y = $cellY * 4 + $dotY - $centreY;

                if ($squeeze < 0.02) {
                    continue;
                }

                $sourceX = $x / $squeeze;
                $taller = 1 + DEPTH * sin($angle) * $side * ($sourceX / $centreX);
                $sourceY = $y / $taller;
                $column = (int) round($sourceX + $centreX);
                $line = (int) round($sourceY + $centreY);

                if ($face[$line][$column] ?? false) {
                    $bits |= $bit;
                }
            }

            $row .= mb_chr(0x2800 + $bits);
        }

        $rows[] = $row;
    }

    return $rows;
}

$banner = ROWS;
$columns = max(array_map(mb_strlen(...), $banner));
// the coin shows "Yii", turns to "22", and turns once more to the whole banner.
$faces = [
    dots(part($banner, NAME, $columns), $columns),
    dots(part($banner, VERSION, $columns), $columns),
    dots($banner, $columns),
];
$frames = array_fill(0, HOLD, frame($faces[0], 0.0));

for ($turn = 0; $turn < 2; $turn++) {
    for ($step = 1; $step <= TURN; $step++) {
        // ease in and out: a turn starts and ends slowly.
        $progress = $step / TURN;
        $eased = $progress * $progress * (3 - 2 * $progress);
        $angle = $eased * M_PI;
        $frames[] = frame($faces[$turn + ($angle > M_PI / 2 ? 1 : 0)], $angle);
    }
}

if (($argv[1] ?? '') === '--preview') {
    foreach ($frames as $index => $rows) {
        echo "frame {$index}\n", implode("\n", $rows), "\n";
    }

    exit(0);
}

$height = count($frames[0]);
$export = "[\n";

foreach ($frames as $rows) {
    $export .= "        [\n";

    foreach ($rows as $row) {
        $export .= "            '{$row}',\n";
    }

    $export .= "        ],\n";
}

$export .= '    ]';

echo <<<PHP
    <?php

    declare(strict_types=1);

    namespace yii2\\framework\\installer\\Console;

    /**
     * Holds the frames of the opening of the banner: a coin with "Yii" on one face and "22" on the other.
     *
     * Generated by `build/banner-frames.php`; change that script and run it again instead of editing this file.
     */
    final class BannerFrames
    {
        /**
         * @var list<list<string>> Frames in the order they are shown, each one the rows of the banner in braille.
         */
        public const array FRAMES = {$export};

        /**
         * Rows of every frame.
         */
        public const int HEIGHT = {$height};

        /**
         * Cells across every row of every frame.
         */
        public const int WIDTH = {$columns};
    }

    PHP;
