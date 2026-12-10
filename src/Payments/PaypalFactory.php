<?php
namespace App\Payments;

use App\Entity\Basket;
use PaypalServerSdkLib\Models\Builders\AmountBreakdownBuilder;
use PaypalServerSdkLib\Models\Builders\AmountWithBreakdownBuilder;
use PaypalServerSdkLib\Models\Builders\ItemRequestBuilder;
use PaypalServerSdkLib\Models\Builders\MoneyBuilder;
use PaypalServerSdkLib\Models\Builders\PaypalWalletBuilder;
use PaypalServerSdkLib\Models\Builders\PaypalWalletExperienceContextBuilder;
use PaypalServerSdkLib\Models\Builders\OrderRequestBuilder;
use PaypalServerSdkLib\Models\Builders\PaymentSourceBuilder;
use PaypalServerSdkLib\Models\Builders\PurchaseUnitRequestBuilder;
use PaypalServerSdkLib\Models\CheckoutPaymentIntent;
use PaypalServerSdkLib\Models\OrderRequest;
use PaypalServerSdkLib\Models\PaypalExperienceUserAction;

class PaypalFactory
{
    public static function create(Basket $basket, string $returnUrl, string $cancelUrl): OrderRequest
    {
        $products = $basket->getProducts();
        if (!$products) {
            throw new \LogicException('Cannot create a PayPal order from an empty basket.');
        }

        $items = [];
        foreach ($products as $product) {
            $name = $product->getName();
            $price = $product->getPrice();
            $quantity = $product->getQuantity();
            if ($name === null || $price === null || $price < 0 || $quantity === null || $quantity < 1) {
                throw new \LogicException('Basket contains an invalid product.');
            }

            $unitAmount = MoneyBuilder::init('EUR', number_format($price, 2, '.', ''))->build();
            $items[] = ItemRequestBuilder::init($name, $unitAmount, (string) $quantity)->build();
        }

        $itemTotal = number_format($basket->totalPrice($products), 2, '.', '');
        $shippingFeeValue = $basket->getShippingFee();
        $totalValue = $basket->grandTotal();
        if ($shippingFeeValue < 0 || $totalValue <= 0) {
            throw new \LogicException('Basket contains an invalid total.');
        }

        $shippingFee = number_format($shippingFeeValue, 2, '.', '');
        $total = number_format($totalValue, 2, '.', '');

        $breakdown = AmountBreakdownBuilder::init()
            ->itemTotal(MoneyBuilder::init('EUR', $itemTotal)->build())
            ->shipping(MoneyBuilder::init('EUR', $shippingFee)->build())
            ->build();

        $amount = AmountWithBreakdownBuilder::init('EUR', $total)
            ->breakdown($breakdown)
            ->build();

        $purchaseUnit = PurchaseUnitRequestBuilder::init($amount)
            ->description('Order payment')
            ->items($items)
            ->build();

        $paypalWallet = PaypalWalletBuilder::init()
            ->experienceContext(PaypalWalletExperienceContextBuilder::init()
                ->returnUrl($returnUrl)
                ->cancelUrl($cancelUrl)
                ->userAction(PaypalExperienceUserAction::PAY_NOW)
                ->build())
            ->build();

        $paymentSource = PaymentSourceBuilder::init()
            ->paypal($paypalWallet)
            ->build();

        return OrderRequestBuilder::init(CheckoutPaymentIntent::CAPTURE, [$purchaseUnit])
            ->paymentSource($paymentSource)
            ->build();
    }
}
