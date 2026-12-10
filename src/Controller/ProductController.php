<?php
namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use App\Repository\ProductRepository;

class ProductController extends AbstractController
{
    public function index(ProductRepository $productRepository)
    {
        $allProducts = $productRepository->findAll();
        $latestProducts = $productRepository->findLatest(3);

        return $this->render('shop/index.html.twig', [
            'all_products' => $allProducts,
            'latest_products' => $latestProducts,
        ]);
    }

    public function show(string $slug, ProductRepository $productRepository)
    {
        $product = $productRepository->findOneBySlug($slug);

        if (!$product) {
            throw $this->createNotFoundException();
        }

        return $this->render('shop/product_single.html.twig', [
            'product' => $product,
        ]);
    }
}
