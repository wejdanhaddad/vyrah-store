<?php
namespace App\Controller\Admin;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use App\Form\OrderStatusType;
use App\Repository\OrderRepository;

class OrderController extends AbstractController
{
    public function index(OrderRepository $orderRepository)
    {
        $orders = $orderRepository->findAll();
        
        return $this->render('admin/orders.html.twig', [
            'orders' => $orders,
        ]);
    }

    public function show(Request $req, $id, OrderRepository $orderRepository, EntityManagerInterface $entityManager)
    {
        $order = $orderRepository->find($id);

        if (!$order) {
            throw $this->createNotFoundException('Cette commande n\'existe pas');
        }

        $form = $this->createForm(OrderStatusType::class, $order);

        $form->handleRequest($req);

        if ($form->isSubmitted() && $form->isValid()) {
            $order = $form->getData();

            $entityManager->persist($order);
            $entityManager->flush();
        }

        return $this->render('admin/order_details.html.twig', [
            'order' => $order,
            'form' => $form->createView(),
        ]);
    }
}
