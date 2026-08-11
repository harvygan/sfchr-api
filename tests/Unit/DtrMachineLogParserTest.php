<?php

namespace Tests\Unit;

use App\Services\DTR\DtrMachineLogParser;
use PHPUnit\Framework\TestCase;

class DtrMachineLogParserTest extends TestCase
{
    public function test_same_time_out_and_in_have_distinct_import_identities(): void
    {
        $parser = new DtrMachineLogParser();

        $out = $parser->parseLine(':[3019024]:[07132026]:[1210]:[O]');
        $in = $parser->parseLine(':[3019024]:[07132026]:[1210]:[I]');

        $this->assertNotNull($out);
        $this->assertNotNull($in);
        $this->assertSame('2026-07-13', $out['ddate']);
        $this->assertSame('12:10:00', $out['dtime']);
        $this->assertSame($out['dtime'], $in['dtime']);
        $this->assertNotSame($out['dtype'], $in['dtype']);
        $this->assertNotSame($parser->identityKey($out), $parser->identityKey($in));
    }

    public function test_repeated_identical_punch_has_the_same_import_identity(): void
    {
        $parser = new DtrMachineLogParser();

        $first = $parser->parseLine(':[3019024]:[07132026]:[1210]:[O]');
        $second = $parser->parseLine(':[3019024]:[07132026]:[1210]:[O]');

        $this->assertSame($parser->identityKey($first), $parser->identityKey($second));
    }
}
