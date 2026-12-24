<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Provider;

/**
 * Data provider for {@see \yii2\framework\installer\tests\Console\ParagraphTest} test cases.
 *
 * Provides texts with the lines they take in terminals of several widths.
 */
final class ParagraphProvider
{
    /**
     * @return iterable<string, array{int, string, string, string}>
     */
    public static function terminals(): iterable
    {
        yield 'text as wide as the terminal' => [30, '    - ', 'aaaa bbbb cccc dddd eeee', '    - aaaa bbbb cccc dddd eeee'];
        yield 'text one column wider' => [29, '    - ', 'aaaa bbbb cccc dddd eeee', "    - aaaa bbbb cccc dddd\n      eeee"];
        yield 'lead of several bytes' => [26, '  ✔ ', 'aaaa bbbb cccc dddd eeee', "  ✔ aaaa bbbb cccc dddd\n    eeee"];
        yield 'tags take no column' => [24, '', '<error>aaaa bbbb cccc dddd eeee</error>', '<error>aaaa bbbb cccc dddd eeee</error>'];
        yield 'terminal narrower than its indent' => [
            5,
            '    - ',
            'aaaa bbbb cccc dddd eeee',
            "    - aaaa bbbb cccc dddd\n      eeee",
        ];
    }
}
