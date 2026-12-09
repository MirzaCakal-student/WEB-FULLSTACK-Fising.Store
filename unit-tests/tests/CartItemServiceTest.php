<?php

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for CartItemService::add_to_cart.
 * The DAOs (database layer) are replaced with mocks, so no database is needed.
 */
#[AllowMockObjectsWithoutExpectations]
final class CartItemServiceTest extends TestCase
{
    private CartItemDAO&MockObject $cartDao;
    private ProductDAO&MockObject $productDao;
    private CartItemService $service;

    protected function setUp(): void
    {
        $this->cartDao = $this->createMock(CartItemDAO::class);
        $this->productDao = $this->createMock(ProductDAO::class);
        $this->service = make_service(CartItemService::class, [
            'dao' => $this->cartDao,
            'productDao' => $this->productDao,
        ]);
    }

    private function productExists(int $stock = 10): void
    {
        $this->productDao->method('getById')
            ->willReturn(['product_id' => 7, 'name' => 'Spinning rod', 'price' => '49.90', 'stock_quantity' => $stock]);
    }

    public function testMissingUserIdIsRejected(): void
    {
        $this->expectExceptionMessage('user_id and product_id are required.');
        $this->service->add_to_cart(['product_id' => 7]);
    }

    public function testMissingProductIdIsRejected(): void
    {
        $this->expectExceptionMessage('user_id and product_id are required.');
        $this->service->add_to_cart(['user_id' => 1]);
    }

    public function testUnknownProductIsRejectedAndNothingIsSaved(): void
    {
        $this->productDao->method('getById')->willReturn(false);
        $this->cartDao->expects($this->never())->method('insert');
        $this->cartDao->expects($this->never())->method('update');

        $this->expectExceptionMessage('Product not found.');
        $this->service->add_to_cart(['user_id' => 1, 'product_id' => 999]);
    }

    public function testNewItemIsInsertedWithGivenQuantity(): void
    {
        $this->productExists();
        $this->cartDao->method('getExistingCartItem')->willReturn(false);
        $this->cartDao->expects($this->once())->method('insert')
            ->with(['user_id' => 1, 'product_id' => 7, 'quantity' => 3])
            ->willReturn(55);

        $this->assertSame(55, $this->service->add_to_cart(['user_id' => 1, 'product_id' => 7, 'quantity' => '3']));
    }

    public function testMissingQuantityDefaultsToOne(): void
    {
        $this->productExists();
        $this->cartDao->method('getExistingCartItem')->willReturn(false);
        $this->cartDao->expects($this->once())->method('insert')
            ->with($this->callback(fn (array $row) => $row['quantity'] === 1));

        $this->service->add_to_cart(['user_id' => 1, 'product_id' => 7]);
    }

    public function testZeroOrNegativeQuantityIsRaisedToOne(): void
    {
        $this->productExists();
        $this->cartDao->method('getExistingCartItem')->willReturn(false);
        $this->cartDao->expects($this->exactly(2))->method('insert')
            ->with($this->callback(fn (array $row) => $row['quantity'] === 1));

        $this->service->add_to_cart(['user_id' => 1, 'product_id' => 7, 'quantity' => 0]);
        $this->service->add_to_cart(['user_id' => 1, 'product_id' => 7, 'quantity' => -5]);
    }

    public function testSameProductAgainAddsToExistingQuantity(): void
    {
        $this->productExists();
        $this->cartDao->method('getExistingCartItem')
            ->willReturn(['cart_item_id' => 12, 'quantity' => 2]);
        $this->cartDao->expects($this->never())->method('insert');
        $this->cartDao->expects($this->once())->method('update')
            ->with(12, ['quantity' => 5]);

        $this->service->add_to_cart(['user_id' => 1, 'product_id' => 7, 'quantity' => 3]);
    }

    #[Group('known-defect')]
    public function testQuantityAboveStockIsRejected(): void
    {
        // Only 2 pieces in stock, customer adds 5. Expected: an error.
        // Actual: add_to_cart never looks at stock_quantity, so the item is saved.
        $this->productExists(stock: 2);
        $this->cartDao->method('getExistingCartItem')->willReturn(false);
        $this->cartDao->expects($this->never())->method('insert');

        $this->expectException(Exception::class);
        $this->service->add_to_cart(['user_id' => 1, 'product_id' => 7, 'quantity' => 5]);
    }
}
