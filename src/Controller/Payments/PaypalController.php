<?php

namespace App\Controller\Payments;

use App\Entity\Basket;
use App\Entity\User;
use App\Payments\PaypalClientFactory;
use App\Payments\PaypalFactory;
use App\Service\Mailer;
use App\Service\OrderFactory;
use Doctrine\ORM\EntityManagerInterface;
use PaypalServerSdkLib\Exceptions\ApiException;
use PaypalServerSdkLib\Models\Order as PaypalOrder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class PaypalController extends AbstractController
{
    private Basket $basket;

    public function __construct(private EntityManagerInterface $entityManager)
    {
        $this->basket = new Basket($entityManager);
    }

    public function paypalCheckout(Request $request, PaypalClientFactory $clientFactory): Response
    {
        if (!$this->isCsrfTokenValid('paypal_checkout', $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        if (
            !($this->getUser() instanceof User)
            || !$request->getSession()->get('checkout/payment')
            || !$this->basket->hasProducts()
        ) {
            return $this->redirectToRoute('basket_show');
        }

        $baseUrl = $request->getSchemeAndHttpHost();
        $orderRequest = PaypalFactory::create(
            $this->basket,
            $baseUrl . $this->generateUrl('paypal_payment'),
            $baseUrl . $this->generateUrl('checkout_payment')
        );

        try {
            $apiResponse = $clientFactory->createClient()
                ->getOrdersController()
                ->createOrder([
                    'body' => $orderRequest,
                    'prefer' => 'return=representation',
                ]);
        } catch (ApiException) {
            $this->addFlash('danger', 'Impossible de démarrer le paiement. Veuillez réessayer.');

            return $this->redirectToRoute('checkout_payment');
        }

        $order = $apiResponse->getResult();
        if (!$apiResponse->isSuccess() || !$order instanceof PaypalOrder || $order->getId() === null) {
            $this->addFlash('danger', 'Impossible de démarrer le paiement. Veuillez réessayer.');

            return $this->redirectToRoute('checkout_payment');
        }

        $approvalUrl = null;
        foreach ($order->getLinks() ?? [] as $link) {
            if (in_array($link->getRel(), ['approve', 'payer-action'], true)) {
                $approvalUrl = $link->getHref();
                break;
            }
        }

        if ($approvalUrl === null) {
            throw new \UnexpectedValueException('PayPal did not return an approval URL.');
        }

        $request->getSession()->set('checkout/paypal-order-id', $order->getId());

        return $this->redirect($approvalUrl);
    }

    public function paypalPayment(
        Request $request,
        PaypalClientFactory $clientFactory,
        Mailer $mailer,
        OrderFactory $orderFactory
    ): Response {
        $storedOrderId = $request->getSession()->get('checkout/paypal-order-id');
        $returnedOrderId = $request->query->get('token');
        if (
            !is_string($storedOrderId)
            || !is_string($returnedOrderId)
            || $storedOrderId === ''
            || $storedOrderId !== $returnedOrderId
        ) {
            return $this->redirectToRoute('basket_show');
        }
        if (!$this->basket->hasProducts()) {
            return $this->redirectToRoute('basket_show');
        }

        $user = $this->getUser();
        if (!($user instanceof User)) {
            throw $this->createAccessDeniedException();
        }

        try {
            $apiResponse = $clientFactory->createClient()
                ->getOrdersController()
                ->captureOrder([
                    'id' => $storedOrderId,
                    'paypalRequestId' => 'capture-' . $storedOrderId,
                    'prefer' => 'return=representation',
                ]);
        } catch (ApiException) {
            $this->addFlash('danger', 'Impossible de vérifier le paiement. Veuillez réessayer.');

            return $this->redirectToRoute('checkout_payment');
        }

        $orderResponse = $apiResponse->getResult();
        $purchaseUnit = $orderResponse instanceof PaypalOrder
            ? ($orderResponse->getPurchaseUnits()[0] ?? null)
            : null;
        $capture = $purchaseUnit?->getPayments()?->getCaptures()[0] ?? null;
        $capturedAmount = $capture?->getAmount();
        $expectedAmount = number_format($this->basket->grandTotal(), 2, '.', '');

        if (
            !$apiResponse->isSuccess()
            || !$orderResponse instanceof PaypalOrder
            || $orderResponse->getStatus() !== 'COMPLETED'
            || $capture?->getStatus() !== 'COMPLETED'
            || $capturedAmount === null
            || $capturedAmount->getCurrencyCode() !== 'EUR'
            || $capturedAmount->getValue() !== $expectedAmount
        ) {
            $this->addFlash('danger', 'Le paiement n’a pas pu être confirmé.');

            return $this->redirectToRoute('checkout_payment');
        }

        $order = $orderFactory->create($this->basket, $user, 'paypal');
        $this->entityManager->persist($order);
        $this->entityManager->flush();

        $request->getSession()->remove('checkout/paypal-order-id');
        $request->getSession()->remove('checkout/payment');
        $mailer->orderConfirmation($user);
        $this->basket->clear();

        return $this->render('shop/order_confirmation.html.twig');
    }
}
