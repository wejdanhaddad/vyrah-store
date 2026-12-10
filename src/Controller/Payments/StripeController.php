<?php

namespace App\Controller\Payments;

use App\Entity\Basket;
use App\Entity\User;
use App\Service\Mailer;
use App\Service\OrderFactory;
use Doctrine\ORM\EntityManagerInterface;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class StripeController extends AbstractController
{
    private Basket $basket;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private StripeClient $stripe
    )
    {
        $this->basket = new Basket($entityManager);
    }

    public function stripeCheckout(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('stripe_checkout', $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }
        $email = $user->getEmail();
        $userId = $user->getId();
        if ($email === null || $userId === null) {
            throw new \LogicException('The authenticated user must have an email address and database ID.');
        }

        if (!$request->getSession()->get('checkout/payment') || !$this->basket->hasProducts()) {
            return $this->redirectToRoute('basket_show');
        }

        $products = $this->basket->getProducts();
        if (!$products) {
            return $this->redirectToRoute('basket_show');
        }

        $lineItems = [];
        foreach ($products as $product) {
            $name = $product->getName();
            $price = $product->getPrice();
            $quantity = $product->getQuantity();
            if ($name === null || $price === null || $price < 0 || $quantity === null || $quantity < 1) {
                throw new \LogicException('Basket contains an invalid product.');
            }

            $lineItems[] = [
                'price_data' => [
                    'currency' => 'eur',
                    'unit_amount' => (int) round($price * 100),
                    'product_data' => ['name' => $name],
                ],
                'quantity' => $quantity,
            ];
        }

        $shippingFee = $this->basket->getShippingFee();
        if ($shippingFee > 0) {
            $lineItems[] = [
                'price_data' => [
                    'currency' => 'eur',
                    'unit_amount' => (int) round($shippingFee * 100),
                    'product_data' => ['name' => 'Livraison'],
                ],
                'quantity' => 1,
            ];
        }

        if ($this->basket->grandTotal() <= 0) {
            throw new \LogicException('Cannot start a payment for an empty total.');
        }

        try {
            $checkoutSession = $this->stripe->checkout->sessions->create([
                'mode' => 'payment',
                'line_items' => $lineItems,
                'customer_email' => $email,
                'client_reference_id' => (string) $userId,
                'success_url' => $request->getSchemeAndHttpHost()
                    . $this->generateUrl('stripe_payment')
                    . '?session_id={CHECKOUT_SESSION_ID}',
                'cancel_url' => $request->getSchemeAndHttpHost()
                    . $this->generateUrl('checkout_payment'),
            ]);
        } catch (ApiErrorException) {
            $this->addFlash('danger', 'Impossible de démarrer le paiement. Veuillez réessayer.');

            return $this->redirectToRoute('checkout_payment');
        }

        if (!is_string($checkoutSession->url) || $checkoutSession->url === '') {
            throw new \UnexpectedValueException('Stripe did not return a checkout URL.');
        }

        $request->getSession()->set('checkout/stripe-session', $checkoutSession->id);

        return $this->redirect($checkoutSession->url);
    }

    public function stripePayment(Request $request, Mailer $mailer, OrderFactory $orderFactory): Response
    {
        $user = $this->getUser();
        $checkoutSessionId = $request->query->get('session_id');
        $storedSessionId = $request->getSession()->get('checkout/stripe-session');

        if (
            !($user instanceof User)
            || !is_string($checkoutSessionId)
            || !is_string($storedSessionId)
            || $checkoutSessionId === ''
            || $checkoutSessionId !== $storedSessionId
        ) {
            return $this->redirectToRoute('basket_show');
        }
        if (!$this->basket->hasProducts()) {
            return $this->redirectToRoute('basket_show');
        }

        try {
            $checkoutSession = $this->stripe->checkout->sessions->retrieve($checkoutSessionId);
        } catch (ApiErrorException) {
            $this->addFlash('danger', 'Impossible de vérifier le paiement. Veuillez réessayer.');

            return $this->redirectToRoute('checkout_payment');
        }

        $expectedAmount = (int) round($this->basket->grandTotal() * 100);
        if (
            $checkoutSession->status !== 'complete'
            || $checkoutSession->payment_status !== 'paid'
            || $checkoutSession->currency !== 'eur'
            || $checkoutSession->amount_total !== $expectedAmount
            || $checkoutSession->client_reference_id !== (string) $user->getId()
        ) {
            $this->addFlash('danger', 'Le paiement n’a pas pu être confirmé.');

            return $this->redirectToRoute('checkout_payment');
        }

        $order = $orderFactory->create($this->basket, $user, 'stripe');
        $this->entityManager->persist($order);
        $this->entityManager->flush();

        $request->getSession()->remove('checkout/stripe-session');
        $request->getSession()->remove('checkout/payment');
        $mailer->orderConfirmation($user);
        $this->basket->clear();

        return $this->render('shop/order_confirmation.html.twig');
    }
}
