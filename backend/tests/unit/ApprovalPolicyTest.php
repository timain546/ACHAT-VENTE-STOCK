<?php

use App\Libraries\ApprovalPolicy;
use PHPUnit\Framework\TestCase;

/**
 * Tests unitaires sans base de données : seuils d'approbation.
 *
 * Seuils de démonstration : N1 <= 1 000 000, N2 <= 5 000 000, N3 illimité.
 *
 * @internal
 */
final class ApprovalPolicyTest extends TestCase
{
    /** @return list<array{level: int, max_amount: string|null}> */
    private function levels(): array
    {
        return [
            ['level' => 1, 'max_amount' => '1000000.00'],
            ['level' => 2, 'max_amount' => '5000000.00'],
            ['level' => 3, 'max_amount' => null],
        ];
    }

    public function testCumulativeThresholds(): void
    {
        $this->assertSame([1], ApprovalPolicy::requiredLevels($this->levels(), '1000000.00', true));
        $this->assertSame([1, 2], ApprovalPolicy::requiredLevels($this->levels(), '1000000.01', true));
        $this->assertSame([1, 2], ApprovalPolicy::requiredLevels($this->levels(), '5000000.00', true));
        $this->assertSame([1, 2, 3], ApprovalPolicy::requiredLevels($this->levels(), '5000000.01', true));
    }

    public function testNonCumulativeThresholds(): void
    {
        $this->assertSame([1], ApprovalPolicy::requiredLevels($this->levels(), '1000000.00', false));
        $this->assertSame([2], ApprovalPolicy::requiredLevels($this->levels(), '1000000.01', false));
        $this->assertSame([2], ApprovalPolicy::requiredLevels($this->levels(), '5000000.00', false));
        $this->assertSame([3], ApprovalPolicy::requiredLevels($this->levels(), '5000000.01', false));
    }

    public function testLevelsAreSorted(): void
    {
        $unsorted = [
            ['level' => 3, 'max_amount' => null],
            ['level' => 1, 'max_amount' => '1000000.00'],
            ['level' => 2, 'max_amount' => '5000000.00'],
        ];

        $this->assertSame([1, 2], ApprovalPolicy::requiredLevels($unsorted, '1000000.01', true));
    }

    public function testEmptyLevelsRequiresNothing(): void
    {
        $this->assertSame([], ApprovalPolicy::requiredLevels([], '99999999', true));
    }

    public function testNextLevelAndCompletion(): void
    {
        $required = [1, 2, 3];

        $this->assertSame(1, ApprovalPolicy::nextLevel($required, []));
        $this->assertSame(2, ApprovalPolicy::nextLevel($required, [1]));
        $this->assertSame(3, ApprovalPolicy::nextLevel($required, [2, 1]));
        $this->assertNull(ApprovalPolicy::nextLevel($required, [1, 2, 3]));
        $this->assertSame([2, 3], ApprovalPolicy::pendingLevels($required, [1]));
        $this->assertFalse(ApprovalPolicy::isComplete($required, [1, 2]));
        $this->assertTrue(ApprovalPolicy::isComplete($required, [3, 2, 1]));
    }
}
