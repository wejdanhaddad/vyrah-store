<?php

namespace App\Tests\Payments;

use App\Entity\Basket;
use App\Entity\Product;
use App\Payments\PaypalFactory;
use PHPUnit\Framework\TestCase;

class PaypalFactoryTest extends TestCase
{
    public function testCreateBuildsOrderFromServerBasketAmounts(): void
    {
        $product = $this->createStub(Product::class);
        $product->method('getName')->willReturn('Phone');
        $product->method('getPrice')->willReturn(20.0);
        $product->method('getQuantity')->willReturn(3);

        $basket = $this->createStub(Basket::class);
        $basket->method('getProducts')->willReturn([$product]);
        $basket->method('totalPrice')->willReturn(60.0);
        $basket->method('getShippingFee')->willReturn(5.0);
        $basket->method('grandTotal')->willReturn(65.0);

        $order = PaypalFactory::create(
            $basket,
            'https://shop.example/return',
            'https://shop.example/cancel'
        );

        $purchaseUnit = $order->getPurchaseUnits()[0];
        $amount = $purchaseUnit->getAmount();
        $breakdown = $amount->getBreakdown();

        self::assertSame('CAPTURE', $order->getIntent());
        self::assertSame('EUR', $amount->getCurrencyCode());
        self::assertSame('65.00', $amount->getValue());
        self::assertSame('60.00', $breakdown->getItemTotal()->getValue());
        self::assertSame('5.00', $breakdown->getShipping()->getValue());
        self::assertCount(1, $purchaseUnit->getItems());
        self::assertSame('Phone', $purchaseUnit->getItems()[0]->getName());
        self::assertSame('3', $purchaseUnit->getItems()[0]->getQuantity());
        self::assertSame(
            'https://shop.example/return',
            $order->getPaymentSource()->getPaypal()->getExperienceContext()->getReturnUrl()
        );
        self::assertSame(
            'https://shop.example/cancel',
            $order->getPaymentSource()->getPaypal()->getExperienceContext()->getCancelUrl()
        );
    }

    public function testCreateRejectsAnEmptyBasket(): void
    {
        $basket = $this->createStub(Basket::class);
        $basket->method('getProducts')->willReturn([]);

        $this->expectException(\LogicException::class);

        PaypalFactory::create($basket, 'https://shop.example/return', 'https://shop.example/cancel');
    }
}
