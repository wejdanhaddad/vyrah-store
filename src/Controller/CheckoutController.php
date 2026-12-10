<?php
namespace App\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use App\Entity\Basket;
use App\Form\AddressType;
use App\Repository\AddressRepository;

class CheckoutController extends AbstractController
{
    private $basket;

    private $entityManager;

    public function __construct(EntityManagerInterface $objectManager)
    {
        $this->entityManager = $objectManager;
        $this->basket = new Basket($objectManager);
    }

    public function address(Request $req, AddressRepository $addressRepository)
    {
        if (!$this->basket->hasProducts()) {
            return $this->redirectToRoute('basket_show');
        }
        $billingAddress = $addressRepository
            ->findCurrentWithType($this->getUser()->getId(), 'billing');
        if (null === $billingAddress) {
            $this->addFlash('info', 'Veuillez renseigner une adresse de facturation avant de continuer');
            return $this->redirectToRoute('user_account');
        }

        $address = $addressRepository
            ->findCurrentWithType($this->getUser()->getId(), 'shipping');
        $form = $this->createForm(AddressType::class, $address);
        
        $form->handleRequest($req);
        
        if ($form->isSubmitted() && $form->isValid()) {
            $address = $form->getData();
           
            $uow = $this->entityManager->getUnitOfWork();
            $uow->computeChangeSets();

            if ($uow->isEntityScheduled($address)) {
                $address = clone $address;
                $address->setDateCreated(new \DateTime());
            }

            $address->setType('shipping')
                    ->setCountry('Tunisia')
                    ->setUser($this->getUser());
            
            $this->entityManager->persist($address);
            $this->entityManager->flush();

            $req->getSession()->set('checkout/address', true);

            return $this->redirectToRoute('checkout_shipping');
        }

        return $this->render('shop/checkout/address.html.twig', [
            'address_form' => $form->createView(),
        ]);
    }

    public function shipping(Request $req)
    {
        if (!$req->getSession()->get('checkout/address')) {
            return $this->redirectToRoute('basket_show');
        }

        $form = $this->createForm(\App\Form\ShippingMethodType::class, null);

        $form->handleRequest($req);

        if ($form->isSubmitted() && $form->isValid()) {
            $shippingMethod = $form->getData()['shippingMethod'];
            
            $this->basket->addShippingMethod($shippingMethod);

            $req->getSession()->set('checkout/shipping', true);

            return $this->redirectToRoute('checkout_summary');
        }

        return $this->render('shop/checkout/shipping.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    public function summary(Request $req)
    {
        if (!$req->getSession()->get('checkout/shipping')) {
            return $this->redirectToRoute('basket_show');
        }
        $req->getSession()->set('checkout/summary', true);

        $products = $this->basket->getProducts();
        $totalPrice = $this->basket->totalPrice($products);
        $shippingFee = $this->basket->getShippingMethod()->getFee();
        $grandTotal = $this->basket->grandTotal();
        
        return $this->render('shop/checkout/summary.html.twig', [
            'products' => $products,
            'total_price' => $totalPrice,
            'shipping_fee' => $shippingFee,
            'grand_total' => $grandTotal,
        ]);
    }

    public function payment(Request $req)
    {
        if (!$req->getSession()->get('checkout/summary')) {
            return $this->redirectToRoute('basket_show');
        }
        $req->getSession()->set('checkout/payment', true);

        return $this->render('shop/checkout/payment.html.twig');
    }
}
