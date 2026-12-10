<?php
namespace App\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Entity\User;
use App\Form\LoginType;
use App\Form\RegisterType;
use App\Form\ChangePasswordType;
use App\Form\Model\ChangePassword;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class SecurityController extends AbstractController
{
    public function login(AuthenticationUtils $authenticationUtils, ?bool $order): Response
    {
        $user = new User();

        $error = $authenticationUtils->getLastAuthenticationError();
        $lastUsername = $authenticationUtils->getLastUsername();

        $form = $this->createForm(LoginType::class, $user, [
            'action' => $this->generateUrl('security_login'),
        ]);
        
        return $this->render('shop/account/login_form.html.twig', [
            'loginForm' => $form->createView(),
            'error' => $error,
            'lastUserName' => $lastUsername,
            'order' => $order,
        ]);
    }

    public function register(Request $req, UserPasswordHasherInterface $passwordHasher, EntityManagerInterface $entityManager, ?bool $order): Response
    {
        $user = new User();
        $form = $this->createForm(RegisterType::class, $user, [
            'action' => $this->generateUrl('security_register'),
        ]);

        $form->handleRequest($req);
        
        if ($form->isSubmitted() && $form->isValid()) {
            $password = $passwordHasher->hashPassword($user, $user->getPlainPassword());
            $user->setPassword($password);
            $user->setRoles('ROLE_USER');

            $entityManager->persist($user);
            
            try {
                $entityManager->flush();
            } catch (\Exception $e) {
                $this->addFlash('warning', 'Cette adresse email est déjà utilisée');
                return $this->redirectToRoute('user_welcome');
            }

            $this->addFlash('success', 'Compte créé. Vous pouvez maintenant vous connecter');
        }

        return $this->render('shop/account/register_form.html.twig', [
            'registrationForm' => $form->createView(),
            'order' => $order,
        ]);
    }

    public function changePassword(Request $req, UserPasswordHasherInterface $passwordHasher, EntityManagerInterface $entityManager): Response
    {
        $changePassword = new changePassword();

        $form = $this->createForm(changePasswordType::class, $changePassword);

        $form->handleRequest($req);
        
        if ($form->isSubmitted() && $form->isValid()) {
            $user = $this->getUser();
            
            $newPassword = $passwordHasher->hashPassword($user, $changePassword->getNewPassword());
            
            $user->setPassword($newPassword);

            $entityManager->persist($user);
            $entityManager->flush();

            $this->addFlash('success', 'Mot de passe changé');

            return $this->redirectToRoute('user_account');
        }

        return $this->render('shop/account/change_password.html.twig', [
            'form' => $form->createView(),
        ]);
    }
}
