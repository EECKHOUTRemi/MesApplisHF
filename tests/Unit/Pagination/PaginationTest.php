<?php

namespace App\Tests\Unit\Pagination;

use App\Pagination\Pagination;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Calculs de navigation : nombre de pages, bornes et numéros affichés.
 */
class PaginationTest extends TestCase
{
    /**
     * @param int $page
     * @param int $total
     * @return Pagination<mixed>
     */
    private function pagination(int $page, int $total): Pagination
    {
        return new Pagination([], $page, 10, $total);
    }

    public function testFromArraySlicesTheRequestedPage(): void
    {
        $items = range(1, 25);

        $this->assertSame(range(1, 10), Pagination::fromArray($items, 1, 10)->items);
        $this->assertSame(range(21, 25), Pagination::fromArray($items, 3, 10)->items);
        $this->assertSame(25, Pagination::fromArray($items, 3, 10)->total);
        $this->assertSame([], Pagination::fromArray($items, 4, 10)->items);
        $this->assertTrue(Pagination::fromArray($items, 4, 10)->isOutOfRange());
    }

    public function testPageCountRoundsUpAndIsAtLeastOne(): void
    {
        $this->assertSame(1, $this->pagination(1, 0)->pageCount());
        $this->assertSame(1, $this->pagination(1, 10)->pageCount());
        $this->assertSame(2, $this->pagination(1, 11)->pageCount());
    }

    public function testBounds(): void
    {
        $first = $this->pagination(1, 25);
        $this->assertFalse($first->hasPrevious());
        $this->assertTrue($first->hasNext());

        $last = $this->pagination(3, 25);
        $this->assertTrue($last->hasPrevious());
        $this->assertFalse($last->hasNext());

        $this->assertFalse($last->isOutOfRange());
        $this->assertTrue($this->pagination(4, 25)->isOutOfRange());
        // Fil vide : la page 1 existe quand même (message « Le fil est vide »).
        $this->assertFalse($this->pagination(1, 0)->isOutOfRange());
    }

    /**
     * @return iterable<string, array{int, int, list<int|null>}>
     */
    public static function pageNumbersProvider(): iterable
    {
        yield 'peu de pages' => [1, 30, [1, 2, 3]];
        yield 'début' => [1, 200, [1, 2, 3, null, 20]];
        yield 'milieu' => [10, 200, [1, null, 8, 9, 10, 11, 12, null, 20]];
        yield 'fin' => [20, 200, [1, null, 18, 19, 20]];
        yield 'pas de saut d\'une seule page' => [4, 200, [1, 2, 3, 4, 5, 6, null, 20]];
    }

    /**
     * @param int $page
     * @param int $total
     * @param list<int|null> $expected
     * @return void
     */
    #[DataProvider('pageNumbersProvider')]
    public function testPageNumbers(int $page, int $total, array $expected): void
    {
        $this->assertSame($expected, $this->pagination($page, $total)->pageNumbers());
    }
}
