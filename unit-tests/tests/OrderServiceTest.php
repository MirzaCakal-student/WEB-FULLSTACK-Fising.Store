<?php

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for OrderService::create_order_from_cart.
 * All DAOs are mocks: the test controls what the "database" returns.
 */
#[AllowMockObjectsWithoutExpectations]
final class OrderServiceTest extends TestCase
{
    private OrderDAO&MockObject $orderDao;
    private OrderItemDAO&MockObject $orderItemDao;
    private CartItemDAO&MockObject $cartDao;
    private OrderService $service;

    /** Two cart lines: 2 x 10.50 and 1 x 5.00, so the goods total is 26.00 */
    private const CART = [
        ['product_id' => 3, 'price' => '10.50', 'quantity' => 2],
        ['product_id' => 8, 'price' => '5.00', 'quantity' => 1],
    ];

    protected function setUp(): void
    {
        $this->orderDao = $this->createMock(OrderDAO::class);
        $this->orderItemDao = $this->createMock(OrderItemDAO::class);
        $this->cartDao = $this->createMock(CartItemDAO::class);
        $this->service = make_service(OrderService::class, [
            'dao' => $this->orderDao,
            'orderItemDao' => $this->orderItemDao,
            'cartItemDao' => $this->cartDao,
            'productDao' => $this->createStub(ProductDAO::class),
        ]);
    }

    public function testEmptyCartCannotBecomeAnOrder(): void
    {
        $this->cartDao->method('getByUserId')->willReturn([]);
        $this->orderDao->expects($this->never())->method('insert');

        $this->expectExceptionMessage('Cart is empty.');
        $this->service->create_order_from_cart(1);
    }

    public function testOrderTotalIsSumOfPriceTimesQuantity(): void
    {
        $this->cartDao->method('getByUserId')->willReturn(self::CART);
        $this->orderDao->expects($this->once())->method('insert')
            ->with($this->callback(function (array $order) {
                $this->assertSame(1, $order['user_id']);
                $this->assertEqualsWithDelta(26.00, $order['total_amount'], 0.001);
                $this->assertSame('pending', $order['status']);
                return true;
            }))
            ->willReturn(100);

        $this->service->create_order_from_cart(1);
    }

    public function testOneOrderItemIsSavedPerCartLineWithPriceSnapshot(): void
    {
        $this->cartDao->method('getByUserId')->willReturn(self::CART);
        $this->orderDao->method('insert')->willReturn(100);

        $saved = [];
        $this->orderItemDao->expects($this->exactly(2))->method('insert')
            ->willReturnCallback(function (array $row) use (&$saved) {
                $saved[] = $row;
                return count($saved);
            });

        $this->service->create_order_from_cart(1);

        $this->assertSame(
            [
                ['order_id' => 100, 'product_id' => 3, 'quantity' => 2, 'price' => '10.50'],
                ['order_id' => 100, 'product_id' => 8, 'quantity' => 1, 'price' => '5.00'],
            ],
            $saved
        );
    }

    public function testCreatedOrderIsReturnedWithItsItems(): void
    {
        $this->cartDao->method('getByUserId')->willReturn(self::CART);
        $this->orderDao->method('insert')->willReturn(100);
        $this->orderDao->method('getById')->with(100)
            ->willReturn(['order_id' => 100, 'status' => 'pending']);
        $this->orderItemDao->method('getByOrderId')->with(100)
            ->willReturn([['product_id' => 3], ['product_id' => 8]]);

        $order = $this->service->create_order_from_cart(1);

        $this->assertSame(100, $order['order_id']);
        $this->assertCount(2, $order['items']);
    }

    public function testUnknownOrderIdReturnsFalseWithoutLoadingItems(): void
    {
        $this->orderDao->method('getById')->willReturn(false);
        $this->orderItemDao->expects($this->never())->method('getByOrderId');

        $this->assertFalse($this->service->get_order_by_id(404));
    }

    #[Group('known-defect')]
    public function testOrderTotalIncludesShippingShownAtCheckout(): void
    {
        // The checkout page (FRONTEND/JS/CheckoutService.js) shows
        // total = subtotal + 5.00 EUR shipping and the customer confirms that amount.
        // The backend saves total_amount without shipping (26.00 instead of 31.00).
        $this->cartDao->method('getByUserId')->willReturn(self::CART);
        $this->orderDao->expects($this->once())->method('insert')
            ->with($this->callback(function (array $order) {
                $this->assertEqualsWithDelta(31.00, $order['total_amount'], 0.001);
                return true;
            }))
            ->willReturn(100);

        $this->service->create_order_from_cart(1);
    }
}
