<?php

declare(strict_types=1);

namespace Tests\Db;

use App\Repositories\SupplierRepository;
use Tests\DbTestCase;

final class SupplierQuickOrderTest extends DbTestCase
{
    public function testQuickOrderIsOffByDefaultAndCanBeSwitched(): void
    {
        $repo = new SupplierRepository();
        self::assertSame(0, (int) $repo->find(3)['quick_order']);

        $repo->updateQuickOrder(3, true);
        self::assertSame(1, (int) $repo->find(3)['quick_order']);
        self::assertSame(0, (int) $repo->find(2)['quick_order'], 'andere Lieferanten bleiben unberührt');

        $repo->updateQuickOrder(3, false);
        self::assertSame(0, (int) $repo->find(3)['quick_order']);
    }
}
