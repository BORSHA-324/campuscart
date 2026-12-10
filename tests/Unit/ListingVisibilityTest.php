<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Listing::isVisibleTo(): who may open a listing's page. */
final class ListingVisibilityTest extends TestCase
{
    public static function cases(): array
    {
        $seller = ['id' => 7, 'role' => 'user'];
        $other = ['id' => 8, 'role' => 'user'];
        $admin = ['id' => 9, 'role' => 'admin'];
        return [
            'available, guest'      => ['available', null, true],
            'sold, guest'           => ['sold', null, true],
            'hidden, guest'         => ['hidden', null, false],
            'hidden, other student' => ['hidden', $other, false],
            'hidden, its seller'    => ['hidden', $seller, true],
            'hidden, admin'         => ['hidden', $admin, true],
        ];
    }

    #[DataProvider('cases')]
    public function testVisibility(string $status, ?array $user, bool $visible): void
    {
        $this->assertSame($visible, Listing::isVisibleTo(['status' => $status, 'seller_id' => '7'], $user));
    }
}
