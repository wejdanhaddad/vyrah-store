<?php
namespace App\Controller\Admin;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use App\Repository\OrderRepository;
use App\Repository\ProductRepository;
use App\Repository\TransactionRepository;

class AdminController extends AbstractController
{
    public function index(ProductRepository $productRepository, TransactionRepository $transactionRepository)
    {
        $productRows = $productRepository->countCurrentlySelling();
        
        $totalRevenue = $transactionRepository->sumAll();

        return $this->render('admin/index.html.twig', [
            'product_rows' => $productRows,
            'total_revenue' => $totalRevenue,
        ]);
    }

    public function productCount(ProductRepository $productRepository): Response
    {
        return new Response((string) $productRepository->countCurrentlySelling());
    }

    public function pendingOrdersCount(OrderRepository $orderRepository): Response
    {
        return new Response((string) $orderRepository->count(['status' => 'processing']));
    }
}
