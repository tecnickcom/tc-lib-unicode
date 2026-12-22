<?php

/**
 * BidiLtrIdentityTest.php
 *
 * @category  Library
 * @package   Unicode
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-unicode
 *
 * This file is part of tc-lib-unicode software library.
 */

namespace Test;

use Com\Tecnick\Unicode\Bidi;
use Com\Tecnick\Unicode\Data\Constant as UniConstant;
use Com\Tecnick\Unicode\Data\Type as UniType;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Bidi::isLtrIdentity() and the content flags test
 *
 * @category  Library
 * @package   Unicode
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-unicode
 */
class BidiLtrIdentityTest extends TestUtil
{
    /**
     * Content flags of one codepoint, computed from the bidi class data.
     */
    private static function referenceFlags(int $ord, bool $keepbreaks): int
    {
        if (
            $ord >= UniConstant::LRE && $ord <= UniConstant::RLO
            || $ord >= UniConstant::LRI && $ord <= UniConstant::PDI
        ) {
            return Bidi::CONTAINS_FORMATTING;
        }

        $type = UniType::getType($ord);
        if ($type === 'AL' || $type === 'AN') {
            return Bidi::CONTAINS_ARABIC | Bidi::CONTAINS_RTL;
        }

        if ($type === 'R') {
            return Bidi::CONTAINS_RTL;
        }

        if ($type === 'BN' && !($keepbreaks && isset(Bidi::LINE_BREAK_CONTROLS[$ord]))) {
            return Bidi::CONTAINS_REMOVED;
        }

        return 0;
    }

    /**
     * Runs the constructor and reports whether the bidirectional algorithm ran.
     *
     * @param array<int> $ordarr
     *
     * @throws \Com\Tecnick\Unicode\Exception
     */
    private static function constructorProcesses(array $ordarr, string $forcedir, bool $keepbreaks): bool
    {
        $bidi = new class(null, null, $ordarr, $forcedir, true, $keepbreaks) extends Bidi {
            public bool $processed = false;

            #[\Override]
            protected function process(bool $shaping, bool $keepbreaks = false): void
            {
                $this->processed = true;
                parent::process($shaping, $keepbreaks);
            }
        };

        return $bidi->processed;
    }

    public function testLowCodepointsMatchTheData(): void
    {
        $this->assertLessThan(UniConstant::LRE, Bidi::LOW_LIMIT);
        for ($ord = 0; $ord < Bidi::LOW_LIMIT; ++$ord) {
            $type = UniType::getType($ord);
            $this->assertNotContains($type, ['R', 'AL', 'AN'], \sprintf('U+%04X', $ord));
            $this->assertSame($type === 'BN', isset(Bidi::LOW_BN[$ord]), \sprintf('U+%04X', $ord));
        }

        foreach (\array_keys(Bidi::LOW_BN) as $ord) {
            $this->assertLessThan(Bidi::LOW_LIMIT, $ord);
        }
    }

    /**
     * Every codepoint alone gives the same answer as the bidi class data.
     *
     * @throws \Com\Tecnick\Unicode\Exception
     */
    public function testIsLtrIdentityForEveryCodepoint(): void
    {
        $mismatch = [];
        for ($ord = 0; $ord <= 0x10FFFF; ++$ord) {
            foreach ([false, true] as $keepbreaks) {
                $expected = self::referenceFlags($ord, $keepbreaks) === 0;
                if (Bidi::isLtrIdentity([$ord], '', $keepbreaks) !== $expected) {
                    $mismatch[] = \sprintf('U+%04X keepbreaks=%d', $ord, (int) $keepbreaks);
                }
            }
        }

        $this->assertSame([], $mismatch);
    }

    /**
     * @param array<int> $ordarr
     *
     * @throws \Com\Tecnick\Unicode\Exception
     */
    #[DataProvider('identityDataProvider')]
    public function testIsLtrIdentity(array $ordarr, string $forcedir, bool $keepbreaks, bool $expected): void
    {
        $this->assertSame($expected, Bidi::isLtrIdentity($ordarr, $forcedir, $keepbreaks));
        $this->assertSame(
            !$expected,
            self::constructorProcesses($ordarr, $forcedir, $keepbreaks),
            'the constructor runs the algorithm exactly when isLtrIdentity() is false',
        );

        if (!$expected) {
            return;
        }

        $bidi = new Bidi(null, null, $ordarr, $forcedir, true, $keepbreaks);
        $this->assertSame($ordarr, $bidi->getOrdArray());
        $this->assertSame(\array_fill(0, \count($ordarr), 0), $bidi->getLogicalLevels());
    }

    /**
     * @return array<string, array{array<int>, string, bool, bool}>
     */
    public static function identityDataProvider(): array
    {
        $latin = [0x48, 0x65, 0x6C, 0x6C, 0x6F, 0x20, 0x31, 0x32, 0x2E, 0x33];
        return [
            'latin' => [$latin, '', false, true],
            'latin forced L' => [$latin, 'L', false, true],
            'latin forced R' => [$latin, 'R', false, false],
            'latin forced rtl word' => [$latin, 'rtl', false, false],
            'latin with combining mark' => [[0x61, 0x0301, 0x62], '', false, true],
            'greek and cyrillic' => [[0x03B1, 0x03B2, 0x0430, 0x0431], '', false, true],
            'cjk' => [[0x4E2D, 0x6587], '', false, true],
            'devanagari' => [[0x0915, 0x093F], '', false, true],
            'hebrew' => [[0x61, 0x05D0], '', false, false],
            'arabic' => [[0x61, 0x0627], '', false, false],
            'arabic number' => [[0x31, 0x0660], '', false, false],
            'hebrew forced L' => [[0x05D0, 0x05D1], 'L', false, false],
            'tab and newline' => [[0x61, 0x09, 0x0A, 0x62], '', false, true],
            'null' => [[0x61, 0x00, 0x62], '', false, false],
            'delete' => [[0x61, 0x7F, 0x62], '', false, false],
            'soft hyphen' => [[0x61, 0xAD, 0x62], '', false, false],
            'soft hyphen kept' => [[0x61, 0xAD, 0x62], '', true, true],
            'zero width space' => [[0x61, 0x200B, 0x62], '', false, false],
            'zero width space kept' => [[0x61, 0x200B, 0x62], '', true, true],
            'zero width joiner kept' => [[0x61, 0x200D, 0x62], '', true, false],
            'embedding' => [[0x61, 0x202A, 0x62, 0x202C], '', false, false],
            'isolate' => [[0x61, 0x2066, 0x62, 0x2069], '', false, false],
            'byte order mark' => [[0xFEFF, 0x61], '', false, false],
        ];
    }
}
