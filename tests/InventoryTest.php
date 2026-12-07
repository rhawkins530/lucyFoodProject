<?php

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\TestCase;

set_include_path(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . PATH_SEPARATOR . get_include_path());
require_once dirname(__DIR__) . '/database/dbInventory.php';

#[CoversFunction('changeInventoryQuantity')]
#[CoversFunction('setMinimumQuantity')]
#[CoversFunction('setAllocatedQuantity')]
#[CoversFunction('getAllInventoryItems')]
class InventoryTest extends TestCase
{
    private $inventoryIds = [];
    private $originalServerName;
    private $marker;

    protected function setUp(): void
    {
        parent::setUp();
        mysqli_report(MYSQLI_REPORT_OFF);

        $this->marker = 'phpunit-' . bin2hex(random_bytes(6));
        $this->originalServerName = $_SERVER['SERVER_NAME'] ?? null;
        $_SERVER['SERVER_NAME'] = 'localhost';
    }

    protected function tearDown(): void
    {
        if ($this->inventoryIds) {
            $con = connect();
            if ($con instanceof mysqli) {
                $ids = implode(',', array_map('intval', $this->inventoryIds));
                mysqli_query($con, "DELETE FROM dbnotifications WHERE type = 'low_stock' AND reference_id IN ($ids)");
                mysqli_query($con, "DELETE FROM dbinventory WHERE id IN ($ids)");
                mysqli_close($con);
            }
        }

        if ($this->originalServerName === null) {
            unset($_SERVER['SERVER_NAME']);
        } else {
            $_SERVER['SERVER_NAME'] = $this->originalServerName;
        }

        parent::tearDown();
    }


    // Tests changeInventoryQuantity() with valid positive and negative deltas, including the zero boundary.
    public function testChangeInventoryQuantity(): void
    {
        $id = $this->createInventory('quantity-change', 5);

        self::assertTrue(changeInventoryQuantity($id, 3));
        self::assertSame('8', (string) getInventoryQuantity($id));

        self::assertTrue(changeInventoryQuantity($id, -8));
        self::assertSame('0', (string) getInventoryQuantity($id));
    }

    // Tests setMinimumQuantity() with a valid minimum and the zero boundary.
    public function testSetMinimumQuantity(): void
    {
        $id = $this->createInventory('minimum-set', 10, 5);

        self::assertTrue(setMinimumQuantity($id, 3));
        self::assertSame('3', (string) getMinimumQuantity($id));

        self::assertTrue(setMinimumQuantity($id, 0));
        self::assertSame('0', (string) getMinimumQuantity($id));
    }

    // Tests setAllocatedQuantity() with a valid quantity and the zero boundary.
    public function testSetAllocatedQuantity(): void
    {
        $id = $this->createInventory('allocated-set', 10, 0, 5);

        self::assertTrue(setAllocatedQuantity($id, 12));
        self::assertSame('12', (string) getAllocatedQuantity($id));

        self::assertTrue(setAllocatedQuantity($id, 0));
        self::assertSame('0', (string) getAllocatedQuantity($id));
    }

    // Tests the five quantity update functions with invalid, nonnumeric quantity values.
    public function testInvalidQuantityUpdates(): void
    {
        $id = $this->createInventory('invalid-values', 10, 5, 4);

        changeInventoryQuantity($id, 'not-a-number');
        self::assertSame('10', (string) getInventoryQuantity($id));

        setMinimumQuantity($id, 'not-a-number');
        self::assertSame('5', (string) getMinimumQuantity($id));

        setAllocatedQuantity($id, 'not-a-number');
        self::assertSame('4', (string) getAllocatedQuantity($id));
    }

    // Tests getAllInventoryItems() with valid rows and zero-valued boundary fields.
    public function testGetAllInventoryItems(): void
    {
        $firstId = $this->createInventory('first-item', 0, 0, 0, 'Annex');
        $secondId = $this->createInventory('second-item', 7, 2, 3, 'Main');

        $items = getAllInventoryItems();
        self::assertIsArray($items);
        self::assertContainsOnlyInstancesOf(InventoryItem::class, $items);

        $byId = [];
        foreach ($items as $item) {
            $byId[(int) $item->getId()] = $item;
        }

        self::assertArrayHasKey($firstId, $byId);
        self::assertArrayHasKey($secondId, $byId);
        self::assertSame('Annex', $byId[$firstId]->getLocation());
        self::assertSame($this->categoryIdFor($firstId), (int) $byId[$firstId]->getItemCategoryId());
        self::assertSame($this->marker . '-first-item', $byId[$firstId]->getCategoryName());
        self::assertSame('0', (string) $byId[$firstId]->getCurrentQuantity());
        self::assertSame('0', (string) $byId[$firstId]->getMinimumQuantity());
        self::assertSame('0', (string) $byId[$firstId]->getAllocatedQuantity());

        $ids = array_map('intval', array_keys($byId));
        $sortedIds = $ids;
        sort($sortedIds);
        self::assertSame($sortedIds, $ids);
    }

    private function createInventory(
        string $suffix,
        int $quantity,
        int $minimum = 0,
        int $allocated = 0,
        string $location = 'Main'
    ): int {
        $categoryId = $this->newCategoryId();
        $con = connect();
        $stmt = mysqli_prepare(
            $con,
            'INSERT INTO dbinventory (location, item_category_id, category_name, current_quantity, minimum_quantity, allocated_quantity)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        self::assertNotFalse($stmt);

        $categoryName = $this->marker . '-' . $suffix;
        mysqli_stmt_bind_param($stmt, 'sisiii', $location, $categoryId, $categoryName, $quantity, $minimum, $allocated);
        self::assertTrue(mysqli_stmt_execute($stmt));
        $id = (int) mysqli_insert_id($con);
        mysqli_stmt_close($stmt);
        mysqli_close($con);

        self::assertGreaterThan(0, $id);
        $this->inventoryIds[] = $id;
        return $id;
    }

    private function newCategoryId(): int
    {
        return random_int(1000000000, 2000000000);
    }

    private function missingInventoryId(): int
    {
        do {
            $id = random_int(1000000000, 2000000000);
            $con = connect();
            $result = mysqli_query($con, "SELECT id FROM dbinventory WHERE id = $id");
            $exists = mysqli_fetch_assoc($result) !== null;
            mysqli_close($con);
        } while ($exists);

        return $id;
    }

    private function findByCategoryId(int $categoryId): ?array
    {
        $con = connect();
        $result = mysqli_query($con, "SELECT * FROM dbinventory WHERE item_category_id = $categoryId ORDER BY id DESC LIMIT 1");
        $row = mysqli_fetch_assoc($result);
        mysqli_close($con);
        return $row ?: null;
    }

    private function categoryIdFor(int $id): int
    {
        $con = connect();
        $result = mysqli_query($con, 'SELECT item_category_id FROM dbinventory WHERE id = ' . (int) $id);
        $row = mysqli_fetch_assoc($result);
        mysqli_close($con);
        self::assertNotFalse($row);
        return (int) $row['item_category_id'];
    }
}
